<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Tests;

use Closure;
use FeatureHub\Sdk\FeatureHubProvider;
use FeatureHub\Sdk\Store\FeatureStore;
use FeatureHub\Sdk\Store\RedisFeatureStore;
use FeatureHub\Sdk\Store\StoredFeatures;
use FeatureHub\Sdk\Store\StoreTarget;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Predis\Client;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Throwable;

/**
 * featurehub-protocol.yaml stack-traces: error reporters send the arguments in an exception's trace, which PHP keeps
 * unless it is configured not to
 */
final class StackTracesTest extends TestCase
{
    private const API_KEY = 'default/a1b2c3/ling-keep-silent*orm';
    private const REDIS_URL = 'redis://ling:always-wonder@127.0.0.1:1';

    private string $ignoreArgs;

    protected function setUp(): void
    {
        $this->ignoreArgs = (string) ini_set('zend.exception_ignore_args', '0');
    }

    protected function tearDown(): void
    {
        ini_set('zend.exception_ignore_args', $this->ignoreArgs);
    }

    /** @return array<string, array{Closure(): mixed}> */
    public static function refused(): array
    {
        $url = self::REDIS_URL;

        return [
            'a server evaluated key' => [
                fn () => new FeatureHubProvider('default/a1b2c3/ling-keep-silent', new ArrayStore()),
            ],
            'a key with no environment' => [fn () => new FeatureHubProvider('ling-keep-silent*orm', new ArrayStore())],
            'several keys' => [fn () => new FeatureHubProvider(self::API_KEY . ',', new ArrayStore())],
            'no stores' => [fn () => new FeatureHubProvider(self::API_KEY, [])],
            // @phpstan-ignore argument.type
            'a URL as the store' => [fn () => new FeatureHubProvider(self::API_KEY, $url)],
            // @phpstan-ignore argument.type
            'a URL as the Redis client' => [fn () => new RedisFeatureStore($url)],
        ];
    }

    /** @param Closure(): mixed $create */
    #[DataProvider('refused')]
    public function testOfARefusedConfiguration(Closure $create): void
    {
        try {
            $create();
        } catch (Throwable $e) {
            $this->assertNoSecrets($e);

            return;
        }
        $this->fail('it was accepted');
    }

    /** @return array<string, array{Closure(): FeatureStore}> */
    public static function failing(): array
    {
        return [
            'Redis, connected when needed' => [fn () => new RedisFeatureStore(fn () => new Client(self::REDIS_URL))],
            'Redis, with its client' => [fn () => new RedisFeatureStore(new Client(self::REDIS_URL))],
            'a store of the application' => [fn () => new class implements FeatureStore {
                public function sha(StoreTarget $target): ?string
                {
                    return null;
                }

                public function load(StoreTarget $target): ?StoredFeatures
                {
                    throw new RuntimeException('keep calm');
                }
            }],
        ];
    }

    /** @param Closure(): FeatureStore $store */
    #[DataProvider('failing')]
    public function testOfAStoreThatFails(Closure $store): void
    {
        $logger = new class extends AbstractLogger {
            public ?Throwable $logged = null;

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $exception = $context['exception'] ?? null;
                $this->logged = $exception instanceof Throwable ? $exception : null;
            }
        };
        $resolve = [
            fn (FeatureHubProvider $provider) => $provider->resolveBooleanValue('ling', false),
            fn (FeatureHubProvider $provider) => $provider->resolveStringValue('ling', 'uni'),
            fn (FeatureHubProvider $provider) => $provider->resolveIntegerValue('ling', 1),
            fn (FeatureHubProvider $provider) => $provider->resolveFloatValue('ling', 1.5),
            fn (FeatureHubProvider $provider) => $provider->resolveObjectValue('ling', []),
        ];
        foreach ($resolve as $flag) {
            $logger->logged = null;
            $flag(new FeatureHubProvider(self::API_KEY, $store(), logger: $logger));

            $this->assertNotNull($logger->logged);
            $this->assertNoSecrets($logger->logged);
        }
    }

    private function assertNoSecrets(Throwable $e): void
    {
        $sdkCalls = 0;
        for (; $e !== null; $e = $e->getPrevious()) {
            $this->assertHasNoSecrets($e->getMessage());
            foreach ($e->getTrace() as $call) {
                // the SDK's own calls, not this test's or PHPUnit's
                $class = $call['class'] ?? '';
                if (str_starts_with($class, 'FeatureHub\\Sdk\\') && !str_starts_with($class, __NAMESPACE__)) {
                    $sdkCalls++;
                    // with everything the arguments hold
                    $this->assertHasNoSecrets(print_r($call['args'] ?? [], true));
                }
            }
        }
        $this->assertGreaterThan(0, $sdkCalls);
    }

    private function assertHasNoSecrets(string $text): void
    {
        // not assertStringNotContainsString, whose message has the text, which can be everything the test holds
        $this->assertFalse(str_contains($text, 'keep-silent'), 'it has the API key');
        $this->assertFalse(str_contains($text, 'always-wonder'), 'it has the password');
    }
}
