<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Contracts;

use Cake\Chronos\Chronos;
use Crustum\AiObservability\Data\Money;
use Crustum\AiObservability\Data\TokenUsage;

/**
 * Calculates estimated AI usage cost.
 */
interface CostCalculator
{
    /**
     * Calculate the estimated cost for the given provider, model, and usage.
     *
     * @param string $provider Provider name.
     * @param string $model Model name.
     * @param \Crustum\AiObservability\Data\TokenUsage $usage Token usage.
     * @param \Cake\Chronos\Chronos|null $occurredAt Usage timestamp for time-based rates, or null for base rates.
     * @return \Crustum\AiObservability\Data\Money|null Estimated cost, or null when unpriced.
     */
    public function calculate(
        string $provider,
        string $model,
        TokenUsage $usage,
        ?Chronos $occurredAt = null,
    ): ?Money;
}
