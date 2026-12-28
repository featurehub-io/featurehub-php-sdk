<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Tests;

use Closure;
use FeatureHub\Sdk\FeatureHubProvider;
use FeatureHub\Sdk\Store\RedisFeatureStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Predis\Client;
use Predis\ClientInterface;
use Predis\Response\ServerException;
use Psr\Log\AbstractLogger;
use RedisException;
use RuntimeException;

/** featurehub-protocol.yaml errors-in-logs and urls-in-logs: what Redis and its clients say can hold the password */
final class RedisErrorsTest extends TestCase
{
    private const REPEATED = 'ERR unknown command `AUTH`, with args beginning with: `ling`, `always-wonder`';

    /** @return array<string, array{Closure(): ClientInterface, string}> */
    public static function errors(): array
    {
        $url = 'redis://ling:always-wonder@omu:port';

        return [
            'predis, connecting' => [fn () => throw new ServerException(self::REPEATED), 'ServerException: ERR'],
            'phpredis, connecting' => [fn () => throw new RedisException(self::REPEATED), 'RedisException: ERR'],
            'a wrong password' => [
                fn () => throw new RedisException('WRONGPASS always-wonder is wrong'),
                'RedisException: WRONGPASS',
            ],
            'one with another before it' => [
                fn () => throw new RuntimeException('no', 0, new RedisException(self::REPEATED)),
                'RuntimeException',
            ],
            'a URL that is not valid' => [fn () => new Client($url), 'InvalidArgumentException'],
            'a connection' => [
                fn () => throw new RedisException("Connection refused [$url]"),
                'RedisException: Connection refused',
            ],
            'not an error code' => [fn () => throw new RedisException('ALWAYS-wonder always-wonder'), 'RedisException'],
        ];
    }

    /** @param Closure(): ClientInterface $connect */
    #[DataProvider('errors')]
    public function testLogsOnlyTheKindOfError(Closure $connect, string $expected): void
    {
        $this->assertLogsOnly($expected, new RedisFeatureStore($connect));
    }

    public function testAReadLogsOnlyTheKindOfError(): void
    {
        $client = $this->createStub(ClientInterface::class);
        $client->method('__call')->willThrowException(new ServerException(self::REPEATED));
        $this->assertLogsOnly('ServerException: ERR', new RedisFeatureStore($client));
    }

    private function assertLogsOnly(string $expected, RedisFeatureStore $store): void
    {
        $logger = new class extends AbstractLogger {
            public string $text = '';

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                // with the exceptions before each one, as many loggers have them
                $this->text .= $message . implode("\n", array_map(strval(...), $context));
            }
        };
        $provider = new FeatureHubProvider('default/a1b2c3/ling*orm', $store, logger: $logger);
        $details = $provider->resolveStringValue('ling', 'keep silent');

        $this->assertSame('keep silent', $details->getValue());
        $this->assertStringContainsString($expected, $logger->text);
        $this->assertStringNotContainsString('always-wonder', $logger->text);
        $error = (string) $details->getError()?->getResolutionErrorMessage();
        $this->assertStringNotContainsString('always-wonder', $error);
    }
}
