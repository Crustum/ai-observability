<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Contracts;

/**
 * Decides whether a trace is sampled.
 */
interface Sampler
{
    /**
     * Decide whether the given trace is sampled at the given rate.
     *
     * @param string $traceId Trace identifier.
     * @param float $rate Sample rate between 0 and 1.
     * @return bool True when the trace is sampled.
     */
    public function shouldSample(string $traceId, float $rate): bool;
}
