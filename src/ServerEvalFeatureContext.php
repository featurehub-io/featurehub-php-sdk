<?php

declare(strict_types=1);

namespace FeatureHub\Sdk;

class ServerEvalFeatureContext extends ClientContext
{
    private ?string $oldHeader = null;
    private EdgeService $currentEdge;

    public function __construct(InternalFeatureRepository $repo, EdgeService $edge)
    {
        parent::__construct($repo);
        $this->currentEdge = $edge;
    }

    private function pickFirst(mixed $v): mixed
    {
        return is_array($v) ? $v[0] : $v;
    }

    public function build(): static
    {
        $parts = [];
        foreach ($this->attributes as $k => $v) {
            $parts[] = $k . '=' . rawurlencode((string) $this->pickFirst($v));
        }
        $newHeader = implode('&', $parts);

        if ($this->oldHeader === null && strlen($newHeader) === 0) {
            $this->currentEdge->poll();
        } elseif ($newHeader !== $this->oldHeader) {
            $this->oldHeader = $newHeader;
            $this->repository->notReady();
            $this->currentEdge->contextChange($newHeader);
        }

        return $this;
    }

    public function feature(string $name): FeatureState
    {
        return $this->repository->feature($name);
    }
}
