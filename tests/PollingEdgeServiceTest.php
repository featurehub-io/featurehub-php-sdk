<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Tests;

use FeatureHub\Sdk\InternalFeatureRepository;
use FeatureHub\Sdk\PollingEdgeService;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\TestCase;

class PollingEdgeServiceTest extends TestCase
{
    private InternalFeatureRepository|MockInterface $repo;

    protected function setUp(): void
    {
        $this->repo = Mockery::mock(InternalFeatureRepository::class);
    }

    protected function tearDown(): void
    {
        Mockery::close();
    }

    private function createClient(array $responses, array &$history = []): Client
    {
        $mock = new MockHandler($responses);
        $handlerStack = HandlerStack::create($mock);
        $handlerStack->push(Middleware::history($history));
        return new Client(['handler' => $handlerStack]);
    }

    public function testSuccessBaseCase(): void
    {
        $history = [];
        $client = $this->createClient([
            new Response(200, [], json_encode([['features' => [['a' => 1]]]])),
        ], $history);

        $this->repo->shouldReceive('notify')->with('features', [['a' => 1]])->once();

        $poller = new PollingEdgeService('http://localhost/', ['123'], $this->repo, 0, $client);
        $poller->poll();

        $this->repo->shouldHaveReceived('notify')->with('features', [['a' => 1]]);
        $this->assertFalse($poller->isCancelled());
    }

    public function testSuccessHasCacheControl(): void
    {
        $history = [];
        $client = $this->createClient([
            new Response(200, ['cache-control' => 'private, max-age=20', 'etag' => 'abcde'], json_encode([])),
            new Response(236, ['cache-control' => 'private, max-age=16'], json_encode([])),
        ], $history);

        $this->repo->shouldReceive('notify');

        $poller = new PollingEdgeService('http://localhost/', ['123'], $this->repo, 0, $client);
        $poller->poll();
        $this->assertSame(20, $poller->getInterval());

        $poller->poll();

        // Verify second request has etag
        $this->assertCount(2, $history);
        $secondRequest = $history[1]['request'];
        $this->assertSame('abcde', $secondRequest->getHeaderLine('if-none-match'));

        $this->assertSame(16, $poller->getInterval());
        $this->assertTrue($poller->isStopped());
    }

    public function testPollerUsesServerEvalKey(): void
    {
        $history = [];
        $client = $this->createClient([
            new Response(200, [], json_encode([])),
        ], $history);

        $this->repo->shouldReceive('notify');

        $poller = new PollingEdgeService('http://localhost/', ['123'], $this->repo, 0, $client);
        $poller->contextChange('1234');

        $this->assertCount(1, $history);
        $request = $history[0]['request'];

        $expectedSha = hash('sha256', '1234');
        $this->assertStringContainsString("contextSha={$expectedSha}", (string) $request->getUri());
        $this->assertSame('1234', $request->getHeaderLine('x-featurehub'));
    }

    public function testWithFailure(): void
    {
        $client = $this->createClient([
            new Response(404),
        ]);

        $this->repo->shouldReceive('notify')->with('failed', null)->once();

        $poller = new PollingEdgeService('http://localhost/', ['123'], $this->repo, 0, $client);
        $poller->poll();

        $this->repo->shouldHaveReceived('notify')->with('failed', null);
        $this->assertTrue($poller->isCancelled());
    }

    public function testWithDachaNotReady(): void
    {
        $client = $this->createClient([
            new Response(503),
        ]);

        $this->repo->shouldNotReceive('notify');

        $poller = new PollingEdgeService('http://localhost/', ['123'], $this->repo, 0, $client);
        $poller->poll();

        $this->assertFalse($poller->isCancelled());
    }

    public function testWithEnvironmentStale(): void
    {
        $client = $this->createClient([
            new Response(236, [], json_encode([['features' => [['a' => 1]]]])),
        ]);

        $this->repo->shouldReceive('notify')->with('features', [['a' => 1]])->once();

        $poller = new PollingEdgeService('http://localhost/', ['123'], $this->repo, 0, $client);
        $poller->poll();

        $this->repo->shouldHaveReceived('notify')->with('features', [['a' => 1]]);
        $this->assertFalse($poller->isCancelled());
        $this->assertTrue($poller->isStopped());
    }
}
