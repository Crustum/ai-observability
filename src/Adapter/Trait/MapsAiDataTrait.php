<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Adapter\Trait;

use Cake\Chronos\Chronos;
use Crustum\Ai\Contracts\Providers\Provider;
use Crustum\Ai\Responses\Data\Usage;
use Crustum\AiObservability\Data\TokenUsage;

/**
 * MapsAiDataTrait
 *
 * Shares provider and usage mapping between AI SDK event adapters.
 */
trait MapsAiDataTrait
{
    /**
     * Get the current timestamp.
     *
     * @return \Cake\Chronos\Chronos Current timestamp.
     */
    protected function now(): Chronos
    {
        return Chronos::now();
    }

    /**
     * Get the provider name.
     *
     * @param \Crustum\Ai\Contracts\Providers\Provider $provider Provider instance.
     * @return string Provider name.
     */
    protected function providerName(Provider $provider): string
    {
        return $provider->name();
    }

    /**
     * Map SDK usage to normalized token usage.
     *
     * @param \Crustum\Ai\Responses\Data\Usage $usage SDK usage.
     * @param string $provider Provider name.
     * @return \Crustum\AiObservability\Data\TokenUsage Normalized usage.
     */
    protected function tokenUsage(Usage $usage, string $provider): TokenUsage
    {
        $values = $usage->toArray();

        if (array_key_exists('input_tokens', $values)) {
            $cached = $values['cache_read_input_tokens'] ?? null;
            $written = $values['cache_write_input_tokens'] ?? null;

            return new TokenUsage(
                input: $values['input_tokens'] - ($cached ?? 0) - ($written ?? 0),
                output: $values['output_tokens'],
                cachedInput: $cached,
                reasoning: $values['reasoning_tokens'] ?? null,
                total: $values['input_tokens'] + $values['output_tokens'],
                cacheWriteInput: $written,
                inputIncludesCached: false,
            );
        }

        $cachedInput = max(0, $values['cache_read_input_tokens']);
        $cacheWriteInput = max(0, $values['cache_write_input_tokens']);
        $reportedInput = max(0, $values['prompt_tokens']);
        $inputIncludesCached = in_array(strtolower($provider), [
            'deepseek',
            'groq',
            'openai-compatible',
            'openrouter',
        ], true);
        $uncachedInput = $inputIncludesCached
            ? max(0, $reportedInput - $cachedInput - $cacheWriteInput)
            : $reportedInput;

        return new TokenUsage(
            input: $uncachedInput,
            output: max(0, $values['completion_tokens']),
            cachedInput: $cachedInput,
            reasoning: max(0, $values['reasoning_tokens']),
            total: $uncachedInput
                + $cachedInput
                + $cacheWriteInput
                + max(0, $values['completion_tokens']),
            cacheWriteInput: $cacheWriteInput,
            inputIncludesCached: false,
        );
    }
}
