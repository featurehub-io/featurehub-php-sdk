<?php

declare(strict_types=1);

namespace FeatureHub\Sdk;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;

class PollingEdgeService implements EdgeService
{
    private int $interval;
    private InternalFeatureRepository $repository;
    private bool $cancel = false;
    private bool $stopped = false;
    private bool $clientEval;
    private ?string $context = null;
    private ?string $etag = null;
    private ?string $shaContext = null;
    private ClientInterface $http;
    private string $url;

    private const SDK_NAME = 'PHP';
    private const SDK_VERSION = '1.0.0';

    public function __construct(
        string $edgeUrl,
        array $apiKeys,
        InternalFeatureRepository $repository,
        int $interval,
        ?ClientInterface $httpClient = null
    ) {
        $this->interval = $interval;
        $this->repository = $repository;
        $this->clientEval = str_contains($apiKeys[0], '*');
        $this->http = $httpClient ?? new Client();

        $this->url = $edgeUrl . 'features?' . implode('&', array_map(
            fn(string $k) => 'apiKey=' . $k,
            $apiKeys
        ));
    }

    public function updateInterval(int $interval): void
    {
        $this->interval = $interval;
    }

    public function poll(): void
    {
        $this->cancel = false;
        $this->getUpdates();
    }

    private function getUpdates(): void
    {
        $shaContext = $this->shaContext ?? '0';
        $url = "{$this->url}&contextSha={$shaContext}";

        $headers = [
            'X-SDK' => self::SDK_NAME,
            'X-SDK-Version' => self::SDK_VERSION,
        ];

        if ($this->etag !== null) {
            $headers['if-none-match'] = $this->etag;
        }

        if ($this->context !== null) {
            $headers['x-featurehub'] = $this->context;
        }

        $response = $this->http->request('GET', $url, ['headers' => $headers, 'http_errors' => false]);
        $status = $response->getStatusCode();

        if ($status === 200 || $status === 236) {
            $etagHeader = $response->getHeader('etag');
            if (!empty($etagHeader)) {
                $this->etag = $etagHeader[0];
            }

            $cacheControl = $response->getHeader('cache-control');
            if (!empty($cacheControl)) {
                $this->cacheControlPollingInterval($cacheControl[0]);
            }

            $this->processSuccessfulResults(json_decode((string) $response->getBody(), true));

            if ($status === 236) {
                $this->stopped = true;
            }
        } elseif ($status === 404) {
            $this->repository->notify('failed', null);
            $this->cancel = true;
        } elseif ($status === 503) {
            // dacha is busy, just wait
            return;
        }
    }

    private function cacheControlPollingInterval(string $cacheControl): void
    {
        if (preg_match('/max-age=(\d+)/', $cacheControl, $matches)) {
            $newInterval = (int) $matches[1];
            if ($newInterval > 0) {
                $this->interval = $newInterval;
            }
        }
    }

    public function clientEvaluated(): bool
    {
        return $this->clientEval;
    }

    public function close(): void
    {
        $this->cancel = true;
    }

    public function contextChange(string $header): void
    {
        $oldContext = $this->context;
        $this->context = $header;
        $this->shaContext = hash('sha256', $header);
        if ($oldContext !== $header) {
            $this->getUpdates();
        }
    }

    public function isCancelled(): bool
    {
        return $this->cancel;
    }

    public function isStopped(): bool
    {
        return $this->stopped;
    }

    public function getInterval(): int
    {
        return $this->interval;
    }

    private function processSuccessfulResults(array $data): void
    {
        foreach ($data as $featureApikey) {
            if ($featureApikey) {
                $this->repository->notify('features', $featureApikey['features']);
            }
        }
    }
}
