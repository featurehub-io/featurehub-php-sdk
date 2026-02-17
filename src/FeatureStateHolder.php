<?php

declare(strict_types=1);

namespace FeatureHub\Sdk;

use FeatureHub\Sdk\Interceptors\InterceptorValue;
use FeatureHub\Sdk\Strategy\RolloutStrategy;

class FeatureStateHolder implements FeatureState
{
    private ?string $key;
    private ?array $internalFeatureState = null;
    private ?self $parentState;
    private ?ClientContext $ctx;
    private InternalFeatureRepository $repo;
    /** @var RolloutStrategy[] */
    private array $encodedStrategies = [];

    public function __construct(
        string $key,
        InternalFeatureRepository $repo,
        ?array $featureState = null,
        ?self $parentState = null,
        ?ClientContext $ctx = null
    ) {
        $this->key = $key;
        $this->parentState = $parentState;
        $this->ctx = $ctx;
        $this->repo = $repo;

        if ($featureState !== null) {
            $this->doSetFeatureState($featureState);
        }
    }

    private function doSetFeatureState(?array $featureState): void
    {
        $this->internalFeatureState = $featureState ?? [];
        $foundStrategies = ($featureState && isset($featureState['strategies'])) ? $featureState['strategies'] : [];
        $this->encodedStrategies = array_map(fn(array $rs) => new RolloutStrategy($rs), $foundStrategies);
    }

    private function doGetValue(?string $featureType): mixed
    {
        if (!$this->isLocked()) {
            $intercept = $this->repo->findInterceptor($this->key);
            if ($intercept !== null) {
                return $intercept->cast($featureType ?? 'STRING');
            }
        }

        $fs = $this->topFeatureStateHolder();
        $state = $fs->getFeatureState();

        if ($state === null) {
            return null;
        }

        if ($featureType !== null && $fs->getFeatureType() !== $featureType) {
            return null;
        }

        if ($this->ctx !== null) {
            $matched = $this->repo->apply($fs->encodedStrategies, $this->key, $fs->getId() ?? '', $this->ctx);
            if ($matched->isMatched()) {
                return (new InterceptorValue($matched->getValue()))->cast($featureType);
            }
        }

        return $state['value'] ?? null;
    }

    public function withContext(ClientContext $ctx): FeatureState
    {
        return new self($this->key, $this->repo, null, $this, $ctx);
    }

    private function topFeatureStateHolder(): self
    {
        if ($this->parentState !== null) {
            return $this->parentState->topFeatureStateHolder();
        }
        return $this;
    }

    private function getFeatureState(): ?array
    {
        return $this->topFeatureStateHolder()->internalFeatureState;
    }

    public function getId(): ?string
    {
        return $this->exists() ? ($this->getFeatureState()['id'] ?? null) : null;
    }

    public function getFeatureType(): ?string
    {
        return $this->exists() ? ($this->getFeatureState()['type'] ?? null) : null;
    }

    public function isLocked(): bool
    {
        $fs = $this->getFeatureState();
        return $fs ? ($fs['l'] ?? false) : false;
    }

    public function setFeatureState(?array $featureState): void
    {
        $this->doSetFeatureState($featureState);
    }

    public function getValue(): mixed
    {
        return $this->doGetValue($this->exists() ? $this->getFeatureType() : null);
    }

    public function getVersion(): int
    {
        $fs = $this->getFeatureState();
        return $fs ? ($fs['version'] ?? -1) : -1;
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function getString(): ?string
    {
        return $this->doGetValue('STRING');
    }

    public function getNumber(): int|float|null
    {
        return $this->doGetValue('NUMBER');
    }

    public function getRawJson(): ?string
    {
        return $this->doGetValue('JSON');
    }

    public function getBoolean(): ?bool
    {
        return $this->doGetValue('BOOLEAN');
    }

    public function exists(): bool
    {
        $f = $this->getFeatureState();
        return $f ? isset($f['l']) : false;
    }

    public function getFlag(): ?bool
    {
        return $this->getBoolean();
    }

    public function isEnabled(): bool
    {
        return $this->getBoolean() === true;
    }

    public function isValueSet(): bool
    {
        return $this->doGetValue($this->getFeatureType()) !== null;
    }

    public function getInternalFeatureState(): ?array
    {
        return $this->exists() ? $this->internalFeatureState : null;
    }
}
