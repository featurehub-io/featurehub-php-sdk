<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Store;

use InvalidArgumentException;
use SensitiveParameter;

/**
 * The environment whose features a store is asked for.
 */
final class StoreTarget
{
    public readonly string $environmentId;

    /**
     * @throws InvalidArgumentException if it is several API keys, or names no environment
     */
    public function __construct(#[SensitiveParameter] string $apiKey)
    {
        if (preg_match('/[\s,]/', $apiKey) === 1) {
            throw new InvalidArgumentException('FeatureHub needs a single API key, for one environment');
        }
        // "portfolio/environment/key" or "environment/key"
        $parts = explode('/', $apiKey);
        $this->environmentId = match (count($parts)) {
            2 => $parts[0],
            3 => $parts[1],
            default => '',
        };
        if ($this->environmentId === '') {
            throw new InvalidArgumentException(
                'the FeatureHub API key names no environment, so there are no features stored for it',
            );
        }
    }
}
