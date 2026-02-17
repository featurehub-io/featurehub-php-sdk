<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy;

class RolloutStrategy
{
    /** @var RolloutStrategyAttribute[] */
    private readonly array $attributes;
    private readonly bool $hasAttributes;

    public function __construct(
        private readonly array $attr
    ) {
        $rsa = $this->attr['attributes'] ?? null;
        $this->attributes = $rsa
            ? array_map(fn(array $a) => new RolloutStrategyAttribute($a), $rsa)
            : [];
        $this->hasAttributes = count($this->attributes) > 0;
    }

    public function getId(): ?string
    {
        return $this->attr['id'] ?? null;
    }

    public function getName(): ?string
    {
        return $this->attr['name'] ?? null;
    }

    public function getPercentage(): int
    {
        $p = $this->attr['percentage'] ?? null;
        return $p !== null ? (int) $p : 0;
    }

    /** @return string[] */
    public function getPercentageAttributes(): array
    {
        $pa = $this->attr['percentageAttributes'] ?? null;
        return $pa !== null ? array_values($pa) : [];
    }

    public function hasPercentageAttributes(): bool
    {
        $pa = $this->attr['percentageAttributes'] ?? null;
        return $pa !== null && count($pa) > 0;
    }

    public function getValue(): mixed
    {
        return $this->attr['value'] ?? null;
    }

    /** @return RolloutStrategyAttribute[] */
    public function getAttributes(): array
    {
        return $this->attributes;
    }

    public function hasAttributes(): bool
    {
        return $this->hasAttributes;
    }
}
