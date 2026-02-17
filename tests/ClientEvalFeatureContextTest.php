<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Tests;

use FeatureHub\Sdk\ClientEvalFeatureContext;
use FeatureHub\Sdk\EdgeService;
use FeatureHub\Sdk\FeatureState;
use FeatureHub\Sdk\InternalFeatureRepository;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\TestCase;

class ClientEvalFeatureContextTest extends TestCase
{
    private InternalFeatureRepository|MockInterface $mockRepo;
    private FeatureState|MockInterface $mockFeature;
    private EdgeService|MockInterface $mockEdge;
    private ClientEvalFeatureContext $clientContext;

    protected function setUp(): void
    {
        $this->mockRepo = Mockery::mock(InternalFeatureRepository::class);
        $this->mockFeature = Mockery::mock(FeatureState::class);
        $this->mockEdge = Mockery::mock(EdgeService::class);
        $this->mockRepo->shouldReceive('feature')->andReturn($this->mockFeature)->byDefault();

        $this->clientContext = new ClientEvalFeatureContext($this->mockRepo, $this->mockEdge);
    }

    protected function tearDown(): void
    {
        Mockery::close();
    }

    public function testBuildWaitsForEdgePoll(): void
    {
        $this->mockEdge->shouldReceive('poll')->once();
        $result = $this->clientContext->build();
        $this->assertSame($this->clientContext, $result);
    }

    public function testRequestsFeatureWithContext(): void
    {
        $this->mockFeature->shouldReceive('withContext')->with($this->clientContext)->andReturn($this->mockFeature);
        $result = $this->clientContext->feature('X');
        $this->assertSame($this->mockFeature, $result);
    }
}
