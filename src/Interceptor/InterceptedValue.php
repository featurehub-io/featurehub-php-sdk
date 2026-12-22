<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Interceptor;

final class InterceptedValue
{
    /**
     * @param mixed $value null means the feature has no value, so the caller's default is used
     */
    public function __construct(public readonly mixed $value)
    {
    }
}
