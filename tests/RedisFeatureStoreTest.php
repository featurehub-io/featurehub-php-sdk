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
use Predis\Response\ServerException;
use Redis;
use RedisException;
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

    #[DataProvider('clients')]
    public function testKeepsItsFeaturesWhenRedisHoldsNoneItCanRead(Closure $connect): void
    {
        $this->write(self::FEATURES, 'sha-1');
        $provider = new FeatureHubProvider($this->apiKey(), new RedisFeatureStore($connect), 0);
        $this->assertTrue($provider->isReady());

        $this->write('{not json', 'sha-2');
        $this->assertSame('หลิงหลิง', $provider->resolveStringValue('ling', '')->getValue());

        $this->redis->del("featurehub_{$this->environmentId}");
        $this->assertSame('หลิงหลิง', $provider->resolveStringValue('ling', '')->getValue());

        $this->write(str_replace('หลิงหลิง', '鄺玲玲', self::FEATURES), 'sha-3');
        $this->assertSame('鄺玲玲', $provider->resolveStringValue('ling', '')->getValue());
    }

    /** it only ever reads, so it works with a login that allows nothing else */
    #[DataProvider('clients')]
    public function testNeedsOnlyToRead(Closure $connect): void
    {
        $user = $this->environmentId;
        $this->redis->executeRaw(
            ['ACL', 'SETUSER', $user, 'on', '>ormkorn', '~featurehub_*', 'resetchannels', '-@all', '+get', '+mget'],
        );
        try {
            $login = function () use ($connect, $user): Redis|Client {
                $client = $connect();
                if ($client instanceof Redis) {
                    $client->auth([$user, 'ormkorn']);

                    return $client;
                }

                return new Client([
                    'host' => getenv('REDIS_HOST'),
                    'port' => self::port(),
                    'username' => $user,
                    'password' => 'ormkorn',
                ]);
            };
            $provider = new FeatureHubProvider($this->apiKey(), new RedisFeatureStore($login), 0);
            $this->assertFalse($provider->isReady());
            $this->assertSame(0, $this->redis->exists("featurehub_{$this->environmentId}"));

            $this->write(self::FEATURES, 'sha-1');
            $this->assertSame('หลิงหลิง', $provider->resolveStringValue('ling', '')->getValue());
            $this->write(str_replace('หลิงหลิง', '鄺玲玲', self::FEATURES), 'sha-2');
            $this->assertSame('鄺玲玲', $provider->resolveStringValue('ling', '')->getValue());
        } finally {
            $this->redis->executeRaw(['ACL', 'DELUSER', $user]);
        }
    }

    /** phpredis does not throw it */
    #[DataProvider('clients')]
    public function testAnErrorFromRedisIsAFailure(Closure $connect): void
    {
        $this->write(self::FEATURES, 'sha-1');
        $user = $this->environmentId;
        $this->redis->executeRaw(['ACL', 'SETUSER', $user, 'on', '>ormkorn', '~*', '-@all', '+hello', '+client']);
        $client = $connect();
        if ($client instanceof Redis) {
            $client->auth([$user, 'ormkorn']);
        } else {
            $parameters = ['host' => getenv('REDIS_HOST'), 'port' => self::port()];
            $client = new Client($parameters + ['username' => $user, 'password' => 'ormkorn']);
        }
        $store = new RedisFeatureStore($client);
        $target = new StoreTarget($this->apiKey());
        try {
            foreach (['sha', 'load'] as $method) {
                try {
                    $store->$method($target);
                    $this->fail("$method did not fail");
                } catch (RedisException | ServerException $e) {
                    $this->assertStringContainsString('NOPERM', $e->getMessage());
                }
            }
            // and it is not taken for the next command's
            $this->redis->executeRaw(['ACL', 'SETUSER', $user, '+get']);
            $this->assertSame('sha-1', $store->sha($target));
        } finally {
            $this->redis->executeRaw(['ACL', 'DELUSER', $user]);
        }
    }

    public function testUnreadableFeatures(): void
    {
        $this->write('{not json', 'sha-1');
        $this->expectException(UnexpectedValueException::class);
        (new RedisFeatureStore($this->redis))->load(new StoreTarget($this->apiKey()));
    }

    #[DataProvider('clients')]
    public function testConnectsAgainAfterFailing(Closure $connect): void
    {
        $this->write(self::FEATURES, 'sha-1');
        $connections = 0;
        $store = new RedisFeatureStore(function () use ($connect, &$connections): Redis|Client {
            // nothing listens on port 1, and a Predis client only finds out when it is used
            return ++$connections === 1 ? new Client(['host' => '127.0.0.1', 'port' => 1]) : $connect();
        });
        $provider = new FeatureHubProvider($this->apiKey(), $store, 0);

        $this->assertFalse($provider->isReady());
        $this->assertTrue($provider->isReady());
        $this->assertTrue($provider->isReady());
        $this->assertSame(2, $connections);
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
