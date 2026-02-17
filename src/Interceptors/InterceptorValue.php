<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Interceptors;

class InterceptorValue
{
    public function __construct(
        private readonly mixed $val
    ) {
    }

    public function cast(?string $expectedType): mixed
    {
        if ($expectedType === null || $this->val === null) {
            return $this->val;
        }

        if ($expectedType === 'BOOLEAN') {
            return strtolower(trim((string) $this->val)) === 'true';
        }

        if ($expectedType === 'NUMBER') {
            return (float) ((string) $this->val);
        }

        return (string) $this->val;
    }
}
