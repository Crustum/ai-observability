<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Pricing;

use Cake\Chronos\Chronos;
use Cake\Core\Configure;
use Crustum\AiObservability\Contracts\CostCalculator;
use Crustum\AiObservability\Data\Money;
use Crustum\AiObservability\Data\TokenUsage;
use DateTimeZone;
use Throwable;

/**
 * ConfigCostCalculator
 *
 * Calculates estimated AI usage cost from configuration pricing.
 */
final class ConfigCostCalculator implements CostCalculator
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
    ): ?Money {
        $pricing = Configure::read('AiObservability.pricing', []);

        if (! is_array($pricing)) {
            return null;
        }

        $providerPricing = $pricing[$provider] ?? null;
        $modelPricing = is_array($providerPricing)
            ? ($providerPricing[$model] ?? null)
            : null;

        if (
            ! is_array($modelPricing)
            || $usage->input === null
            || ($usage->outputApplicable && $usage->output === null)
        ) {
            return null;
        }

        $peak = $this->isPeak($pricing, $occurredAt);
        $prefix = $peak ? 'peak_' : '';
        $inputRate = $this->rate($modelPricing, $prefix . 'input_per_million')
            ?? ($peak ? $this->rate($modelPricing, 'input_per_million') : null);
        $outputRate = $this->rate($modelPricing, $prefix . 'output_per_million')
            ?? ($peak ? $this->rate($modelPricing, 'output_per_million') : null);
        $cachedInputRate = $this->rate($modelPricing, $prefix . 'cached_input_per_million')
            ?? ($peak ? $this->rate($modelPricing, 'cached_input_per_million') : null);
        $cacheWriteInputRate = $this->rate($modelPricing, $prefix . 'cache_write_input_per_million')
            ?? ($peak ? $this->rate($modelPricing, 'cache_write_input_per_million') : null);
        $cachedInput = $usage->cachedInput ?? 0;
        $cacheWriteInput = $usage->cacheWriteInput ?? 0;
        $output = $usage->output ?? 0;

        if (
            $usage->input < 0
            || $output < 0
            || $cachedInput < 0
            || $cacheWriteInput < 0
            || (
                $usage->inputIncludesCached
                && ($cachedInput + $cacheWriteInput) > $usage->input
            )
        ) {
            return null;
        }

        $uncachedInput = $usage->inputIncludesCached
            ? $usage->input - $cachedInput - $cacheWriteInput
            : $usage->input;

        if (
            $inputRate === null
            || ($usage->outputApplicable && $outputRate === null)
            || ($cachedInput > 0 && $cachedInputRate === null)
            || ($cacheWriteInput > 0 && $cacheWriteInputRate === null)
        ) {
            return null;
        }

        $currency = $modelPricing['currency'] ?? null;

        if (! is_string($currency) || strlen($currency) !== 3) {
            return null;
        }

        $amount = (
            ($uncachedInput * $inputRate)
            + ($output * ($outputRate ?? 0.0))
            + ($cachedInput * ($cachedInputRate ?? 0.0))
            + ($cacheWriteInput * ($cacheWriteInputRate ?? 0.0))
        ) / 1_000_000;
        $metadata = is_array($pricing['_meta'] ?? null) ? $pricing['_meta'] : [];

        return new Money(
            amount: number_format($amount, 8, '.', ''),
            currency: strtoupper($currency),
            catalogVersion: is_string($metadata['version'] ?? null)
                ? $metadata['version']
                : null,
            effectiveDate: is_string($metadata['effective_date'] ?? null)
                ? $metadata['effective_date']
                : null,
            tier: $this->hasPeakWindows($pricing) ? ($peak ? 'peak' : 'offpeak') : null,
        );
    }

    /**
     * Check whether the given timestamp falls inside a configured peak window.
     *
     * Invalid windows are ignored silently — pricing must never throw.
     *
     * @param array<string, mixed> $pricing Pricing configuration.
     * @param \Cake\Chronos\Chronos|null $occurredAt Usage timestamp, or null for base rates.
     * @return bool True when a peak rate applies.
     */
    private function isPeak(array $pricing, ?Chronos $occurredAt): bool
    {
        if (!$occurredAt instanceof Chronos) {
            return false;
        }

        $peak = $pricing['peak'] ?? null;

        if (! is_array($peak)) {
            return false;
        }

        try {
            $timezone = new DateTimeZone((string)($peak['timezone'] ?? 'UTC'));
        } catch (Throwable) {
            return false;
        }

        $windows = $peak['windows'] ?? null;

        if (! is_array($windows)) {
            return false;
        }

        $local = $occurredAt->setTimezone($timezone);
        $day = (int)$local->format('N');
        $time = $local->format('H:i');

        foreach ($windows as $window) {
            if (! is_array($window)) {
                continue;
            }

            $days = array_values(array_filter(
                (array)($window['days'] ?? []),
                fn(mixed $value): bool => is_int($value) && $value >= 1 && $value <= 7,
            ));

            $start = $window['start'] ?? null;
            $end = $window['end'] ?? null;

            if ($days === [] || ! $this->isClockTime($start) || ! $this->isClockTime($end) || $start === $end) {
                continue;
            }

            if (! in_array($day, $days, true)) {
                continue;
            }

            if ($end <= $start ? ($time >= $start || $time < $end) : ($time >= $start && $time < $end)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check whether peak windows are configured at all.
     *
     * @param array<string, mixed> $pricing Pricing configuration.
     * @return bool True when a peak section exists.
     */
    private function hasPeakWindows(array $pricing): bool
    {
        return is_array($pricing['peak'] ?? null);
    }

    /**
     * Check whether the given value is a valid `HH:MM` clock time.
     *
     * @param mixed $value Candidate value.
     * @return bool True when the value is a valid clock time.
     */
    private function isClockTime(mixed $value): bool
    {
        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1;
    }

    /**
     * Read a per-million rate from the given model pricing.
     *
     * @param array<string, mixed> $pricing Model pricing.
     * @param string $key Rate key.
     * @return float|null Rate, or null when missing or invalid.
     */
    private function rate(array $pricing, string $key): ?float
    {
        $rate = $pricing[$key] ?? null;

        if (! is_int($rate) && ! is_float($rate) && ! is_string($rate)) {
            return null;
        }

        if (! is_numeric($rate) || (float)$rate < 0) {
            return null;
        }

        return (float)$rate;
    }
}
