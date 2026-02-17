<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Tests;

use FeatureHub\Sdk\EdgeService;
use Mockery;
use PHPUnit\Framework\TestCase;

class EdgeServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
    }

    public function testEdgeServiceInterfaceMethodsAreCallable(): void
    {
        $edge = Mockery::mock(EdgeService::class);
        $edge->shouldReceive('poll')->once();
        $edge->shouldReceive('close')->once();
        $edge->shouldReceive('clientEvaluated')->once()->andReturn(false);
        $edge->shouldReceive('contextChange')->with('sausage')->once();

        $edge->poll();
        $edge->close();
        $edge->clientEvaluated();
        $edge->contextChange('sausage');

        $this->assertTrue(true); // If we get here, all methods are callable
    }
}
