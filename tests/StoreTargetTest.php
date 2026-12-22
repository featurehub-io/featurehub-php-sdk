<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Tests;

use FeatureHub\Sdk\Store\StoreTarget;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class StoreTargetTest extends TestCase
{
    #[TestWith(['default/a1b2c3/key*secret', 'a1b2c3'])]
    #[TestWith(['a1b2c3/key*', 'a1b2c3'])]
    public function testEnvironmentId(string $apiKey, string $environmentId): void
    {
        $this->assertSame($environmentId, (new StoreTarget($apiKey))->environmentId);
    }

    #[TestWith(['nonsense*', 'names no environment'])]
    #[TestWith(['/key*', 'names no environment'])]
    #[TestWith(['default//key*', 'names no environment'])]
    #[TestWith(['omu/default/a1b2c3/key*', 'names no environment'])]
    #[TestWith(['a1b2c3/key*,d4e5f6/key*', 'a single API key'])]
    #[TestWith(['default/a1b2c3/key* default/d4e5f6/key*', 'a single API key'])]
    public function testRefuses(string $apiKey, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        new StoreTarget($apiKey);
    }
}
