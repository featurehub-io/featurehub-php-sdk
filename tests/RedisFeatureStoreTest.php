<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Tests;

use Closure;
use FeatureHub\Sdk\FeatureHubProvider;
use FeatureHub\Sdk\Store\RedisFeatureStore;
use FeatureHub\Sdk\Store\StoreTarget;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Predis\Client;
use Redis;
use RuntimeException;
use UnexpectedValueException;

/**
 * Needs a Redis at REDIS_HOST (and REDIS_PORT); skipped without one.
 */
#[Group('redis')]
final class RedisFeatureStoreTest extends TestCase
{
    private const FEATURES = '[{"id":"1","key":"ling","l":false,"version":3,"type":"STRING","value":"หลิงหลิง"}]';

    private string $environmentId;
    private Client $redis;

    protected function setUp(): void
    {
        $host = getenv('REDIS_HOST');
        if ($host === false) {
            $this->markTestSkipped('REDIS_HOST is not set');
        }
        $this->redis = new Client(['host' => $host, 'port' => self::port()]);
        $this->environmentId = 'php-sdk-test-' . bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        if (isset($this->environmentId)) {
            foreach (['featurehub', 'fwend'] as $prefix) {
                $this->redis->del(["{$prefix}_{$this->environmentId}", "{$prefix}_{$this->environmentId}_sha"]);
            }
        }
    }

    private static function port(): int
    {
        return (int) (getenv('REDIS_PORT') ?: 6379);
    }

    private function write(string $features, string $sha, string $prefix = 'featurehub'): void
    {
        $this->redis->set("{$prefix}_{$this->environmentId}", $features);
        $this->redis->set("{$prefix}_{$this->environmentId}_sha", $sha);
    }

    private function apiKey(): string
    {
        return "default/{$this->environmentId}/ling*orm";
    }

    /** @return array<string, array{Closure(): (Redis|Client)}> */
    public static function clients(): array
    {
        return [
            'predis' => [fn () => new Client(['host' => getenv('REDIS_HOST'), 'port' => self::port()])],
            'phpredis' => [function () {
                if (!extension_loaded('redis')) {
                    self::markTestSkipped('the redis extension is not loaded');
                }
                $redis = new Redis();
                $redis->connect((string) getenv('REDIS_HOST'), self::port());

                return $redis;
            }],
        ];
    }

    #[DataProvider('clients')]
    public function testReadsWhatOtherSdksWrite(Closure $connect): void
    {
        $store = new RedisFeatureStore($connect());
        $target = new StoreTarget($this->apiKey());
        $this->assertNull($store->sha($target));
        $this->assertNull($store->load($target));

        $this->write(self::FEATURES, 'sha-1');
        $this->assertSame('sha-1', $store->sha($target));
        $loaded = $store->load($target);
        $this->assertSame('sha-1', $loaded?->sha);
        $this->assertSame(json_decode(self::FEATURES, true), $loaded->features);
    }

    #[DataProvider('clients')]
    public function testProvider(Closure $connect): void
    {
        $this->write(self::FEATURES, 'sha-1', 'fwend');
        $provider = new FeatureHubProvider($this->apiKey(), new RedisFeatureStore($connect, 'fwend'), 0);
        $this->assertSame('หลิงหลิง', $provider->resolveStringValue('ling', '')->getValue());

        $this->write(str_replace('หลิงหลิง', '鄺玲玲', self::FEATURES), 'sha-2', 'fwend');
        $this->assertSame('鄺玲玲', $provider->resolveStringValue('ling', '')->getValue());
    }

    public function testUnreadableFeatures(): void
    {
        $this->write('{not json', 'sha-1');
        $this->expectException(UnexpectedValueException::class);
        (new RedisFeatureStore($this->redis))->load(new StoreTarget($this->apiKey()));
    }

    public function testRedisThatCannotBeReached(): void
    {
        $provider = new FeatureHubProvider(
            $this->apiKey(),
            new RedisFeatureStore(fn () => throw new RuntimeException('keep silent')),
        );
        $this->assertSame('always wonder', $provider->resolveStringValue('ling', 'always wonder')->getValue());
        $this->assertFalse($provider->isReady());
    }
}
