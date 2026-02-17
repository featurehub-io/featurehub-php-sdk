<?php

declare(strict_types=1);

namespace FeatureHub\Sdk;

use FeatureHub\Sdk\Interceptors\InterceptorValue;
use FeatureHub\Sdk\Interceptors\ValueInterceptor;
use FeatureHub\Sdk\Strategy\Applied;
use FeatureHub\Sdk\Strategy\ApplyFeature;
use FeatureHub\Sdk\Strategy\RolloutStrategy;

class FeatureHubRepository implements InternalFeatureRepository
{
    /** @var array<string, FeatureStateHolder> */
    public array $features = [];
    private bool $ready = false;
    /** @var ValueInterceptor[] */
    private array $interceptors = [];
    private ApplyFeature $strategyMatcher;

    public function __construct(?ApplyFeature $applyFeatures = null)
    {
        $this->strategyMatcher = $applyFeatures ?? new ApplyFeature();
    }

    /** @param RolloutStrategy[] $strategies */
    public function apply(array $strategies, string $key, string $featureId, ClientContext $context): Applied
    {
        return $this->strategyMatcher->apply($strategies, $key, $featureId, $context);
    }

    public function notify(string $cmd, mixed $data): void
    {
        if ($cmd === 'failed') {
            $this->ready = false;
            return;
        }

        if ($data === null) {
            return;
        }

        if ($cmd === 'features') {
            $this->updateFeatures($data);
            $this->ready = true;
        } elseif ($cmd === 'feature') {
            $this->updateFeatureState($data);
            $this->ready = true;
        } elseif ($cmd === 'delete_feature') {
            $this->deleteFeature($data);
        }
    }

    private function deleteFeature(array $data): void
    {
        $feat = $this->features[$data['key']] ?? null;
        if ($feat !== null) {
            $feat->setFeatureState(null);
        }
    }

    private function updateFeatures(array $data): void
    {
        foreach ($data as $featureState) {
            $this->updateFeatureState($featureState);
        }
    }

    private function updateFeatureState(mixed $featureState): void
    {
        if (!$featureState || !isset($featureState['key'])) {
            return;
        }

        $holder = $this->features[$featureState['key']] ?? null;
        if ($holder === null) {
            $newFeature = new FeatureStateHolder($featureState['key'], $this, $featureState);
            $this->features[$featureState['key']] = $newFeature;
            return;
        }

        if (($featureState['version'] ?? 0) < $holder->getVersion()) {
            return;
        }

        if (($featureState['version'] ?? 0) === $holder->getVersion() && ($featureState['value'] ?? null) === $holder->getValue()) {
            return;
        }

        $holder->setFeatureState($featureState);
    }

    public function isReady(): bool
    {
        return $this->ready;
    }

    public function feature(string $key): FeatureStateHolder
    {
        if (!isset($this->features[$key])) {
            $this->features[$key] = new FeatureStateHolder($key, $this);
        }
        return $this->features[$key];
    }

    public function notReady(): void
    {
        $this->ready = false;
    }

    public function registerInterceptor(ValueInterceptor $interceptor): void
    {
        $this->interceptors[] = $interceptor;
    }

    public function findInterceptor(string $featureValue): ?InterceptorValue
    {
        foreach ($this->interceptors as $interceptor) {
            $found = $interceptor->interceptedValue($featureValue);
            if ($found !== null) {
                return $found;
            }
        }
        return null;
    }

    public function extractFeatureState(): array
    {
        $feats = [];
        foreach ($this->features as $v) {
            $data = $v->getInternalFeatureState();
            if ($data !== null) {
                $feats[] = $data;
            }
        }
        return $feats;
    }
}
