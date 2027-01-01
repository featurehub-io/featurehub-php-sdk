<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Tests;

use Closure;
use Fiber;
use LogicException;

/**
 * Stands in for Swoole's Coroutine, which these tests do not have, with a fiber as each coroutine.
 */
final class FiberCoroutine
{
    private static int $sleeps = 0;

    public static function getCid(): int
    {
        $fiber = Fiber::getCurrent();

        return $fiber === null ? -1 : spl_object_id($fiber);
    }

    public static function sleep(float $seconds): void
    {
        if (++self::$sleeps > 1000) {
            // not an exception, as whatever waits here could catch it and wait again
            fwrite(STDERR, "a coroutine waits for ever\n");
            exit(1);
        }
        Fiber::suspend();
    }

    /** @param Closure(): mixed $code */
    public static function run(Closure $code): mixed
    {
        $fiber = new Fiber($code);
        $fiber->start();
        while (!$fiber->isTerminated()) {
            if (!$fiber->isSuspended()) {
                throw new LogicException('the fiber is not waiting');
            }
            if (Fiber::getCurrent() !== null) {
                self::sleep(0.001);
            }
            $fiber->resume();
        }

        return $fiber->getReturn();
    }
}
