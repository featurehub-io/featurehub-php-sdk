<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Tests;

use FeatureHub\Sdk\ClientContext;
use FeatureHub\Sdk\Enum\RolloutStrategyAttributeConditional;
use FeatureHub\Sdk\Strategy\ApplyFeature;
use FeatureHub\Sdk\Strategy\MatcherRegistry;
use FeatureHub\Sdk\Strategy\MatcherRepository;
use FeatureHub\Sdk\Strategy\PercentageCalculator;
use FeatureHub\Sdk\Strategy\RolloutStrategy;
use FeatureHub\Sdk\Strategy\RolloutStrategyAttribute;
use FeatureHub\Sdk\Strategy\StrategyMatcher;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\TestCase;

class ApplyFeatureTest extends TestCase
{
    private ApplyFeature $apply;
    private PercentageCalculator|MockInterface $percent;
    private MatcherRepository|MockInterface $matcher;
    private StrategyMatcher|MockInterface $sMatcher;

    protected function setUp(): void
    {
        $this->percent = Mockery::mock(PercentageCalculator::class);
        $this->matcher = Mockery::mock(MatcherRepository::class);
        $this->sMatcher = Mockery::mock(StrategyMatcher::class);

        $this->matcher->shouldReceive('findMatcher')->andReturn($this->sMatcher)->byDefault();
        $this->apply = new ApplyFeature($this->percent, $this->matcher);
    }

    protected function tearDown(): void
    {
        Mockery::close();
    }

    public function testShouldAlwaysReturnFalseWhenUndefinedCtx(): void
    {
        $found = $this->apply->apply([new RolloutStrategy([])], 'key', 'fld', null);
        $this->assertFalse($found->isMatched());
        $this->assertNull($found->getValue());
    }

    public function testFalseWhenRolloutStrategiesAreEmpty(): void
    {
        $ctx = Mockery::mock(ClientContext::class);
        $found = $this->apply->apply([], 'key', 'fid', $ctx);
        $this->assertFalse($found->isMatched());
        $this->assertNull($found->getValue());
    }

    public function testShouldBeFalseWhenStrategiesAreNone(): void
    {
        $ctx = Mockery::mock(ClientContext::class);
        $found = $this->apply->apply(null, 'key', 'fid', $ctx);
        $this->assertFalse($found->isMatched());
        $this->assertNull($found->getValue());
    }

    public function testShouldBeFalseIfNoStrategiesMatchContext(): void
    {
        $ctx = Mockery::mock(ClientContext::class);
        $ctx->shouldReceive('getDefaultPercentageKey')->andReturn('userkey-value');
        $ctx->shouldReceive('getAttr')->andReturn(null);

        $found = $this->apply->apply([new RolloutStrategy([
            'attributes' => [
                [
                    'fieldName' => 'warehouseId',
                    'conditional' => 'INCLUDES',
                    'values' => ['ponsonby'],
                    'type' => 'STRING',
                ],
            ],
        ])], 'FEATURE_NAME', 'fid', $ctx);

        $this->assertFalse($found->isMatched());
        $this->assertNull($found->getValue());
        $ctx->shouldHaveReceived('getAttr')->once();
    }

    public function testShouldNotMatchPercentageAndShouldMatchField(): void
    {
        $ctx = Mockery::mock(ClientContext::class);
        $ctx->shouldReceive('getDefaultPercentageKey')->andReturn('userkey-value');
        $ctx->shouldReceive('getAttr')->andReturn('ponsonby');
        $this->sMatcher->shouldReceive('match')->andReturn(true);

        $found = $this->apply->apply([new RolloutStrategy([
            'value' => 'sausage',
            'attributes' => [
                [
                    'fieldName' => 'warehouseId',
                    'conditional' => 'INCLUDES',
                    'values' => ['ponsonby'],
                    'type' => 'STRING',
                ],
            ],
        ])], 'FEATURE_NAME', 'fid', $ctx);

        $this->assertTrue($found->isMatched());
        $this->assertSame('sausage', $found->getValue());
    }

    public function testShouldNotMatchFieldComparisonIfValueIsDifferent(): void
    {
        $ctx = Mockery::mock(ClientContext::class);
        $ctx->shouldReceive('getDefaultPercentageKey')->andReturn('userkey-value');
        $ctx->shouldReceive('getAttr')->andReturn('ponsonby');
        $this->sMatcher->shouldReceive('match')->andReturn(false);

        $found = $this->apply->apply([new RolloutStrategy([
            'value' => 'sausage',
            'attributes' => [
                [
                    'fieldName' => 'warehouseId',
                    'conditional' => 'INCLUDES',
                    'values' => ['ponsonby'],
                    'type' => 'STRING',
                ],
            ],
        ])], 'FEATURE_NAME', 'fid', $ctx);

        $this->assertFalse($found->isMatched());
        $this->assertNull($found->getValue());
    }

    public function testShouldExtractValuesOutOfContextWhenPercentage(): void
    {
        $repo = Mockery::mock(\FeatureHub\Sdk\InternalFeatureRepository::class);
        // Create a concrete context by using an anonymous class extending ClientContext
        $ctx = new class($repo) extends ClientContext {
            public function build(): static { return $this; }
        };
        $ctx->userKey('user@email');
        $ctx->attributeValues('a', ['one-thing']);
        $ctx->attributeValues('b', ['two-thing']);

        $rs = Mockery::mock(RolloutStrategy::class);
        $rs->shouldReceive('hasPercentageAttributes')->andReturn(false);
        $this->assertSame('user@email', ApplyFeature::determinePercentageKey($ctx, $rs));

        $rs2 = Mockery::mock(RolloutStrategy::class);
        $rs2->shouldReceive('hasPercentageAttributes')->andReturn(true);
        $rs2->shouldReceive('getPercentageAttributes')->andReturn(['a', 'b']);
        $this->assertSame('one-thing$two-thing', ApplyFeature::determinePercentageKey($ctx, $rs2));
    }

    public function testShouldProcessBasicPercentagesProperty(): void
    {
        $ctx = Mockery::mock(ClientContext::class);
        $ctx->shouldReceive('getDefaultPercentageKey')->andReturn('userkey');

        $this->percent->shouldReceive('determineClientPercentage')
            ->with('userkey', 'fid')
            ->andReturn(15.0);

        $apply = new ApplyFeature($this->percent, new MatcherRegistry());

        $found = $apply->apply([new RolloutStrategy([
            'value' => 'sausage',
            'percentage' => 20,
        ])], 'FEATURE_NAME', 'fid', $ctx);

        $this->assertTrue($found->isMatched());
        $this->assertSame('sausage', $found->getValue());
        $this->percent->shouldHaveReceived('determineClientPercentage')->with('userkey', 'fid');
    }

    public function testShouldBounceBadPercentages(): void
    {
        $ctx = Mockery::mock(ClientContext::class);
        $ctx->shouldReceive('getDefaultPercentageKey')->andReturn('userkey');

        $this->percent->shouldReceive('determineClientPercentage')
            ->with('userkey', 'fid')
            ->andReturn(21.0);

        $apply = new ApplyFeature($this->percent, new MatcherRegistry());

        $found = $apply->apply([new RolloutStrategy([
            'value' => 'sausage',
            'percentage' => 20,
        ])], 'FEATURE_NAME', 'fid', $ctx);

        $this->assertFalse($found->isMatched());
        $this->percent->shouldHaveReceived('determineClientPercentage')->with('userkey', 'fid');
    }

    public function testShouldProcessPatternMatchPercentages(): void
    {
        $ctx = Mockery::mock(ClientContext::class);
        $ctx->shouldReceive('getDefaultPercentageKey')->andReturn('userkey');
        $ctx->shouldReceive('getAttr')
            ->andReturnUsing(fn(string $key, ?string $default = null) =>
                $key === 'warehouseId' ? 'ponsonby' : $default
            );

        $this->percent->shouldReceive('determineClientPercentage')
            ->with('userkey', 'fid')
            ->andReturn(15.0);

        $apply = new ApplyFeature($this->percent, new MatcherRegistry());

        $found = $apply->apply([new RolloutStrategy([
            'value' => 'sausage',
            'percentage' => 20,
            'attributes' => [
                [
                    'fieldName' => 'warehouseId',
                    'conditional' => 'INCLUDES',
                    'values' => ['ponsonby'],
                    'type' => 'STRING',
                ],
            ],
        ])], 'FEATURE_NAME', 'fid', $ctx);

        $this->assertTrue($found->isMatched());
        $this->assertSame('sausage', $found->getValue());
        $this->percent->shouldHaveReceived('determineClientPercentage')->with('userkey', 'fid');
        $ctx->shouldHaveReceived('getAttr')->with('warehouseId');
    }

    public function testShouldFailPatternPercentages(): void
    {
        $ctx = Mockery::mock(ClientContext::class);
        $ctx->shouldReceive('getDefaultPercentageKey')->andReturn('userkey');
        $ctx->shouldReceive('getAttr')->andReturn(null);

        $this->percent->shouldReceive('determineClientPercentage')
            ->with('userkey', 'fid')
            ->andReturn(15.0);

        $apply = new ApplyFeature($this->percent, new MatcherRegistry());

        $found = $apply->apply([new RolloutStrategy([
            'value' => 'sausage',
            'percentage' => 20,
            'attributes' => [
                [
                    'fieldName' => 'warehouseId',
                    'conditional' => 'INCLUDES',
                    'values' => ['ponsonby'],
                    'type' => 'STRING',
                ],
            ],
        ])], 'FEATURE_NAME', 'fid', $ctx);

        $this->assertFalse($found->isMatched());
        $this->percent->shouldHaveReceived('determineClientPercentage')->with('userkey', 'fid');
        $ctx->shouldHaveReceived('getAttr')->with('warehouseId');
    }

    public function testShouldReturnFalseIfSuppliedNil(): void
    {
        $attr = Mockery::mock(RolloutStrategyAttribute::class);
        $attr->shouldReceive('getFieldName')->andReturn('userkey');
        $attr->shouldReceive('getValues')->andReturn(['fred']);
        $rs = Mockery::mock(RolloutStrategy::class);
        $rs->shouldReceive('getAttributes')->andReturn([$attr]);
        $ctx = Mockery::mock(ClientContext::class);
        $ctx->shouldReceive('getAttr')->andReturn(null);

        $val = $this->apply->matchAttribute($ctx, $rs);
        $this->assertFalse($val);
        $ctx->shouldHaveReceived('getAttr')->with('userkey');
    }

    public function testBothNoneShouldReturnTrue(): void
    {
        $attr = Mockery::mock(RolloutStrategyAttribute::class);
        $attr->shouldReceive('getFieldName')->andReturn('userkey');
        $attr->shouldReceive('getValues')->andReturn(null);
        $attr->shouldReceive('getConditional')->andReturn(RolloutStrategyAttributeConditional::Equals);
        $rs = Mockery::mock(RolloutStrategy::class);
        $rs->shouldReceive('getAttributes')->andReturn([$attr]);
        $ctx = Mockery::mock(ClientContext::class);
        $ctx->shouldReceive('getAttr')->andReturn(null);

        $val = $this->apply->matchAttribute($ctx, $rs);
        $this->assertTrue($val);
        $ctx->shouldHaveReceived('getAttr')->with('userkey');
    }
}
