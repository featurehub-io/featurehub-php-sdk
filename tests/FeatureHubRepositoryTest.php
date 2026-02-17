<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Tests;

use FeatureHub\Sdk\FeatureHubRepository;
use FeatureHub\Sdk\Interceptors\InterceptorValue;
use Mockery;
use PHPUnit\Framework\TestCase;

class FeatureHubRepositoryTest extends TestCase
{
    private FeatureHubRepository $repo;

    protected function setUp(): void
    {
        $this->repo = new FeatureHubRepository();
    }

    protected function tearDown(): void
    {
        $this->repo->features = [];
        Mockery::close();
    }

    public function testNotifyFunc(): void
    {
        $features = [['id' => '123', 'key' => 'FEATURE_TITLE_TO_UPPERCASE',
            'l' => true, 'version' => 1, 'type' => 'BOOLEAN', 'value' => false, 'strategies' => []]];

        $this->repo->notify('features', $features);

        $this->assertTrue($this->repo->isReady());
        $this->assertEquals($features, $this->repo->extractFeatureState());
    }

    public function testNotifyFuncUpdateVersion(): void
    {
        $key = 'FEATURE_TITLE_TO_UPPERCASE';
        $features = [['id' => '123', 'key' => $key,
            'l' => true, 'version' => 1, 'type' => 'BOOLEAN', 'value' => false, 'strategies' => []]];

        $this->repo->notify('features', $features);
        $this->assertSame(1, $this->repo->feature($key)->getVersion());
        $this->assertFalse($this->repo->feature($key)->getBoolean());
        $this->assertNull($this->repo->feature($key)->getNumber());

        $features = [['id' => '123', 'key' => $key,
            'l' => true, 'version' => 2, 'type' => 'BOOLEAN', 'value' => true, 'strategies' => []]];

        $this->repo->notify('features', $features);
        $this->assertSame(2, $this->repo->feature($key)->getVersion());
        $this->assertTrue($this->repo->feature($key)->getBoolean());
        $this->assertNull($this->repo->feature($key)->getNumber());

        $this->repo->notify('features', $features);
        $this->assertSame(2, $this->repo->feature($key)->getVersion());

        $this->assertEquals($features, $this->repo->extractFeatureState());
    }

    public function testNotifyFuncAddNewFeature(): void
    {
        $key = 'FEATURE_TITLE_TO_UPPERCASE';
        $features = [['id' => '123', 'key' => $key,
            'l' => true, 'version' => 1, 'type' => 'BOOLEAN', 'value' => false, 'strategies' => []]];

        $this->repo->notify('features', $features);
        $this->assertTrue($this->repo->isReady());
        $this->assertSame(1, $this->repo->feature($key)->getVersion());

        $newKey = 'FEATURE_STAFF_PHOTOS';
        $feature = $this->repo->feature($newKey);
        $this->assertSame(-1, $feature->getVersion());

        $newFeatures = [['id' => '1234', 'key' => $newKey,
            'l' => false, 'version' => 2, 'type' => 'NUMBER', 'value' => 123.78, 'strategies' => []]];
        $this->repo->notify('features', $newFeatures);
        $this->assertSame(2, $feature->getVersion());
        $this->assertSame(123.78, $feature->getNumber());

        $singleFeature = ['id' => '1234', 'key' => $newKey,
            'l' => false, 'version' => 3, 'type' => 'NUMBER', 'value' => 128, 'strategies' => []];
        $this->repo->notify('feature', $singleFeature);
        $this->assertSame(3, $feature->getVersion());
        $this->assertEquals(128, $feature->getNumber());

        $deleteFeature = ['id' => '123', 'key' => $newKey];
        $this->repo->notify('delete_feature', $deleteFeature);
        $this->assertSame(-1, $feature->getVersion());
    }

    public function testUpdateHolderFeature(): void
    {
        $key = 'FEATURE_TITLE_TO_UPPERCASE';
        $feat = $this->repo->feature($key);
        $this->assertFalse($feat->exists());
        $feature = ['id' => '123', 'key' => $key,
            'l' => true, 'version' => 1, 'type' => 'BOOLEAN', 'value' => false, 'strategies' => []];
        $this->repo->notify('feature', $feature);
        $this->assertTrue($feat->exists());
    }

    public function testNonInvalidFeatureStatesIgnored(): void
    {
        $features = [null, ['fred']];
        $this->repo->notify('features', $features);
        $this->assertCount(0, $this->repo->extractFeatureState());
    }

    public function testUpdateFeatureOlderVersion(): void
    {
        $newKey = 'FEATURE_STAFF_PHOTOS';
        $repoFeature = $this->repo->feature($newKey);
        $newFeatures = [['id' => '1234', 'key' => $newKey,
            'l' => false, 'version' => 2, 'type' => 'NUMBER', 'value' => 123.78, 'strategies' => []]];
        $this->repo->notify('features', $newFeatures);
        $this->assertSame(2, $repoFeature->getVersion());

        $this->repo->notReady();
        $this->assertFalse($this->repo->isReady());

        $lesserFeatures = [['id' => '1234', 'key' => $newKey,
            'l' => false, 'version' => 1, 'type' => 'NUMBER', 'value' => 123.78, 'strategies' => []]];
        $this->repo->notify('features', $lesserFeatures);
        $this->assertTrue($this->repo->isReady());

        $this->assertSame(2, $repoFeature->getVersion());
    }

    public function testNotifyFuncNoFeatures(): void
    {
        $this->repo->notify('failed', null);
        $this->assertFalse($this->repo->isReady());
        $this->assertCount(0, $this->repo->extractFeatureState());
    }

    public function testAddInterceptor(): void
    {
        $mockInterceptor = Mockery::mock(\FeatureHub\Sdk\Interceptors\ValueInterceptor::class);
        $mockInterceptor->shouldReceive('interceptedValue')
            ->andReturnUsing(fn(string $key) => new InterceptorValue(345));
        $this->repo->registerInterceptor($mockInterceptor);
        $found = $this->repo->findInterceptor('key');
        $this->assertNotNull($found);
        $this->assertEquals(345.0, $found->cast('NUMBER'));
        $this->assertSame('345', $found->cast('STRING'));
    }
}
