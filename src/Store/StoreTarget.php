<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Store;

/**
 * The environment whose features a store is asked for.
 */
final class StoreTarget
{
    /** what every FeatureHub SDK uses for an API key that names no environment */
    private const UNKNOWN_ENVIRONMENT = '3ea0f571-c153-48bf-9543-df76c6f9ca50';

    public readonly string $environmentId;

    public function __construct(public readonly string $apiKey)
    {
        // "portfolio/environment/key" or "environment/key"
        $parts = explode('/', $apiKey);
        $this->environmentId = match (count($parts)) {
            2 => $parts[0],
            3 => $parts[1],
            default => self::UNKNOWN_ENVIRONMENT,
        };
    }
}
