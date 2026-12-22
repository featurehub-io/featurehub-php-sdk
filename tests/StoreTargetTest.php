<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Tests;

use FeatureHub\Sdk\Store\StoreTarget;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class StoreTargetTest extends TestCase
{
    #[TestWith(['default/a1b2c3/key*secret', 'a1b2c3'])]
    #[TestWith(['a1b2c3/key*', 'a1b2c3'])]
    #[TestWith(['nonsense*', '3ea0f571-c153-48bf-9543-df76c6f9ca50'])]
    public function testEnvironmentId(string $apiKey, string $environmentId): void
    {
        $this->assertSame($environmentId, (new StoreTarget($apiKey))->environmentId);
    }
}
