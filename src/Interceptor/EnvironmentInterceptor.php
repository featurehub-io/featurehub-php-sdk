<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Interceptor;

use FeatureHub\Sdk\FeatureState;

/**
 * Takes the value of a feature from the environment variable FEATUREHUB_<feature key>, with any spaces in the key
 * replaced by underscores, when FEATUREHUB_OVERRIDE_FEATURES is "true". One that is blank only overrides a string: it
 * is not a value of any other type.
 */
final class EnvironmentInterceptor implements ValueInterceptor
{
    private readonly bool $enabled;

    public function __construct()
    {
        $this->enabled = self::env('FEATUREHUB_OVERRIDE_FEATURES') === 'true';
    }

    public function intercept(FeatureState $feature): ?InterceptedValue
    {
        if (!$this->enabled) {
            return null;
        }
        $value = self::env('FEATUREHUB_' . str_replace(' ', '_', $feature->key));
        if ($value === null || ($feature->type !== FeatureState::STRING && trim($value) === '')) {
            return null;
        }

        return new InterceptedValue($feature->type === FeatureState::BOOLEAN ? strtolower(trim($value)) : $value);
    }

    private static function env(string $name): ?string
    {
        $value = $_ENV[$name] ?? getenv($name);

        return is_string($value) ? $value : null;
    }
}
