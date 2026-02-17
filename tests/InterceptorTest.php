<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Tests;

use FeatureHub\Sdk\Interceptors\EnvironmentInterceptor;
use PHPUnit\Framework\TestCase;

class InterceptorTest extends TestCase
{
    public function testEnvironment(): void
    {
        putenv('FEATUREHUB_OVERRIDE_FEATURES=true');
        putenv('FEATUREHUB_FAFF=true');

        try {
            $interceptor = new EnvironmentInterceptor();
            $result = $interceptor->interceptedValue('FAFF');
            $this->assertNotNull($result);
            $this->assertTrue($result->cast('BOOLEAN'));
        } finally {
            putenv('FEATUREHUB_OVERRIDE_FEATURES');
            putenv('FEATUREHUB_FAFF');
        }
    }
}
