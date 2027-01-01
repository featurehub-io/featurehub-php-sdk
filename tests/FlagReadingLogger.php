<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Tests;

use OpenFeature\interfaces\flags\Client;
use Psr\Log\AbstractLogger;

/**
 * An application's logger that has a flag of its own.
 */
final class FlagReadingLogger extends AbstractLogger
{
    public ?Client $client = null;

    /** @var list<mixed> */
    public array $values = [];

    public function __construct(private readonly bool $inAnotherCoroutine)
    {
    }

    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $read = fn () => $this->client?->getStringValue('ling', 'none');
        $this->values[] = $this->inAnotherCoroutine ? FiberCoroutine::run($read) : $read();
    }
}
