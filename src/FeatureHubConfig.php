<?php

declare(strict_types=1);

namespace FeatureHub\Sdk;

class FeatureHubConfig
{
    /** @var string[] */
    private array $apiKeys;
    private string $edgeUrl;
    private bool $clientEval;
    private InternalFeatureRepository $repository;
    private ?EdgeService $edgeService = null;
    /** @var callable(InternalFeatureRepository, string[], string): EdgeService */
    private $edgeServiceProvider;

    /**
     * @param string[] $apiKeys
     * @param callable|null $edgeProvider fn(InternalFeatureRepository, string[], string): EdgeService
     */
    public function __construct(
        ?string $edgeUrl,
        array $apiKeys,
        ?InternalFeatureRepository $repository = null,
        ?callable $edgeProvider = null
    ) {
        if (!$edgeUrl || empty($apiKeys)) {
            throw new \TypeError('api_key and edge_url must not be null');
        }

        $hasClientKeys = array_filter($apiKeys, fn(string $k) => str_contains($k, '*'));
        if (count($hasClientKeys) > 0 && count($hasClientKeys) !== count($apiKeys)) {
            throw new \TypeError('all api keys provided must be of the same type - all keys client or all keys eval');
        }

        $this->apiKeys = $apiKeys;
        $this->edgeUrl = $edgeUrl;
        $this->clientEval = str_contains($this->apiKeys[0], '*');
        $this->repository = $repository ?? new FeatureHubRepository();

        if (!str_ends_with($this->edgeUrl, '/')) {
            $this->edgeUrl .= '/';
        }

        $this->edgeServiceProvider = $edgeProvider ?? $this->createDefaultProvider(...);
    }

    public function clientEvaluated(): bool
    {
        return $this->clientEval;
    }

    /** @return string[] */
    public function getApiKeys(): array
    {
        return array_values($this->apiKeys);
    }

    public function getHost(): string
    {
        return $this->edgeUrl;
    }

    public function repository(?InternalFeatureRepository $repository = null): InternalFeatureRepository
    {
        if ($repository !== null) {
            $this->repository = $repository;
        }
        return $this->repository;
    }

    public function init(): static
    {
        $this->repository();
        $this->getOrCreateEdgeService()->poll();
        return $this;
    }

    private function createEdgeService(): EdgeService
    {
        return ($this->edgeServiceProvider)($this->repository, $this->apiKeys, $this->edgeUrl);
    }

    public function getOrCreateEdgeService(): EdgeService
    {
        if ($this->edgeService === null) {
            $this->edgeService = $this->createEdgeService();
        }
        return $this->edgeService;
    }

    /**
     * @param callable|null $edgeProvider fn(InternalFeatureRepository, string[], string): EdgeService
     * @return callable
     */
    public function edgeServiceProvider(?callable $edgeProvider = null): callable
    {
        if ($edgeProvider === null) {
            return $this->edgeServiceProvider;
        }

        $this->edgeServiceProvider = $edgeProvider;

        if ($this->edgeService !== null) {
            $this->edgeService->close();
            $this->edgeService = null;
        }

        return $this->edgeServiceProvider;
    }

    private function createDefaultProvider(InternalFeatureRepository $repository, array $apiKeys, string $edgeUrl): EdgeService
    {
        return new StreamingEdgeService($edgeUrl, $apiKeys, $repository);
    }

    public function usePollingEdgeService(?int $interval = null): void
    {
        $interval ??= (int) (getenv('FEATUREHUB_POLL_INTERVAL') ?: '30');
        $this->edgeServiceProvider(
            fn(InternalFeatureRepository $repository, array $apiKeys, string $edgeUrl) =>
                new PollingEdgeService($edgeUrl, $apiKeys, $repository, $interval)
        );
    }

    public function newContext(): ClientContext
    {
        $repository = $this->repository();
        $edgeService = $this->getOrCreateEdgeService();

        return $this->clientEval
            ? new ClientEvalFeatureContext($repository, $edgeService)
            : new ServerEvalFeatureContext($repository, $edgeService);
    }

    public function close(): void
    {
        if ($this->edgeService !== null) {
            $this->edgeService->close();
            $this->edgeService = null;
        }
    }
}
