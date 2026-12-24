<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Tests;

use FeatureHub\Sdk\FeatureState;
use FeatureHub\Sdk\Interceptor\EnvironmentInterceptor;
use PHPUnit\Framework\TestCase;

final class EnvironmentInterceptorTest extends TestCase
{
    protected function tearDown(): void
    {
        foreach (['OVERRIDE_FEATURES', 'kwong_pastry', 'orm'] as $name) {
            putenv("FEATUREHUB_$name");
        }
    }

    private static function feature(string $key, string $type): FeatureState
    {
        $feature = FeatureState::fromJson(['id' => '1', 'key' => $key, 'version' => 1, 'type' => $type]);
        self::assertNotNull($feature);

        return $feature;
    }

    public function testOverridesWhenEnabled(): void
    {
        putenv('FEATUREHUB_OVERRIDE_FEATURES=true');
        putenv('FEATUREHUB_kwong_pastry=0');
        putenv('FEATUREHUB_orm=TRUE');
        $interceptor = new EnvironmentInterceptor();

        $this->assertSame('0', $interceptor->intercept(self::feature('kwong pastry', 'NUMBER'))?->value);
        $this->assertSame('true', $interceptor->intercept(self::feature('orm', 'BOOLEAN'))?->value);
        $this->assertSame('TRUE', $interceptor->intercept(self::feature('orm', 'STRING'))?->value);
        $this->assertNull($interceptor->intercept(self::feature('ling', 'STRING')));
    }

    public function testABlankVariableOnlyOverridesAString(): void
    {
        putenv('FEATUREHUB_OVERRIDE_FEATURES=true');
        $interceptor = new EnvironmentInterceptor();
        foreach (['', ' '] as $blank) {
            putenv("FEATUREHUB_orm=$blank");
            foreach (['BOOLEAN', 'NUMBER', 'JSON'] as $type) {
                $this->assertNull($interceptor->intercept(self::feature('orm', $type)));
            }
            $this->assertSame($blank, $interceptor->intercept(self::feature('orm', 'STRING'))?->value);
        }
    }

    public function testDoesNothingOtherwise(): void
    {
        putenv('FEATUREHUB_orm=true');
        $this->assertNull((new EnvironmentInterceptor())->intercept(self::feature('orm', 'BOOLEAN')));
    }
}
