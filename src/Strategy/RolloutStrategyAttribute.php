<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy;

use FeatureHub\Sdk\Enum\RolloutStrategyAttributeConditional;
use FeatureHub\Sdk\Enum\RolloutStrategyFieldType;

class RolloutStrategyAttribute
{
    public function __construct(
        private readonly array $attr
    ) {
    }

    public function getId(): ?string
    {
        return $this->attr['id'] ?? null;
    }

    public function getConditional(): RolloutStrategyAttributeConditional
    {
        return RolloutStrategyAttributeConditional::from($this->attr['conditional']);
    }

    public function getFieldName(): string
    {
        return $this->attr['fieldName'];
    }

    public function getValues(): ?array
    {
        return $this->attr['values'] ?? null;
    }

    /** @return float[] */
    public function getFloatValues(): array
    {
        $values = $this->getValues() ?? [];
        return array_map(
            fn($x) => (float) $x,
            array_filter($values, fn($x) => $x !== null)
        );
    }

    /** @return string[] */
    public function getStrValues(): array
    {
        $values = $this->getValues() ?? [];
        return array_map(
            fn($x) => (string) $x,
            array_filter($values, fn($x) => $x !== null)
        );
    }

    public function getFieldType(): RolloutStrategyFieldType
    {
        return RolloutStrategyFieldType::from($this->attr['type']);
    }
}
