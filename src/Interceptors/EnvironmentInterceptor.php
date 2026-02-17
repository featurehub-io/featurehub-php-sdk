<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Interceptors;

class EnvironmentInterceptor implements ValueInterceptor
{
    private bool $enabled;

    public function __construct()
    {
        $this->enabled = ($_ENV['FEATUREHUB_OVERRIDE_FEATURES'] ?? getenv('FEATUREHUB_OVERRIDE_FEATURES') ?: 'false') === 'true';
    }

    public function sanitizeFeatureName(string $featureKey): string
    {
        return str_replace(' ', '_', $featureKey);
    }

    public function interceptedValue(string $featureKey): ?InterceptorValue
    {
        if ($this->enabled) {
            $envKey = 'FEATUREHUB_' . $this->sanitizeFeatureName($featureKey);
            $found = $_ENV[$envKey] ?? getenv($envKey) ?: null;
            if ($found !== null) {
                return new InterceptorValue($found);
            }
        }

        return null;
    }
}
