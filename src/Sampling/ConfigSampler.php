<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Sampling;

use Crustum\AiObservability\Contracts\Sampler;

/**
 * ConfigSampler
 *
 * Deterministically samples traces by identifier hash.
 */
final class ConfigSampler implements Sampler
{
    /**
     * Decide whether the given trace is sampled at the given rate.
     *
     * @param string $traceId Trace identifier.
     * @param float $rate Sample rate between 0 and 1.
     * @return bool True when the trace is sampled.
     */
    public function shouldSample(string $traceId, float $rate): bool
    {
        $rate = max(0.0, min(1.0, $rate));

        if ($rate === 0.0) {
            return false;
        }

        if ($rate === 1.0) {
            return true;
        }

        $bucket = (int)sprintf('%u', crc32($traceId));

        return $bucket / 4_294_967_296 < $rate;
    }
}
