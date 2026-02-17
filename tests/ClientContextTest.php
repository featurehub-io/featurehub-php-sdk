<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Tests;

use FeatureHub\Sdk\ClientContext;
use FeatureHub\Sdk\Enum\StrategyAttributeCountryName;
use FeatureHub\Sdk\Enum\StrategyAttributeDeviceName;
use FeatureHub\Sdk\Enum\StrategyAttributePlatformName;
use FeatureHub\Sdk\FeatureState;
use FeatureHub\Sdk\InternalFeatureRepository;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\TestCase;

class ClientContextTest extends TestCase
{
    private InternalFeatureRepository|MockInterface $mockRepo;
    private FeatureState|MockInterface $mockFeature;
    private ClientContext $clientContext;

    protected function setUp(): void
    {
        $this->mockRepo = Mockery::mock(InternalFeatureRepository::class);
        $this->mockFeature = Mockery::mock(FeatureState::class);
        $this->mockRepo->shouldReceive('feature')->andReturn($this->mockFeature)->byDefault();

        $this->clientContext = new class($this->mockRepo) extends ClientContext {
            public function build(): static { return $this; }
        };
    }

    protected function tearDown(): void
    {
        Mockery::close();
    }

    public function testGetNumber(): void
    {
        $this->mockFeature->shouldReceive('getNumber')->andReturn(126.34);
        $result = $this->clientContext->getNumber('angel');
        $this->assertSame(126.34, $result);
    }

    public function testFeaturePassthrough(): void
    {
        $this->mockFeature->shouldReceive('getRawJson')->andReturn(null);
        $this->clientContext->getRawJson('raw-json');
        $this->clientContext->getJson('json');

        $this->mockFeature->shouldReceive('isValueSet')->andReturn(true);
        $this->assertTrue($this->clientContext->isSet('set'));

        $this->mockFeature->shouldReceive('isEnabled')->andReturn(true);
        $this->assertTrue($this->clientContext->isEnabled('enabled'));

        $this->mockFeature->shouldReceive('getBoolean')->andReturn(true);
        $this->assertTrue($this->clientContext->getBoolean('bool'));

        $this->mockFeature->shouldReceive('getFlag')->andReturn(true);
        $this->assertTrue($this->clientContext->getFlag('flag'));

        $this->mockFeature->shouldReceive('getString')->andReturn('Maverick');
        $this->assertSame('Maverick', $this->clientContext->getString('string'));

        $this->mockFeature->shouldReceive('getNumber')->andReturn(126.34);
        $this->assertSame(126.34, $this->clientContext->getNumber('number'));
    }

    public function testWellKnownKeys(): void
    {
        $this->assertSame('fred', $this->clientContext->userKey('fred')->getAttr(ClientContext::USER_KEY));
        $this->assertSame('mary', $this->clientContext->sessionKey('mary')->getAttr(ClientContext::SESSION));
        $this->assertSame(
            StrategyAttributeCountryName::Ukraine,
            $this->clientContext->country(StrategyAttributeCountryName::Ukraine)->getAttr(ClientContext::COUNTRY)
        );
        $this->assertSame(
            StrategyAttributeDeviceName::Desktop,
            $this->clientContext->device(StrategyAttributeDeviceName::Desktop)->getAttr(ClientContext::DEVICE)
        );
        $this->assertSame(
            StrategyAttributePlatformName::Android,
            $this->clientContext->platform(StrategyAttributePlatformName::Android)->getAttr(ClientContext::PLATFORM)
        );
        $this->assertSame('1.0-RC7', $this->clientContext->version('1.0-RC7')->getAttr(ClientContext::VERSION));
        $this->assertSame(
            'city',
            $this->clientContext->attributeValues('warehouse_id', ['city', 'smaller-city'])->getAttr('warehouse_id')
        );
        $this->assertSame('mary', $this->clientContext->getDefaultPercentageKey());
        $this->assertNull($this->clientContext->clear()->getAttr(ClientContext::USER_KEY));
        $this->assertSame('fred', $this->clientContext->userKey('fred')->getAttr(ClientContext::USER_KEY));
        $this->assertSame('fred', $this->clientContext->getDefaultPercentageKey());
    }
}
