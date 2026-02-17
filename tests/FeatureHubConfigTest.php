<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Tests;

use FeatureHub\Sdk\ClientEvalFeatureContext;
use FeatureHub\Sdk\EdgeService;
use FeatureHub\Sdk\FeatureHubConfig;
use FeatureHub\Sdk\InternalFeatureRepository;
use FeatureHub\Sdk\ServerEvalFeatureContext;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\TestCase;

class FeatureHubConfigTest extends TestCase
{
    private EdgeService|MockInterface $mockEdge;
    private InternalFeatureRepository|MockInterface $mockRepo;

    protected function setUp(): void
    {
        $this->mockEdge = Mockery::mock(EdgeService::class);
        $this->mockRepo = Mockery::mock(InternalFeatureRepository::class);
    }

    protected function tearDown(): void
    {
        Mockery::close();
    }

    public function testApiKeysMustBeConsistentType(): void
    {
        $this->expectException(\TypeError::class);
        new FeatureHubConfig('http://localhost/', ['abc*123', '123', 'xyz']);
    }

    public function testEdgeUrlMustBeSet(): void
    {
        $this->expectException(\TypeError::class);
        new FeatureHubConfig(null, ['abc', '123', 'xyz']);
    }

    public function testConfigDetectsClientEval(): void
    {
        $this->assertTrue(
            (new FeatureHubConfig('http://localhost/', ['abc*123']))->clientEvaluated()
        );
    }

    public function testConfigDetectsServerEval(): void
    {
        $this->assertFalse(
            (new FeatureHubConfig('http://localhost/', ['abc123']))->clientEvaluated()
        );
    }

    public function testEdgeUrlAlwaysEndsWithSlash(): void
    {
        $this->assertSame(
            'http://localhost/',
            (new FeatureHubConfig('http://localhost', ['abc123']))->getHost()
        );
    }

    public function testApiKeysArePreserved(): void
    {
        $this->assertSame(
            ['abc', '123', 'xyz'],
            (new FeatureHubConfig('http://localhost/', ['abc', '123', 'xyz']))->getApiKeys()
        );
    }

    public function testWeCanReplaceTheRepository(): void
    {
        $cfg = new FeatureHubConfig('http://localhost/', ['abc', '123', 'xyz']);
        $repo = $cfg->repository();
        $cfg->repository($this->mockRepo);
        $this->assertNotSame($repo, $cfg->repository());
    }

    public function testInitFhClientSuccess(): void
    {
        $this->mockEdge->shouldReceive('poll')->once();
        $this->mockEdge->shouldReceive('close')->once();

        $cfg = new FeatureHubConfig(
            'http://localhost/',
            ['abc', '123', 'xyz'],
            $this->mockRepo,
            fn($rep, $keys, $edgeProvider) => $this->mockEdge
        );

        $this->assertSame($this->mockEdge, $cfg->getOrCreateEdgeService());
        $cfg->init();
        $cfg->close();

        $this->mockEdge->shouldHaveReceived('poll')->once();
        $this->mockEdge->shouldHaveReceived('close')->once();
    }

    public function testConfigHandsOverServerContext(): void
    {
        $cfg = new FeatureHubConfig(
            'http://localhost/',
            ['abc', '123', 'xyz'],
            $this->mockRepo,
            fn($rep, $keys, $edgeUrl) => $this->mockEdge
        );

        $ctx = $cfg->newContext();
        $this->assertInstanceOf(ServerEvalFeatureContext::class, $ctx);
        $this->assertNotInstanceOf(ClientEvalFeatureContext::class, $ctx);
    }

    public function testConfigHandsOverClientContext(): void
    {
        $cfg = new FeatureHubConfig(
            'http://localhost/',
            ['abc*123', '123*abc', 'xyz*abc'],
            $this->mockRepo,
            fn($rep, $keys, $edgeUrl) => $this->mockEdge
        );

        $ctx = $cfg->newContext();
        $this->assertNotInstanceOf(ServerEvalFeatureContext::class, $ctx);
        $this->assertInstanceOf(ClientEvalFeatureContext::class, $ctx);
    }

    public function testReplaceEdgeProviderAndRequest(): void
    {
        $cfg = new FeatureHubConfig(
            'http://localhost/',
            ['abc*123', '123*abc', 'xyz*abc'],
            $this->mockRepo
        );
        $cfg->edgeServiceProvider(fn($rep, $keys, $edgeUrl) => $this->mockEdge);
        $this->assertSame($this->mockEdge, $cfg->getOrCreateEdgeService());
    }

    public function testConfigEdgeService(): void
    {
        $cfg = new FeatureHubConfig(
            'http://localhost/',
            ['abc*123', '123*abc', 'xyz*abc'],
            $this->mockRepo
        );

        $this->assertInstanceOf(EdgeService::class, $cfg->getOrCreateEdgeService());
    }

    public function testConfigClosesPreviousEdgeService(): void
    {
        $edge = Mockery::mock(EdgeService::class);
        $edgeProvider = fn($rep, $keys, $edgeUrl) => $edge;
        $edge->shouldReceive('close')->once();

        $cfg = new FeatureHubConfig('http://localhost', ['123'], $this->mockRepo, $edgeProvider);
        $firstEdge = $cfg->getOrCreateEdgeService();
        $this->assertSame($edge, $firstEdge);

        $newEdgeProvider = fn($rep, $keys, $edgeUrl) => Mockery::mock(EdgeService::class);
        $cfg->edgeServiceProvider($newEdgeProvider);
    }
}
