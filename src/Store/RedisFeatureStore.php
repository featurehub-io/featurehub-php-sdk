<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Store;

use Closure;
use Predis\ClientInterface;
use Redis;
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
    /**
     * @param Redis|ClientInterface|Closure(): (Redis|ClientInterface) $client a closure is only called when features
     *     are first needed, and a failure to connect in it is handled like any other failure of the store
     */
    public function __construct(
        private Redis|ClientInterface|Closure $client,
        private readonly string $prefix = 'featurehub',
    ) {
    }

    public function sha(StoreTarget $target): ?string
    {
        return self::text($this->client()->get($this->featuresKey($target) . '_sha'));
    }

    public function load(StoreTarget $target): ?StoredFeatures
    {
        $key = $this->featuresKey($target);
        // read together, as writers set them together: the sha is always that of these features
        $values = $this->client()->mget([$key . '_sha', $key]);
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

    private function client(): Redis|ClientInterface
    {
        if ($this->client instanceof Closure) {
            $this->client = ($this->client)();
        }

        return $this->client;
    }

    /** phpredis gives false for a missing key, and Predis null */
    private static function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
