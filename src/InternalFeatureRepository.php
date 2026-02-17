<?php

declare(strict_types=1);

namespace FeatureHub\Sdk;

use FeatureHub\Sdk\Interceptors\InterceptorValue;
use FeatureHub\Sdk\Strategy\Applied;
use FeatureHub\Sdk\Strategy\RolloutStrategy;

interface InternalFeatureRepository
{
    public function feature(string $key): FeatureState;

    public function findInterceptor(string $featureValue): ?InterceptorValue;

    public function isReady(): bool;

    public function notReady(): void;

    /** @param RolloutStrategy[] $strategies */
    public function apply(array $strategies, string $key, string $featureId, ClientContext $context): Applied;

    public function notify(string $cmd, mixed $data): void;
}
