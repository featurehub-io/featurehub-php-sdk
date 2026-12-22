<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Interceptor;

use FeatureHub\Sdk\FeatureState;

/**
 * Overrides the value of features, for example while developing. It is only asked about features that exist: an
 * interceptor never creates one.
 */
interface ValueInterceptor
{
    /**
     * The value to use instead of the feature's own, or null to leave it alone. A string is converted to the
     * feature's type.
     */
    public function intercept(FeatureState $feature): ?InterceptedValue;
}
