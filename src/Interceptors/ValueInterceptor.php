<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Interceptors;

interface ValueInterceptor
{
    public function interceptedValue(string $featureKey): ?InterceptorValue;
}
