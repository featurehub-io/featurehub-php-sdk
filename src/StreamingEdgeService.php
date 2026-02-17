<?php

declare(strict_types=1);

namespace FeatureHub\Sdk;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;

class StreamingEdgeService implements EdgeService
{
    private bool $clientEval;
    private bool $stopped = false;
    private string $url;
    private InternalFeatureRepository $repository;
    private ClientInterface $http;

    private const SDK_NAME = 'PHP';
    private const SDK_VERSION = '1.0.0';

    public function __construct(
        string $edgeUrl,
        array $apiKeys,
        InternalFeatureRepository $repository,
        ?ClientInterface $httpClient = null
    ) {
        $this->url = $edgeUrl . 'features/' . $apiKeys[0];
        $this->repository = $repository;
        $this->clientEval = str_contains($apiKeys[0], '*');
        $this->http = $httpClient ?? new Client();
    }

    public function poll(): void
    {
        $response = $this->http->request('GET', $this->url, [
            'headers' => [
                'Accept' => 'text/event-stream',
                'X-SDK' => self::SDK_NAME,
                'X-SDK-Version' => self::SDK_VERSION,
            ],
            'stream' => true,
        ]);

        if ($response->getStatusCode() === 200) {
            $body = (string) $response->getBody();
            $this->processEvents($body);
        } elseif ($response->getStatusCode() === 404) {
            $this->repository->notify('failed', null);
        }
    }

    private function processEvents(string $body): void
    {
        $lines = explode("\n", $body);
        $event = '';
        $data = '';

        foreach ($lines as $line) {
            if (str_starts_with($line, 'event:')) {
                $event = trim(substr($line, 6));
            } elseif (str_starts_with($line, 'data:')) {
                $data = trim(substr($line, 5));
            } elseif (trim($line) === '' && $event !== '' && $data !== '') {
                if ($event === 'config') {
                    $payload = json_decode($data, true);
                    if (isset($payload['edge.stale'])) {
                        $this->stopped = true;
                    }
                } else {
                    $decoded = $this->checkData($data);
                    $this->repository->notify($event, $decoded);
                }
                $event = '';
                $data = '';
            }
        }
    }

    private function checkData(string $data): mixed
    {
        if ($data && (str_starts_with($data, '{') || str_starts_with($data, '['))) {
            return json_decode($data, true);
        }
        return $data;
    }

    public function clientEvaluated(): bool
    {
        return $this->clientEval;
    }

    public function close(): void
    {
        $this->stopped = true;
    }

    public function isStopped(): bool
    {
        return $this->stopped;
    }

    public function contextChange(string $header): void
    {
        // not supported for streaming
    }
}
