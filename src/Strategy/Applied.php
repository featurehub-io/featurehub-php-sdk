<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy;

class Applied
{
    public function __construct(
        private readonly bool $matched,
        private readonly mixed $value
    ) {
    }

    public function isMatched(): bool
    {
        return $this->matched;
    }

    public function getValue(): mixed
    {
        return $this->value;
    }
}
