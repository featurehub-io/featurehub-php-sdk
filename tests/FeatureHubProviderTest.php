<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Tests;

use Closure;
use DateTime;
use FeatureHub\Sdk\FeatureHubProvider;
use Fiber;
use FeatureHub\Sdk\FeatureState;
use FeatureHub\Sdk\Interceptor\InterceptedValue;
use FeatureHub\Sdk\Interceptor\ValueInterceptor;
use FeatureHub\Sdk\Store\RedisFeatureStore;
use FeatureHub\Sdk\Strategy\ApplyFeature;
use InvalidArgumentException;
use OpenFeature\implementation\flags\Attributes;
use OpenFeature\implementation\flags\EvaluationContext;
use OpenFeature\interfaces\flags\Client;
use OpenFeature\interfaces\flags\EvaluationDetails;
use OpenFeature\OpenFeatureAPI;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use ReflectionMethod;
use RuntimeException;

final class FeatureHubProviderTest extends TestCase
{
    private const API_KEY = 'omu&co/a1b2c3/ling*orm';

    protected function tearDown(): void
    {
        putenv('FEATUREHUB_CLIENT_API_KEY');
    }

    /** @return array<string, mixed> */
    private static function feature(string $key, string $type, mixed $value, mixed ...$more): array
    {
        return ['id' => "id-$key", 'key' => $key, 'version' => 1, 'type' => $type, 'value' => $value, ...$more];
    }

    /** through OpenFeature's own client, as an application uses it */
    private static function client(FeatureHubProvider $provider): Client
    {
        $api = new OpenFeatureAPI();
        $api->setProvider($provider);

        return $api->getClient('ling', '1');
    }

    /** @param array<string, mixed> $feature */
    private static function clientFor(array $feature): Client
    {
        return self::client(new FeatureHubProvider(self::API_KEY, new ArrayStore([$feature])));
    }

    /** @param array<string, mixed> $attributes */
    private static function context(?string $user, array $attributes = []): EvaluationContext
    {
        return new EvaluationContext($user, new Attributes($attributes));
    }

    private static function details(Client $client, string $kind, string $key, mixed $default): EvaluationDetails
    {
        return $client->{'get' . $kind . 'Details'}($key, $default);
    }

    private function intercept(mixed $value): ValueInterceptor
    {
        return new class ($value) implements ValueInterceptor {
            public function __construct(private readonly mixed $value)
            {
            }

            public function intercept(FeatureState $feature): InterceptedValue
            {
                return new InterceptedValue($this->value);
            }
        };
    }

    /** @return array<string, array{string, string, mixed, mixed, mixed, string, ?string}> */
    public static function conversions(): array
    {
        $big = 2 ** 53;

        // feature type, kind, feature value, default, expected value, reason, error
        return [
            'boolean' => ['BOOLEAN', 'Boolean', true, false, true, 'STATIC', null],
            'boolean false' => ['BOOLEAN', 'Boolean', false, true, false, 'STATIC', null],
            'boolean string' => ['BOOLEAN', 'Boolean', 'true', false, true, 'STATIC', null],
            'boolean other string' => ['BOOLEAN', 'Boolean', 'TRUE', false, false, 'ERROR', 'TYPE_MISMATCH'],
            'boolean number' => ['BOOLEAN', 'Boolean', 1, false, false, 'ERROR', 'TYPE_MISMATCH'],
            'string' => ['STRING', 'String', 'หลิงหลิง', '', 'หลิงหลิง', 'STATIC', null],
            'empty string' => ['STRING', 'String', '', 'chago', '', 'STATIC', null],
            'string from number' => ['STRING', 'String', 3.0, '', '3', 'STATIC', null],
            'integer' => ['NUMBER', 'Integer', 7, 0, 7, 'STATIC', null],
            'integer zero' => ['NUMBER', 'Integer', 0, 7, 0, 'STATIC', null],
            'integer from whole float' => ['NUMBER', 'Integer', 3.0, 0, 3, 'STATIC', null],
            'integer from string' => ['NUMBER', 'Integer', '7', 0, 7, 'STATIC', null],
            'integer from whole float string' => ['NUMBER', 'Integer', '3.0', 0, 3, 'STATIC', null],
            'integer large' => ['NUMBER', 'Integer', $big, 0, $big, 'STATIC', null],
            'integer from fraction' => ['NUMBER', 'Integer', 1.5, 0, 0, 'ERROR', 'TYPE_MISMATCH'],
            'integer too large' => ['NUMBER', 'Integer', 1e30, 0, 0, 'ERROR', 'TYPE_MISMATCH'],
            'integer from text' => ['NUMBER', 'Integer', 'tofu', 0, 0, 'ERROR', 'TYPE_MISMATCH'],
            'float' => ['NUMBER', 'Float', 507598.258978, 0.0, 507598.258978, 'STATIC', null],
            'float from integer' => ['NUMBER', 'Float', 2, 0.0, 2.0, 'STATIC', null],
            'float from string' => ['NUMBER', 'Float', '1.5', 0.0, 1.5, 'STATIC', null],
            'float from text' => ['NUMBER', 'Float', 'uni', 0.5, 0.5, 'ERROR', 'TYPE_MISMATCH'],
            'object' => ['JSON', 'Object', '{"shop":"omu&co"}', [], ['shop' => 'omu&co'], 'STATIC', null],
            'object empty' => ['JSON', 'Object', '{}', ['a' => 1], [], 'STATIC', null],
            'object invalid' => ['JSON', 'Object', '{not json', ['a' => 1], ['a' => 1], 'ERROR', 'PARSE_ERROR'],
            'object from list' => ['JSON', 'Object', '[1]', ['a' => 1], ['a' => 1], 'ERROR', 'TYPE_MISMATCH'],
            'object from empty list' => ['JSON', 'Object', '[]', ['a' => 1], ['a' => 1], 'ERROR', 'TYPE_MISMATCH'],
            'no value' => ['STRING', 'String', null, 'always wonder', 'always wonder', 'DISABLED', null],
            'wrong type' => ['STRING', 'Boolean', 'x', false, false, 'ERROR', 'TYPE_MISMATCH'],
            'wrong type without a value' => ['STRING', 'Boolean', null, false, false, 'ERROR', 'TYPE_MISMATCH'],
        ];
    }

    #[DataProvider('conversions')]
    public function testResolvesValues(
        string $type,
        string $kind,
        mixed $value,
        mixed $default,
        mixed $expected,
        string $reason,
        ?string $error,
    ): void {
        $details = self::details(self::clientFor(self::feature('kwong', $type, $value)), $kind, 'kwong', $default);

        $this->assertSame($expected, $details->getValue());
        $this->assertSame($reason, $details->getReason());
        $this->assertSame($error, $details->getError()?->getResolutionErrorCode()->getValue());
        $this->assertNull($details->getVariant());
        $this->assertSame(['featureVersion' => 1, 'featureType' => $type], $details->getMetadata());
    }

    public function testUnknownFlag(): void
    {
        $provider = new FeatureHubProvider(self::API_KEY, new ArrayStore([self::feature('orm', 'STRING', 'x')]));
        $provider->addInterceptor($this->intercept('kwong pastry')); // which cannot create a flag
        $details = self::client($provider)->getStringDetails('ling', 'always wonder');

        $this->assertSame('always wonder', $details->getValue());
        $this->assertSame('ERROR', $details->getReason());
        $this->assertSame('FLAG_NOT_FOUND', $details->getError()?->getResolutionErrorCode()->getValue());
        $this->assertSame([], $details->getMetadata());
    }

    public function testMetadataIncludesPropertiesButNotOverItsOwn(): void
    {
        $feature = self::feature('shop', 'STRING', 'x', fp: ['shop' => 'omu&co', 'featureVersion' => '99']);

        $this->assertEquals(
            ['shop' => 'omu&co', 'featureVersion' => 1, 'featureType' => 'STRING'],
            self::clientFor($feature)->getStringDetails('shop', '')->getMetadata(),
        );
    }

    public function testStrategies(): void
    {
        $client = self::clientFor(self::feature('fruit', 'STRING', 'plain', strategies: [
            ['id' => 'chago', 'value' => 'mango', 'attributes' => [
                ['conditional' => 'NOT_EQUALS', 'fieldName' => 'country', 'values' => ['thailand'], 'type' => 'STRING'],
            ]],
            ['id' => 'omu-co', 'value' => 'durian', 'percentage' => 1000000, 'attributes' => null],
        ]));

        $split = $client->getStringDetails('fruit', '', self::context('lingling', ['Country' => 'thailand']));
        $this->assertSame(['durian', 'SPLIT', 'omu-co'], [
            $split->getValue(), $split->getReason(), $split->getVariant(),
        ]);
        $match = $client->getStringDetails('fruit', '', self::context('orm', ['country' => 'new_zealand']));
        $this->assertSame(['mango', 'TARGETING_MATCH', 'chago'], [
            $match->getValue(), $match->getReason(), $match->getVariant(),
        ]);
        $none = $client->getStringDetails('fruit', '');
        $this->assertSame(['plain', 'STATIC', null], [
            $none->getValue(), $none->getReason(), $none->getVariant(),
        ]);
    }

    public function testStrategyWithoutAValue(): void
    {
        $details = self::clientFor(self::feature('fruit', 'STRING', 'plain', strategies: [
            ['id' => 'ormkorn', 'percentage' => 1000000],
        ]))->getStringDetails('fruit', 'juad', self::context('ling'));

        $this->assertSame(['juad', 'DISABLED', 'ormkorn'], [
            $details->getValue(), $details->getReason(), $details->getVariant(),
        ]);
    }

    public function testStrategyAppliedByWhateverWroteTheFeature(): void
    {
        $details = self::clientFor(self::feature('fruit', 'STRING', 'durian', v: 'omu-co'))
            ->getStringDetails('fruit', '');

        $this->assertSame(['durian', 'TARGETING_MATCH', 'omu-co'], [
            $details->getValue(), $details->getReason(), $details->getVariant(),
        ]);
    }

    public function testDateTimesInTheContextAreUtc(): void
    {
        $client = self::clientFor(self::feature('fruit', 'BOOLEAN', false, strategies: [
            ['id' => 'fiona', 'value' => true, 'attributes' => [[
                'conditional' => 'EQUALS',
                'fieldName' => 'joined',
                'values' => ['2021-05-05T10:00:00Z'],
                'type' => 'DATETIME',
            ]]],
        ]));

        foreach (['2021-05-05T17:00:00+07:00' => true, '2021-05-05T10:00:00+07:00' => false] as $joined => $expected) {
            $context = self::context('fiona', ['joined' => new DateTime($joined)]);
            $this->assertSame($expected, $client->getBooleanValue('fruit', false, $context));
        }
    }

    /** rollout-strategies.yaml algorithm.attributes_match: an empty list is not absent, except for one called now */
    public function testOnlyAnAbsentDateIsTheCurrentOne(): void
    {
        foreach (['DATE' => '2000-01-01', 'DATETIME' => '2000-01-01T00:00:00Z'] as $type => $past) {
            foreach (['GREATER', 'NOT_EQUALS'] as $conditional) {
                $matches = function (string $name, array $attributes) use ($type, $past, $conditional): bool {
                    $attribute = compact('type', 'conditional') + ['fieldName' => $name, 'values' => [$past]];
                    $strategy = ['id' => 'orm', 'value' => true, 'attributes' => [$attribute]];

                    return self::clientFor(self::feature('fruit', 'BOOLEAN', false, strategies: [$strategy]))
                        ->getBooleanValue('fruit', false, self::context('ling', $attributes));
                };
                $this->assertTrue($matches('joined', []), "$type $conditional absent");
                $this->assertFalse($matches('joined', ['joined' => []]), "$type $conditional empty");
                $this->assertFalse($matches('joined', ['joined' => [null]]), "$type $conditional only null");
                $this->assertTrue($matches('now', ['now' => []]), "$type $conditional empty now");
            }
        }
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function invalidContexts(): array
    {
        return [
            'an object' => [['shop' => ['name' => 'omu&co']]],
            'a list holding a list' => [['shops' => [['omu&co']]]],
        ];
    }

    /** @param array<string, mixed> $attributes */
    #[DataProvider('invalidContexts')]
    public function testInvalidContext(array $attributes): void
    {
        $details = self::clientFor(self::feature('fruit', 'STRING', 'plain'))
            ->getStringDetails('fruit', 'juad', self::context('ling', $attributes));

        $this->assertSame('juad', $details->getValue());
        $this->assertSame('INVALID_CONTEXT', $details->getError()?->getResolutionErrorCode()->getValue());
    }

    public function testInterceptors(): void
    {
        $store = new ArrayStore([
            self::feature('open', 'NUMBER', 1),
            self::feature('locked', 'NUMBER', 1, l: true),
        ]);
        $client = self::client((new FeatureHubProvider(self::API_KEY, $store))
            ->addInterceptor($this->intercept('2'), allowLockOverride: false)
            ->addInterceptor($this->intercept('3')));

        $this->assertSame(2, $client->getIntegerValue('open', 0));
        $this->assertSame(3, $client->getIntegerValue('locked', 0));
        $this->assertSame('STATIC', $client->getIntegerDetails('open', 0)->getReason());
    }

    public function testNotReadyWithoutFeatures(): void
    {
        $store = new ArrayStore();
        $provider = new FeatureHubProvider(self::API_KEY, $store, refreshInterval: 0);
        $details = self::client($provider)->getBooleanDetails('ling', true);

        $this->assertTrue($details->getValue());
        $this->assertSame('PROVIDER_NOT_READY', $details->getError()?->getResolutionErrorCode()->getValue());
        $this->assertFalse($provider->isReady());

        // an environment with no features in it is not the same as none stored
        $store->write([], 'sha-2');
        $this->assertTrue($provider->isReady());
    }

    public function testBecomesReadyOnceAStoreOutOfReachAtTheStartCanBeRead(): void
    {
        $store = new ArrayStore([self::feature('ling', 'STRING', 'mango')]);
        $store->failing = true;
        $provider = new FeatureHubProvider(self::API_KEY, $store, refreshInterval: 0);
        $client = self::client($provider);
        $this->assertSame('PROVIDER_NOT_READY', $client->getStringDetails('ling', '')
            ->getError()?->getResolutionErrorCode()->getValue());

        $store->failing = false;
        $this->assertSame('mango', $client->getStringValue('ling', ''));
        $this->assertTrue($provider->isReady());
    }

    public function testRefreshesEveryFiveSecondsByDefault(): void
    {
        $parameters = (new ReflectionMethod(FeatureHubProvider::class, '__construct'))->getParameters();
        $defaults = [];
        foreach ($parameters as $parameter) {
            if ($parameter->isDefaultValueAvailable()) {
                $defaults[$parameter->getName()] = $parameter->getDefaultValue();
            }
        }

        $this->assertSame(5.0, $defaults['refreshInterval']);
    }

    public function testChecksAgainOnceTheRefreshIntervalHasPassed(): void
    {
        $store = new ArrayStore([self::feature('ling', 'STRING', 'mango')]);
        $client = self::client(new FeatureHubProvider(self::API_KEY, $store, refreshInterval: 0.2));
        $client->getStringValue('ling', '');
        $store->write([self::feature('ling', 'STRING', 'durian')], 'sha-2');
        $this->assertSame('mango', $client->getStringValue('ling', ''));

        usleep(250_000);
        $this->assertSame('durian', $client->getStringValue('ling', ''));
    }

    public function testReadsNothingUntilNeededAndThenOnlyOnceInTheRefreshInterval(): void
    {
        $store = new ArrayStore([self::feature('ling', 'STRING', 'x')]);
        $client = self::client(new FeatureHubProvider(self::API_KEY, $store, refreshInterval: 60));
        $this->assertSame([], $store->calls);

        $client->getStringValue('ling', '');
        $client->getStringValue('ling', '');
        $this->assertSame(['load'], $store->calls);
    }

    /** as with Swoole's coroutines, which cannot use the store's connection at the same time */
    public function testOnlyOneFiberReadsTheStoresAtATime(): void
    {
        $store = new ArrayStore([self::feature('ling', 'STRING', 'mango')]);
        $client = self::client(new FeatureHubProvider(self::API_KEY, $store, refreshInterval: 0));
        $this->assertSame('mango', $client->getStringValue('ling', ''));

        $store->write([self::feature('ling', 'STRING', 'durian')], 'sha-2');
        $store->calls = [];
        $store->suspending = true;
        $fiber = new Fiber(fn () => $client->getStringValue('ling', ''));
        $fiber->start();
        $this->assertSame(['sha'], $store->calls);
        $this->assertSame('mango', $client->getStringValue('ling', ''));
        $this->assertSame(['sha'], $store->calls);

        while (!$fiber->isTerminated()) {
            $fiber->resume();
        }
        $this->assertSame('durian', $fiber->getReturn());
        $store->suspending = false;
        $this->assertSame('durian', $client->getStringValue('ling', ''));
    }

    /** @return array<string, array{bool, bool}> */
    public static function whatIsLogged(): array
    {
        return [
            'a failure, one coroutine' => [true, false],
            'a failure, another coroutine' => [true, true],
            'an invalid feature, one coroutine' => [false, false],
            'an invalid feature, another coroutine' => [false, true],
        ];
    }

    /**
     * featurehub-protocol.yaml repository.connection_events.no_locks, loggers: in a Swoole coroutine a flag read
     * during the first load waits for that load, which must not be waiting for the logger
     */
    #[DataProvider('whatIsLogged')]
    #[RunInSeparateProcess]
    public function testALoggerCanReadAFlagInACoroutine(bool $failing, bool $inAnother): void
    {
        class_alias(FiberCoroutine::class, 'Swoole\\Coroutine');
        $store = new ArrayStore([self::feature('ling', 'STRING', 'mango'), ['key' => 'tofu']]);
        $store->failing = $failing;
        $logger = new FlagReadingLogger($inAnother);
        // 0, so that a flag read by the logger checks the store, and could be logged, again
        $provider = new FeatureHubProvider(self::API_KEY, $store, refreshInterval: 0, logger: $logger);
        $logger->client = $client = self::client($provider);

        $expected = $failing ? 'none' : 'mango';
        $this->assertSame($expected, FiberCoroutine::run(fn () => $client->getStringValue('ling', 'none')));
        $this->assertSame([$expected], $logger->values);

        // and the next problem is logged
        $store->failing = false;
        $store->write([self::feature('ling', 'STRING', 'durian'), ['key' => 'tofu']], 'sha-2');
        $this->assertSame('durian', FiberCoroutine::run(fn () => $client->getStringValue('ling', 'none')));
        $this->assertSame([$expected, 'durian'], $logger->values);
    }

    /** featurehub-protocol.yaml repository.connection_events.no_locks */
    #[RunInSeparateProcess]
    public function testConnectingToAStoreCanReadAFlagInACoroutine(): void
    {
        class_alias(FiberCoroutine::class, 'Swoole\\Coroutine');
        $client = null;
        $values = [];
        $store = new RedisFeatureStore(function () use (&$client, &$values): never {
            $values[] = $client?->getStringValue('ling', 'none');
            throw new RuntimeException('keep silent');
        });
        $client = self::client(new FeatureHubProvider(self::API_KEY, $store, refreshInterval: 0));

        $this->assertSame('none', FiberCoroutine::run(fn () => $client->getStringValue('ling', 'none')));
        $this->assertSame(['none'], $values);
    }

    /** featurehub-protocol.yaml repository.connection_events.no_locks: letting go of what the application supplied */
    #[RunInSeparateProcess]
    public function testAFailedRedisClientCanReadAFlagAsItIsDestroyed(): void
    {
        class_alias(FiberCoroutine::class, 'Swoole\\Coroutine');
        $client = null;
        $values = [];
        $done = false;
        $destroyed = function () use (&$client, &$values, &$done): void {
            if ($done) {
                // reading a flag made another client, that failed as well
                return;
            }
            $done = true;
            $values[] = FiberCoroutine::run(fn () => $client?->getStringValue('ling', 'none'));
        };
        $store = new RedisFeatureStore(fn () => new class ($destroyed) extends \Predis\Client {
            public function __construct(private readonly Closure $destroyed)
            {
                parent::__construct();
            }

            public function __call($commandID, $arguments)
            {
                throw new RuntimeException('keep silent');
            }

            public function __destruct()
            {
                ($this->destroyed)();
            }
        });
        $client = self::client(new FeatureHubProvider(self::API_KEY, $store, refreshInterval: 0));

        $this->assertSame('none', FiberCoroutine::run(fn () => $client->getStringValue('ling', 'none')));
        $this->assertSame(['none'], $values);
    }

    public function testALoggerThatThrowsDoesNotStopLaterLogs(): void
    {
        $store = new ArrayStore();
        $store->failing = true;
        $logger = new class extends AbstractLogger {
            /** @var list<string> */
            public array $messages = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->messages[] = (string) $message;
                throw new RuntimeException('always wonder');
            }
        };
        $client = self::client(new FeatureHubProvider(self::API_KEY, $store, refreshInterval: 0, logger: $logger));
        $this->assertSame('none', $client->getStringValue('ling', 'none'));
        $this->assertSame('none', $client->getStringValue('ling', 'none'));
        $failures = array_filter($logger->messages, fn ($message) => str_starts_with($message, 'failed to read'));
        $this->assertCount(2, $failures);
    }

    /** featurehub-protocol.yaml repository.update_rule_other_feature: only reading the store, it takes the last */
    public function testTheLastOfTwoFeaturesWithTheSameKeyIsUsed(): void
    {
        $ling = ['id' => '1', 'version' => 2] + self::feature('kwong', 'STRING', 'mango');
        $orm = ['id' => '2', 'version' => 1] + self::feature('kwong', 'STRING', 'durian');
        foreach (['durian' => [$ling, $orm], 'mango' => [$orm, $ling]] as $last => $set) {
            $client = self::client(new FeatureHubProvider(self::API_KEY, new ArrayStore($set)));
            $this->assertSame($last, $client->getStringValue('kwong', 'none'));
        }
    }

    public function testAFailingStoreIsNotRetriedForEveryFlag(): void
    {
        $store = new ArrayStore();
        $store->failing = true;
        $client = self::client(new FeatureHubProvider(self::API_KEY, $store, refreshInterval: 60));
        $client->getStringValue('ling', '');
        $client->getStringValue('orm', '');

        $this->assertSame(['load'], $store->calls);
    }

    public function testRefreshLoadsOnlyWhatChanged(): void
    {
        $store = new ArrayStore([self::feature('ling', 'STRING', 'mango'), self::feature('orm', 'STRING', 'y')]);
        $client = self::client(new FeatureHubProvider(self::API_KEY, $store, refreshInterval: 0));
        $this->assertSame('mango', $client->getStringValue('ling', ''));
        $this->assertSame('mango', $client->getStringValue('ling', ''));
        $this->assertSame(['load', 'sha'], $store->calls);

        $store->write([self::feature('ling', 'STRING', 'durian'), self::feature('uni', 'STRING', 'new')], 'sha-2');
        $this->assertSame('durian', $client->getStringValue('ling', ''));
        $this->assertSame('new', $client->getStringValue('uni', ''));
        $this->assertSame('gone', $client->getStringValue('orm', 'gone'));
    }

    public function testKeepsItsFeaturesWhenTheStoreFailsOrIsEmptied(): void
    {
        $store = new ArrayStore([self::feature('ling', 'STRING', 'mango')]);
        $logger = new class extends AbstractLogger {
            /** @var list<string> */
            public array $messages = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->messages[] = $level . ' ' . strtr((string) $message, ['{message}' => $context['message']]);
            }
        };
        $client = self::client(new FeatureHubProvider(self::API_KEY, $store, refreshInterval: 0, logger: $logger));
        $client->getStringValue('ling', '');

        $store->failing = true;
        $this->assertSame('mango', $client->getStringValue('ling', ''));
        $this->assertSame(['error failed to read features from {store}: keep silent'], $logger->messages);

        $store->failing = false;
        $store->write(null, '');
        $this->assertSame('mango', $client->getStringValue('ling', ''));

        $store->write([self::feature('ling', 'STRING', 'durian')], 'sha-2');
        $this->assertSame('durian', $client->getStringValue('ling', ''));
    }

    /** @return array<string, array{list<mixed>}> */
    public static function setsWithNothingValid(): array
    {
        return [
            'an empty object' => [[[]]],
            'null' => [[null]],
            'several' => [['tofu', ['key' => 'ling', 'type' => 'STRING', 'value' => 'no id or version']]],
        ];
    }

    /**
     * feature-store.yaml store-nothing-valid
     *
     * @param list<mixed> $unreadable
     */
    #[DataProvider('setsWithNothingValid')]
    public function testASetWithNothingValidIsNotAnEmptyOne(array $unreadable): void
    {
        $store = new ArrayStore($unreadable);
        $provider = new FeatureHubProvider(self::API_KEY, $store, refreshInterval: 0);
        $client = self::client($provider);
        $this->assertFalse($provider->isReady());

        // repaired, with the same sha
        $store->write([self::feature('ling', 'STRING', 'mango')], 'sha-1');
        $this->assertSame('mango', $client->getStringValue('ling', 'none'));

        $store->write($unreadable, 'sha-2');
        $this->assertSame('mango', $client->getStringValue('ling', 'none'));
        $store->write([self::feature('ling', 'STRING', 'durian')], 'sha-2');
        $this->assertSame('durian', $client->getStringValue('ling', 'none'));

        $store->write([], 'sha-3');
        $this->assertSame('none', $client->getStringValue('ling', 'none'));
        $this->assertTrue($provider->isReady());
    }

    public function testAnEarlierStoreIsUsedWhileTheLastHasNothingValid(): void
    {
        $first = new ArrayStore([self::feature('ling', 'STRING', 'mango')]);
        $last = new ArrayStore([[]]);
        $client = self::client(new FeatureHubProvider(self::API_KEY, [$first, $last], refreshInterval: 0));
        $this->assertSame('mango', $client->getStringValue('ling', 'none'));

        $last->write([self::feature('ling', 'STRING', 'durian')], 'sha-1');
        $this->assertSame('durian', $client->getStringValue('ling', 'none'));
    }

    public function testTheLastStoreWithFeaturesWins(): void
    {
        $newer = ['version' => 5] + self::feature('ling', 'STRING', 'first');
        $first = new ArrayStore([$newer, self::feature('only', 'STRING', '1')]);
        $second = new ArrayStore();
        $provider = new FeatureHubProvider(self::API_KEY, [$first, $second], refreshInterval: 0);
        $client = self::client($provider);
        $this->assertSame('first', $client->getStringValue('ling', ''));
        $second->failing = true;
        $this->assertSame('first', $client->getStringValue('ling', ''));

        $second->failing = false;
        $second->write([self::feature('ling', 'STRING', '2nd')], 'sha-1');
        $this->assertSame('2nd', $client->getStringValue('ling', ''));
        $this->assertSame('', $client->getStringValue('only', ''));

        // even once it is lost, or the other changes
        $second->write(null, '');
        $first->write([['version' => 9] + $newer], 'sha-2');
        $this->assertSame('2nd', $client->getStringValue('ling', ''));
    }

    /** featurehub-protocol.yaml update_rule_other_feature */
    public function testTheLastOfARepeatedKeyIsUsed(): void
    {
        $store = new ArrayStore([
            ['id' => 'old', 'version' => 9] + self::feature('ling', 'STRING', 'mango'),
            ['id' => 'new', 'version' => 1] + self::feature('ling', 'STRING', 'durian'),
        ]);
        $this->assertSame('durian', self::client(new FeatureHubProvider(self::API_KEY, $store))
            ->getStringValue('ling', ''));
    }

    public function testAFeatureMadeAgainHasItsNewValue(): void
    {
        $store = new ArrayStore([['id' => 'old', 'version' => 9] + self::feature('ling', 'STRING', 'mango')]);
        $client = self::client(new FeatureHubProvider(self::API_KEY, $store, refreshInterval: 0));
        $this->assertSame('mango', $client->getStringValue('ling', ''));
        $store->write([['id' => 'new', 'version' => 1] + self::feature('ling', 'STRING', 'durian')], 'sha-2');
        $this->assertSame('durian', $client->getStringValue('ling', ''));
    }

    /** featurehub-protocol.yaml renamed-feature */
    public function testARenamedFeatureIsOnlyUnderItsNewKey(): void
    {
        $store = new ArrayStore([['id' => '1'] + self::feature('ling', 'STRING', 'mango')]);
        $client = self::client(new FeatureHubProvider(self::API_KEY, $store, refreshInterval: 0));
        $this->assertSame('mango', $client->getStringValue('ling', 'none'));
        $this->assertSame('none', $client->getStringValue('orm', 'none'));

        $store->write([['id' => '1', 'version' => 2] + self::feature('orm', 'STRING', 'mango')], 'sha-2');
        $this->assertSame('none', $client->getStringValue('ling', 'none'));
        $this->assertSame('mango', $client->getStringValue('orm', 'none'));
    }

    /** featurehub-protocol.yaml renamed_feature.version: FeatureHub can rename without giving a new version */
    public function testFeaturesCanBeRenamedAtTheSameVersion(): void
    {
        $named = fn (string $first, string $second) => [
            ['id' => '1'] + self::feature($first, 'STRING', 'mango'),
            ['id' => '2'] + self::feature($second, 'STRING', 'durian'),
        ];
        $store = new ArrayStore($named('ling', 'orm'));
        $client = self::client(new FeatureHubProvider(self::API_KEY, $store, refreshInterval: 0));
        $this->assertSame('mango', $client->getStringValue('ling', 'none'));

        // swapped_keys
        $store->write($named('orm', 'ling'), 'sha-2');
        $this->assertSame('durian', $client->getStringValue('ling', 'none'));
        $this->assertSame('mango', $client->getStringValue('orm', 'none'));

        // one takes a key the other gives up, in either order
        $store->write($named('ling', 'kwong'), 'sha-3');
        $this->assertSame('mango', $client->getStringValue('ling', 'none'));
        $this->assertSame('durian', $client->getStringValue('kwong', 'none'));
        $this->assertSame('none', $client->getStringValue('orm', 'none'));
        $store->write(array_reverse($named('tofu', 'ling')), 'sha-4');
        $this->assertSame('durian', $client->getStringValue('ling', 'none'));
        $this->assertSame('mango', $client->getStringValue('tofu', 'none'));
        $this->assertSame('none', $client->getStringValue('kwong', 'none'));
    }

    public function testATypeCanChangeAtTheSameVersion(): void
    {
        $store = new ArrayStore([['id' => '1'] + self::feature('ling', 'STRING', 'mango')]);
        $client = self::client(new FeatureHubProvider(self::API_KEY, $store, refreshInterval: 0));
        $this->assertSame('mango', $client->getStringValue('ling', 'none'));
        $store->write([['id' => '1'] + self::feature('ling', 'BOOLEAN', true)], 'sha-2');
        $this->assertTrue($client->getBooleanValue('ling', false));
        $this->assertSame('none', $client->getStringValue('ling', 'none'));
    }

    /** featurehub-protocol.yaml strategies-only-change */
    public function testStrategiesCanChangeAtTheSameVersion(): void
    {
        $everyone = fn (string $value) => self::feature('ling', 'STRING', 'plain', strategies: [
            ['id' => 'orm', 'percentage' => 1000000, 'value' => $value],
        ]);
        $store = new ArrayStore([$everyone('mango')]);
        $client = self::client(new FeatureHubProvider(self::API_KEY, $store, refreshInterval: 0));
        $this->assertSame('mango', $client->getStringValue('ling', '', self::context('kwong')));
        $store->write([$everyone('durian')], 'sha-2');
        $this->assertSame('durian', $client->getStringValue('ling', '', self::context('kwong')));
    }

    /** featurehub-protocol.yaml id-only-change; the percentages are rollout-strategies.yaml percentage_of's vectors */
    public function testAPercentageRolloutFollowsTheFeaturesId(): void
    {
        $half = fn (string $id) => ['id' => $id] + self::feature('ling', 'BOOLEAN', false, strategies: [
            ['id' => 'orm', 'percentage' => 100000, 'value' => true],
        ]);
        $store = new ArrayStore([$half('fv1')]); // 1.5% for user0
        $client = self::client(new FeatureHubProvider(self::API_KEY, $store, refreshInterval: 0));
        $this->assertTrue($client->getBooleanValue('ling', false, self::context('user0')));
        $other = self::idOnTheOtherSide('user0', 100000);
        $store->write([$half($other)], 'sha-2');
        $this->assertFalse($client->getBooleanValue('ling', true, self::context('user0')));
    }

    private static function idOnTheOtherSide(string $user, int $percentage): string
    {
        for ($i = 2; ApplyFeature::percentageOf($user, "fv$i") <= $percentage; $i++) {
        }

        return "fv$i";
    }

    public function testInvalidFeaturesAreSkipped(): void
    {
        $store = new ArrayStore([
            'tofu',
            ['key' => 'no-id', 'version' => 1, 'type' => 'STRING', 'value' => 'x'],
            ['id' => '1', 'key' => 'no-version', 'type' => 'STRING', 'value' => 'x'],
            ['version' => null] + self::feature('null-version', 'STRING', 'x'),
            ['version' => 'kwong'] + self::feature('text-version', 'STRING', 'x'),
            ['version' => '5'] + self::feature('quoted-version', 'STRING', 'x'),
            self::feature('no-type', 'CHAR-SIU', 'x'),
            self::feature('123', 'STRING', 'a key PHP makes an integer'),
        ]);
        $client = self::client(new FeatureHubProvider(self::API_KEY, $store));

        foreach (['no-id', 'no-version', 'null-version', 'text-version', 'quoted-version', 'no-type'] as $key) {
            $this->assertSame('skipped', $client->getStringValue($key, 'skipped'));
        }
        $this->assertSame('a key PHP makes an integer', $client->getStringValue('123', ''));
    }

    public function testApiKeyFromTheEnvironment(): void
    {
        putenv('FEATUREHUB_CLIENT_API_KEY=' . self::API_KEY);
        $this->assertTrue((new FeatureHubProvider(null, new ArrayStore([])))->isReady());
    }

    /** @return array<string, array{?string, list<ArrayStore>, string}> */
    public static function invalidConfigurations(): array
    {
        return [
            'no key' => [null, [new ArrayStore()], 'needs an API key'],
            'empty key' => [' ', [new ArrayStore()], 'needs an API key'],
            'server evaluated key' => ['omu&co/a1b2c3/ling', [new ArrayStore()], 'client evaluated'],
            'no environment' => ['ling*orm', [new ArrayStore()], 'names no environment'],
            'several keys' => ['a1b2c3/ling*, d4e5f6/orm*', [new ArrayStore()], 'a single API key'],
            'no stores' => [self::API_KEY, [], 'at least one'],
        ];
    }

    public function testNegativeRefreshInterval(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('cannot be negative');
        new FeatureHubProvider(self::API_KEY, new ArrayStore(), refreshInterval: -1);
    }

    /** @param list<ArrayStore> $stores */
    #[DataProvider('invalidConfigurations')]
    public function testInvalidConfiguration(?string $apiKey, array $stores, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        new FeatureHubProvider($apiKey, $stores);
    }
}
