<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Tests;

use FeatureHub\Sdk\ClientContext;
use FeatureHub\Sdk\FeatureStateHolder;
use FeatureHub\Sdk\Interceptors\InterceptorValue;
use FeatureHub\Sdk\InternalFeatureRepository;
use FeatureHub\Sdk\Strategy\Applied;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\TestCase;

class FeatureStateHolderTest extends TestCase
{
    private InternalFeatureRepository|MockInterface $repo;

    protected function setUp(): void
    {
        $this->repo = Mockery::mock(InternalFeatureRepository::class);
        $this->repo->shouldReceive('findInterceptor')->andReturn(null)->byDefault();
    }

    protected function tearDown(): void
    {
        Mockery::close();
    }

    private function feature(string $featureType, mixed $val): array
    {
        $result = [
            'id' => '1',
            'version' => 1,
            'l' => false,
            'type' => $featureType,
        ];

        if ($val !== null) {
            $result['value'] = $val;
        }

        return $result;
    }

    public function testEmpty(): void
    {
        $fh = new FeatureStateHolder('E', $this->repo);
        $this->assertSame(-1, $fh->getVersion());
        $this->assertNull($fh->getId());
        $this->assertFalse($fh->isLocked());
        $this->assertFalse($fh->isValueSet());
    }

    public function testBasicBoolean(): void
    {
        $f = $this->feature('BOOLEAN', false);
        $fh = new FeatureStateHolder('F', $this->repo, $f);
        $this->assertSame(1, $fh->getVersion());
        $this->assertSame('1', $fh->getId());
        $this->assertFalse($fh->isLocked());
        $this->assertTrue($fh->isValueSet());

        $this->assertFalse($fh->getBoolean());
        $this->assertFalse($fh->getFlag());
        $this->assertFalse($fh->isEnabled());

        $f['value'] = true;
        $fh->setFeatureState($f);
        $this->assertTrue($fh->getBoolean());
        $this->assertTrue($fh->getFlag());
        $this->assertTrue($fh->isEnabled());

        $this->assertNull($fh->getRawJson());
        $this->assertNull($fh->getNumber());
        $this->assertNull($fh->getString());
    }

    public function testBasicNumber(): void
    {
        $f = $this->feature('NUMBER', 24.6);
        $fh = new FeatureStateHolder('N', $this->repo, $f);
        $this->assertSame(1, $fh->getVersion());
        $this->assertSame('1', $fh->getId());
        $this->assertFalse($fh->isLocked());
        $this->assertTrue($fh->isValueSet());

        $this->assertNull($fh->getRawJson());
        $this->assertNull($fh->getBoolean());
        $this->assertNull($fh->getFlag());
        $this->assertNull($fh->getString());

        $this->assertSame(24.6, $fh->getNumber());
    }

    public function testBasicString(): void
    {
        $f = $this->feature('STRING', 'hoolah');
        $fh = new FeatureStateHolder('S', $this->repo, $f);
        $this->assertSame(1, $fh->getVersion());
        $this->assertSame('1', $fh->getId());
        $this->assertFalse($fh->isLocked());
        $this->assertTrue($fh->isValueSet());

        $f['l'] = true;
        $fh->setFeatureState($f);
        $this->assertTrue($fh->isLocked());

        $this->assertNull($fh->getRawJson());
        $this->assertNull($fh->getBoolean());
        $this->assertNull($fh->getFlag());
        $this->assertNull($fh->getNumber());
        $this->assertSame('hoolah', $fh->getString());
    }

    public function testBasicJson(): void
    {
        $f = $this->feature('JSON', 'hoolah');
        $fh = new FeatureStateHolder('S', $this->repo, $f);
        $this->assertSame(1, $fh->getVersion());
        $this->assertSame('1', $fh->getId());
        $this->assertFalse($fh->isLocked());
        $this->assertTrue($fh->isValueSet());

        $this->assertNull($fh->getString());
        $this->assertNull($fh->getBoolean());
        $this->assertNull($fh->getFlag());
        $this->assertNull($fh->getNumber());
        $this->assertSame('hoolah', $fh->getRawJson());

        $this->repo->shouldHaveReceived('findInterceptor');
    }

    public function testInterceptorNotCalledIfLocked(): void
    {
        $f = $this->feature('BOOLEAN', false);
        $f['l'] = true;
        $fh = new FeatureStateHolder('L', $this->repo, $f);
        $this->assertTrue($fh->isLocked());
        $this->assertFalse($fh->getFlag());
        $this->repo->shouldNotHaveReceived('findInterceptor');
    }

    public function testEnsureInterceptorValueUsed(): void
    {
        $f = $this->feature('BOOLEAN', false);
        $fh = new FeatureStateHolder('L', $this->repo, $f);
        $this->assertFalse($fh->getFlag());
        $this->repo->shouldReceive('findInterceptor')->andReturn(new InterceptorValue('true'));
        $this->assertTrue($fh->getFlag());
    }

    public function testContextEvaluationTriggered(): void
    {
        $f = $this->feature('BOOLEAN', false);
        $ctx = Mockery::mock(ClientContext::class);
        $fh = new FeatureStateHolder('L', $this->repo, $f);
        $this->assertFalse($fh->getFlag());
        $fhCtx = $fh->withContext($ctx);
        $this->repo->shouldReceive('apply')->andReturn(new Applied(true, 'true'));
        $this->assertFalse($fh->getFlag());
        $this->assertTrue($fhCtx->getFlag());
        $this->repo->shouldHaveReceived('apply')->once();

        $this->assertFalse($fh->getValue());
        $this->assertTrue($fhCtx->getValue());

        $this->assertSame('L', $fh->getKey());
    }

    public function testRawFullFeature(): void
    {
        $data = json_decode('{
            "id": "227dc2e8-59e8-424a-b510-328ef52010f7",
            "key": "SUBMIT_COLOR_BUTTON",
            "l": true,
            "version": 28,
            "type": "STRING",
            "value": "orange",
            "strategies": [
              {
                "id": "7000b097-3fcb-4cfb-bd7c-be1640fe0503",
                "value": "green",
                "attributes": [
                  {
                    "conditional": "EQUALS",
                    "fieldName": "country",
                    "values": ["australia"],
                    "type": "STRING"
                  }
                ]
              }
            ]
        }', true);

        $fh = new FeatureStateHolder('SUBMIT_COLOR_BUTTON', $this->repo);
        $fh->setFeatureState($data);
        $this->assertTrue($fh->isLocked());
        $this->assertSame('orange', $fh->getString());
    }
}
