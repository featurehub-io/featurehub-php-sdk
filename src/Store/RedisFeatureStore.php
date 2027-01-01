<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Store;

use Closure;
use Predis\ClientInterface;
use Predis\PredisException;
use Redis;
use RedisException;
use RuntimeException;
use SensitiveParameter;
use Throwable;
use UnexpectedValueException;

/**
 * Reads the features any FeatureHub SDK's Redis store writes:
 *
 *     <prefix>_<environmentId>      a JSON array of the features
 *     <prefix>_<environmentId>_sha  their sha
 *
 * The client must return the values as they are in Redis, so do not give phpredis a serializer, compression or a key
 * prefix. Redis Cluster is not supported.
 */
final class RedisFeatureStore implements FeatureStore
{
    /** what Redis starts an error with */
    private const ERROR_CODES = 'ERR|WRONGPASS|NOAUTH|NOPERM|WRONGTYPE|LOADING|BUSY|MASTERDOWN|MISCONF|OOM|READONLY'
        . '|EXECABORT|CLUSTERDOWN|MOVED|ASK|CROSSSLOT|TRYAGAIN|DENIED|NOPROTO';

    private Redis|ClientInterface|null $connected = null;

    /** @phpstan-ignore property.onlyWritten (only held, until the provider lets go of it) */
    private Redis|ClientInterface|null $failed = null;

    /**
     * @param Redis|ClientInterface|Closure(): (Redis|ClientInterface) $client a closure is only called when features
     *     are first needed, and a failure to connect in it is handled like any other failure of the store. It is called
     *     again after a failure, which a long running process needs with phpredis: once that has failed to reconnect,
     *     it does not try again
     */
    public function __construct(
        #[SensitiveParameter] private readonly Redis|ClientInterface|Closure $client,
        private readonly string $prefix = 'featurehub',
    ) {
    }

    /**
     * Lets go of a client that failed, which can run its destructor. The provider calls it once it is not reading.
     *
     * @internal
     */
    public function releaseFailedClient(): void
    {
        $this->failed = null;
    }

    public function sha(StoreTarget $target): ?string
    {
        $key = $this->featuresKey($target) . '_sha';

        return self::text($this->read(static fn (Redis|ClientInterface $client) => $client->get($key)));
    }

    public function load(StoreTarget $target): ?StoredFeatures
    {
        $key = $this->featuresKey($target);
        // read together, as writers set them together: the sha is always that of these features
        $values = $this->read(static fn (Redis|ClientInterface $client) => $client->mget([$key . '_sha', $key]));
        $sha = self::text($values[0] ?? null);
        $json = self::text($values[1] ?? null);
        if ($sha === null || $json === null) {
            return null;
        }

        $features = json_decode($json, true);
        if (!is_array($features) || !array_is_list($features)) {
            throw new UnexpectedValueException("the redis key $key does not hold a JSON array of features");
        }

        return new StoredFeatures($sha, $features);
    }

    private function featuresKey(StoreTarget $target): string
    {
        return $this->prefix . '_' . $target->environmentId;
    }

    /** @param Closure(Redis|ClientInterface): mixed $command */
    private function read(Closure $command): mixed
    {
        try {
            $client = $this->connected ??= $this->client instanceof Closure ? ($this->client)() : $this->client;
            if (!$client instanceof Redis) {
                return $command($client);
            }
            // phpredis gives false for an error Redis replies with, such as a missing password, as for a missing key
            $client->clearLastError();
            $value = $command($client);
            $error = $client->getLastError();

            return $error === null ? $value : throw new RedisException($error);
        } catch (Throwable $e) {
            $this->failed = $this->connected;
            $this->connected = null;
            throw new RuntimeException('Redis could not be read: ' . self::kindOf($e));
        }
    }

    /**
     * What went wrong, without the error's own words: they can repeat the password or the address, and the provider
     * logs this.
     */
    private static function kindOf(Throwable $e): string
    {
        $kind = $e::class;
        if ($e instanceof RedisException || $e instanceof PredisException) {
            $message = $e->getMessage();
            foreach (['Connection refused', 'timed out', 'went away', 'getaddrinfo'] as $known) {
                if (str_contains($message, $known)) {
                    return "$kind: $known";
                }
            }
            if (preg_match('/^(?:' . self::ERROR_CODES . ')(?= )/', $message, $code) === 1) {
                return "$kind: $code[0]";
            }
        }

        return $kind . ' at ' . $e->getFile() . ':' . $e->getLine();
    }

    /** phpredis gives false for a missing key, and Predis null */
    private static function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
