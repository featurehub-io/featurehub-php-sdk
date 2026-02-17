<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Tests;

use FeatureHub\Sdk\EdgeService;
use FeatureHub\Sdk\FeatureState;
use FeatureHub\Sdk\InternalFeatureRepository;
use FeatureHub\Sdk\ServerEvalFeatureContext;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\TestCase;

class ServerEvalFeatureContextTest extends TestCase
{
    private InternalFeatureRepository|MockInterface $mockRepo;
    private FeatureState|MockInterface $mockFeature;
    private EdgeService|MockInterface $mockEdge;
    private ServerEvalFeatureContext $clientContext;

    protected function setUp(): void
    {
        $this->mockRepo = Mockery::mock(InternalFeatureRepository::class);
        $this->mockFeature = Mockery::mock(FeatureState::class);
        $this->mockEdge = Mockery::mock(EdgeService::class);
        $this->mockRepo->shouldReceive('feature')->andReturn($this->mockFeature)->byDefault();

        $this->clientContext = new ServerEvalFeatureContext($this->mockRepo, $this->mockEdge);
    }

    protected function tearDown(): void
    {
        Mockery::close();
    }

    public function testBuildWaitsForEdgePollWhenNoAttrs(): void
    {
        $this->mockEdge->shouldReceive('poll')->once();
        $result = $this->clientContext->build();
        $this->assertSame($this->clientContext, $result);
    }

    public function testSyncBuildWorks(): void
    {
        $this->mockEdge->shouldReceive('poll')->once();
        $result = $this->clientContext->buildSync();
        $this->assertSame($this->clientContext, $result);
    }

    public function testEncodesAttributesAndChangesHeadersWhenAttrs(): void
    {
        $this->mockRepo->shouldReceive('notReady')->once();
        $this->mockEdge->shouldReceive('contextChange')->with('userkey=fred&piffle=a%2B')->once();

        $result = $this->clientContext->userKey('fred')->attributeValues('piffle', ['a+', 'b', 'c'])->build();
        $this->assertSame($this->clientContext, $result);
    }

    public function testRequestsFeatureDoNotUseWithContext(): void
    {
        $this->mockRepo->shouldReceive('feature')->with('X')->andReturn($this->mockFeature);
        $result = $this->clientContext->feature('X');
        $this->assertSame($this->mockFeature, $result);
    }
}
