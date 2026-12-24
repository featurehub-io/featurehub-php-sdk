<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Store;

/**
 * A complete set of an environment's features, as a store holds them.
 */
final class StoredFeatures
{
    /**
     * @param string $sha identifies this set: it changes whenever any of the features does
     * @param array<mixed> $features the decoded JSON of each feature, as FeatureHub Edge delivers it
     */
    public function __construct(
        public readonly string $sha,
        public readonly array $features,
    ) {
    }
}
