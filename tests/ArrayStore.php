<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Tests;

use FeatureHub\Sdk\Store\FeatureStore;
use FeatureHub\Sdk\Store\StoredFeatures;
use FeatureHub\Sdk\Store\StoreTarget;
use Fiber;
use RuntimeException;

/** a store whose features, and failures, a test controls */
final class ArrayStore implements FeatureStore
{
    /** @var list<string> the methods called */
    public array $calls = [];
    public bool $failing = false;
    /** whether each read lets other fibers run before it is done */
    public bool $suspending = false;

    /** @param array<mixed>|null $features */
    public function __construct(public ?array $features = null, public string $sha = 'sha-1')
    {
    }

    /** @param array<mixed>|null $features */
    public function write(?array $features, string $sha): void
    {
        $this->features = $features;
        $this->sha = $sha;
    }

    public function sha(StoreTarget $target): ?string
    {
        $this->called('sha');

        return $this->features === null ? null : $this->sha;
    }

    public function load(StoreTarget $target): ?StoredFeatures
    {
        $this->called('load');

        return $this->features === null ? null : new StoredFeatures($this->sha, $this->features);
    }

    private function called(string $method): void
    {
        $this->calls[] = $method;
        if ($this->suspending) {
            Fiber::suspend();
        }
        if ($this->failing) {
            throw new RuntimeException('keep silent');
        }
    }
}
