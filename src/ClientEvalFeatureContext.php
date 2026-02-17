<?php

declare(strict_types=1);

namespace FeatureHub\Sdk;

class ClientEvalFeatureContext extends ClientContext
{
    private EdgeService $edge;

    public function __construct(InternalFeatureRepository $repo, EdgeService $edge)
    {
        parent::__construct($repo);
        $this->edge = $edge;
    }

    public function build(): static
    {
        $this->edge->poll();
        return $this;
    }

    public function buildSync(): static
    {
        return $this;
    }

    public function feature(string $name): FeatureState
    {
        return $this->repository->feature($name)->withContext($this);
    }
}
