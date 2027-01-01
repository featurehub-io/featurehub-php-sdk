<?php

declare(strict_types=1);

namespace FeatureHub\Sdk;

use Closure;
use FeatureHub\Sdk\Interceptor\ValueInterceptor;
use FeatureHub\Sdk\Store\FeatureStore;
use FeatureHub\Sdk\Store\RedisFeatureStore;
use FeatureHub\Sdk\Store\StoredFeatures;
use FeatureHub\Sdk\Store\StoreTarget;
use FeatureHub\Sdk\Strategy\ApplyFeature;
use FeatureHub\Sdk\Strategy\JsValue;
use InvalidArgumentException;
use JsonException;
use OpenFeature\implementation\provider\AbstractProvider;
use OpenFeature\implementation\provider\ResolutionDetailsBuilder;
use OpenFeature\implementation\provider\ResolutionError;
use OpenFeature\interfaces\flags\EvaluationContext;
use OpenFeature\interfaces\provider\ErrorCode;
use OpenFeature\interfaces\provider\Reason;
use OpenFeature\interfaces\provider\ResolutionDetails;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use SensitiveParameter;
use Throwable;
use UnexpectedValueException;

/**
 * Resolves OpenFeature flags from FeatureHub features kept in a store, such as Redis, evaluating their rollout
 * strategies here. It never connects to FeatureHub: something else keeps the store up to date.
 *
 * Nothing is read until the first flag is resolved.
 */
final class FeatureHubProvider extends AbstractProvider
{
    protected static string $NAME = 'FeatureHub';

    /** OpenFeature's reason for a value that no rule was involved in, which its PHP SDK has no constant for */
    private const STATIC = 'STATIC';

    private readonly StoreTarget $target;

    /** @var non-empty-list<FeatureStore> */
    private readonly array $stores;

    /** @var list<array{ValueInterceptor, bool}> */
    private array $interceptors = [];

    /** @var array<int, StoredFeatures> what each store last gave, by its position in $stores */
    private array $stored = [];

    /** @var array<array-key, FeatureState>|null by key; null until a store has had some */
    private ?array $features = null;

    private float $nextRefresh = 0;

    private bool $refreshing = false;

    /** the Swoole coroutine that is refreshing, if it is in one */
    private ?int $refreshingIn = null;

    /** @var list<array{string, string, array<string, mixed>}> still to be logged: level, message, context */
    private array $problems = [];

    private bool $finishing = false;

    /**
     * @param string|null $apiKey a client evaluated API key (one containing a *); if null, the environment variable
     *     FEATUREHUB_CLIENT_API_KEY
     * @param FeatureStore|array<FeatureStore> $stores at least one. With several, the features are those of the last
     *     one that has any, whatever their versions: the stores before it are only used until then
     * @param float $refreshInterval how many seconds a long running process (a queue worker, Swoole, FrankenPHP...)
     *     uses the features it has before checking the stores for changes, or retrying them if they failed; 0 checks
     *     whenever a flag is resolved
     *
     * @throws InvalidArgumentException if there is not a single API key, it is a server evaluated one or names
     *     no environment, or there are no stores
     */
    public function __construct(
        #[SensitiveParameter] ?string $apiKey,
        #[SensitiveParameter] FeatureStore|array $stores,
        private readonly float $refreshInterval = 5.0,
        ?LoggerInterface $logger = null,
    ) {
        $apiKey = trim($apiKey ?? self::env('FEATUREHUB_CLIENT_API_KEY'));
        if ($apiKey === '') {
            throw new InvalidArgumentException(
                'FeatureHub needs an API key: pass one, or set FEATUREHUB_CLIENT_API_KEY',
            );
        }
        if (!str_contains($apiKey, '*')) {
            throw new InvalidArgumentException(
                'FeatureHub needs a client evaluated API key (one containing a *): the features of a server'
                . ' evaluated one are for a single user, so they cannot be shared in a store',
            );
        }
        $stores = is_array($stores) ? array_values($stores) : [$stores];
        if ($stores === []) {
            throw new InvalidArgumentException('FeatureHub needs at least one feature store');
        }
        if ($refreshInterval < 0) {
            throw new InvalidArgumentException('the refresh interval cannot be negative');
        }

        $this->target = new StoreTarget($apiKey);
        $this->stores = $stores;
        $this->logger = $logger;
    }

    /**
     * Adds an interceptor, after any already added: the first with a value for a feature is used.
     *
     * @param bool $allowLockOverride whether it can also override features that are locked in FeatureHub
     */
    public function addInterceptor(ValueInterceptor $interceptor, bool $allowLockOverride = true): self
    {
        $this->interceptors[] = [$interceptor, $allowLockOverride];

        return $this;
    }

    /**
     * Whether there are features to resolve flags from, for a health check. It reads the stores if that is due.
     */
    public function isReady(): bool
    {
        return $this->features() !== null;
    }

    public function resolveBooleanValue(
        string $flagKey,
        bool $defaultValue,
        ?EvaluationContext $context = null,
    ): ResolutionDetails {
        return $this->resolve(
            $flagKey,
            FeatureState::BOOLEAN,
            $defaultValue,
            $context,
            static fn (mixed $value) => match ($value) {
                true, 'true' => true,
                false, 'false' => false,
                default => throw self::mismatch('a boolean'),
            },
        );
    }

    public function resolveStringValue(
        string $flagKey,
        string $defaultValue,
        ?EvaluationContext $context = null,
    ): ResolutionDetails {
        return $this->resolve(
            $flagKey,
            FeatureState::STRING,
            $defaultValue,
            $context,
            static fn (mixed $value) => is_scalar($value)
                ? JsValue::toString($value)
                : throw self::mismatch('a string'),
        );
    }

    public function resolveIntegerValue(
        string $flagKey,
        int $defaultValue,
        ?EvaluationContext $context = null,
    ): ResolutionDetails {
        return $this->resolve(
            $flagKey,
            FeatureState::NUMBER,
            $defaultValue,
            $context,
            static function (mixed $value): int {
                $number = is_string($value) && is_numeric($value) ? $value + 0 : $value;
                // a float is only in the range of an integer from -2^63 up to, but not including, 2^63
                if (is_float($number) && floor($number) === $number && $number >= -(2 ** 63) && $number < 2 ** 63) {
                    $number = (int) $number;
                }

                return is_int($number) ? $number : throw self::mismatch('an integer');
            },
        );
    }

    public function resolveFloatValue(
        string $flagKey,
        float $defaultValue,
        ?EvaluationContext $context = null,
    ): ResolutionDetails {
        return $this->resolve(
            $flagKey,
            FeatureState::NUMBER,
            $defaultValue,
            $context,
            static fn (mixed $value) => is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))
                ? (float) $value
                : throw self::mismatch('a number'),
        );
    }

    /**
     * @param array<mixed> $defaultValue
     */
    public function resolveObjectValue(
        string $flagKey,
        array $defaultValue,
        ?EvaluationContext $context = null,
    ): ResolutionDetails {
        return $this->resolve(
            $flagKey,
            FeatureState::JSON,
            $defaultValue,
            $context,
            static function (mixed $value): array {
                if (is_string($value)) {
                    try {
                        $decoded = json_decode($value, true, flags: JSON_THROW_ON_ERROR);
                    } catch (JsonException $e) {
                        throw new ResolutionError(ErrorCode::PARSE_ERROR(), 'invalid JSON: ' . $e->getMessage());
                    }
                    // {} and [] are the same once decoded
                    $isObject = is_array($decoded) && str_starts_with(ltrim($value), '{');
                } else {
                    $decoded = $value;
                    $isObject = is_array($value) && ($value === [] || !array_is_list($value));
                }

                return $isObject ? $decoded : throw self::mismatch('a JSON object');
            },
        );
    }

    /**
     * How a FeatureHub feature becomes an OpenFeature flag (openfeature-resolution.yaml in featurehub-sdk-docs).
     *
     * @param bool|string|int|float|array<mixed> $default
     * @param Closure(mixed): (bool|string|int|float|array<mixed>) $convert throws a ResolutionError if it cannot
     */
    private function resolve(
        string $key,
        string $type,
        bool|string|int|float|array $default,
        ?EvaluationContext $context,
        Closure $convert,
    ): ResolutionDetails {
        $details = (new ResolutionDetailsBuilder())->withValue($default);
        try {
            $features = $this->features();
            if ($features === null) {
                throw new ResolutionError(ErrorCode::PROVIDER_NOT_READY(), 'no store has features for this API key');
            }
            $featureContext = FeatureContext::fromEvaluationContext($context);
            $feature = $features[$key] ?? throw new ResolutionError(
                ErrorCode::FLAG_NOT_FOUND(),
                "there is no feature '$key'",
            );

            $details->withMetadata(
                ['featureVersion' => $feature->version, 'featureType' => $feature->type] + $feature->properties,
            );
            if ($feature->type !== $type) {
                throw new ResolutionError(
                    ErrorCode::TYPE_MISMATCH(),
                    "the feature '$key' is a {$feature->type}, not a $type",
                );
            }

            [$value, $strategyId, $split] = $this->evaluate($feature, $featureContext);
            if ($value !== null) {
                $value = $convert($value);
            }
            if ($strategyId !== null) {
                $details->withVariant($strategyId);
            }
            if ($value === null) {
                return $details->withReason(Reason::DISABLED)->build();
            }

            return $details
                ->withValue($value)
                ->withReason(match (true) {
                    $strategyId === null => self::STATIC,
                    $split => Reason::SPLIT,
                    default => Reason::TARGETING_MATCH,
                })
                ->build();
        } catch (ResolutionError $error) {
        } catch (InvalidContextException $e) {
            $error = new ResolutionError(ErrorCode::INVALID_CONTEXT(), $e->getMessage());
        } catch (Throwable $e) {
            $this->logger?->error("failed to resolve the FeatureHub feature '{key}'", [
                'key' => $key,
                'exception' => $e,
            ]);
            $error = new ResolutionError(ErrorCode::GENERAL(), $e->getMessage());
        }

        return $details->withReason(Reason::ERROR)->withError($error)->build();
    }

    /**
     * @return array{mixed, ?string, bool} the value, the strategy that gave it, and whether that is a percentage rollout
     */
    private function evaluate(FeatureState $feature, FeatureContext $context): array
    {
        foreach ($this->interceptors as [$interceptor, $allowLockOverride]) {
            $intercepted = $feature->locked && !$allowLockOverride ? null : $interceptor->intercept($feature);
            if ($intercepted !== null) {
                return [$intercepted->value, null, false];
            }
        }
        if ($feature->strategies === []) {
            return [$feature->value, $feature->strategyId, false];
        }
        $applied = ApplyFeature::apply($feature->strategies, $feature->id, $context);

        return $applied === null
            ? [$feature->value, null, false]
            : [$applied->value, $applied->strategyId, $applied->split];
    }

    /**
     * The features by key, read from the stores the first time and whenever they are due to be checked again.
     *
     * @return array<array-key, FeatureState>|null
     */
    private function features(): ?array
    {
        // only one coroutine reads the stores at a time, as they cannot share a connection. Meanwhile the others use
        // the features held, or wait for the first: but not in code of the application's that the refresh itself runs
        while (
            $this->refreshing && $this->features === null && self::coroutineId() !== $this->refreshingIn
            && self::letOthersRun()
        ) {
        }
        if ($this->refreshing || hrtime(true) / 1e9 < $this->nextRefresh) {
            return $this->features;
        }

        $this->refreshing = true;
        $this->refreshingIn = self::coroutineId();
        try {
            $this->refresh();
        } finally {
            $this->refreshing = false;
            // counted from now, so a store that is slow to fail does not slow down every flag
            $this->nextRefresh = hrtime(true) / 1e9 + $this->refreshInterval;
        }
        $this->afterRefresh();

        return $this->features;
    }

    /**
     * Logs what went wrong in a refresh and lets go of failed Redis clients, after it: a logger, or a client's
     * destructor, may read a flag, which can wait for the refresh to end
     */
    private function afterRefresh(): void
    {
        $problems = $this->problems;
        $this->problems = [];
        if ($this->finishing) {
            // a flag that one of them read has refreshed as well. Doing this again could go on for ever
            return;
        }

        $this->finishing = true;
        try {
            foreach ($problems as [$level, $message, $context]) {
                $this->logger?->log($level, $message, $context);
            }
            foreach ($this->stores as $store) {
                if ($store instanceof RedisFeatureStore) {
                    $store->releaseFailedClient();
                }
            }
        } finally {
            $this->finishing = false;
        }
    }

    private function refresh(): void
    {
        // from the last, as it is the one to use if it has had any features
        foreach (array_reverse($this->stores, true) as $i => $store) {
            $held = $this->stored[$i] ?? null;
            try {
                // null: lost from the store, when the ones held are still the best there are
                if ($held === null || !in_array($store->sha($this->target), [null, $held->sha], true)) {
                    $loaded = $store->load($this->target);
                    if ($loaded !== null) {
                        $this->features = $this->byKey($loaded);
                        $this->stored[$i] = $held = $loaded;
                    }
                }
            } catch (Throwable $e) {
                $this->problems[] = [LogLevel::ERROR, 'failed to read features from {store}: {message}', [
                    'store' => $store::class,
                    'message' => $e->getMessage(),
                    'exception' => $e,
                ]];
            }
            if ($held !== null) {
                return;
            }
        }
    }

    /** Waits a moment, in a Swoole coroutine. Anywhere else that would block the rest, so it returns false */
    private static function letOthersRun(): bool
    {
        $coroutine = self::coroutineClass();
        $coroutine !== null && $coroutine::sleep(0.001);

        return $coroutine !== null;
    }

    private static function coroutineId(): ?int
    {
        $coroutine = self::coroutineClass();

        return $coroutine === null ? null : $coroutine::getCid();
    }

    /** Swoole's class for coroutines, if this is in one */
    private static function coroutineClass(): ?string
    {
        foreach (['Swoole\\Coroutine', 'OpenSwoole\\Coroutine'] as $coroutine) {
            if (class_exists($coroutine, false) && $coroutine::getCid() > 0) {
                return $coroutine;
            }
        }

        return null;
    }

    /**
     * @return array<array-key, FeatureState>
     *
     * @throws UnexpectedValueException if there are some, but none is valid
     */
    private function byKey(StoredFeatures $stored): array
    {
        $features = [];
        foreach ($stored->features as $json) {
            $feature = FeatureState::fromJson($json);
            if ($feature === null) {
                $this->problems[] = [LogLevel::WARNING, 'ignoring an invalid feature in a store', []];
                continue;
            }
            $features[$feature->key] = $feature;
        }

        if ($features === [] && $stored->features !== []) {
            // not an empty environment, so it must not remove the features held
            throw new UnexpectedValueException('none of the features stored are valid');
        }

        return $features;
    }

    private static function mismatch(string $expected): ResolutionError
    {
        return new ResolutionError(ErrorCode::TYPE_MISMATCH(), "the value is not $expected");
    }

    private static function env(string $name): string
    {
        $value = $_ENV[$name] ?? getenv($name);

        return is_string($value) ? $value : '';
    }
}
