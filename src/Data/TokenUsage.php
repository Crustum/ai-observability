<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Data;

/**
 * TokenUsage
 *
 * Token usage of a single AI operation.
 */
final readonly class TokenUsage
{
    /**
     * Constructor
     *
     * @param int|null $input Uncached input tokens.
     * @param int|null $output Output tokens.
     * @param int|null $cachedInput Cached input tokens.
     * @param int|null $reasoning Reasoning tokens.
     * @param int|null $total Total tokens.
     * @param int|null $cacheWriteInput Cache write input tokens.
     * @param bool $inputIncludesCached Whether input includes cached tokens.
     * @param bool $outputApplicable Whether output tokens apply to costing.
     */
    public function __construct(
        public ?int $input = null,
        public ?int $output = null,
        public ?int $cachedInput = null,
        public ?int $reasoning = null,
        public ?int $total = null,
        public ?int $cacheWriteInput = null,
        public bool $inputIncludesCached = true,
        public bool $outputApplicable = true,
    ) {
    }

    /**
     * Export usage as a plain array.
     *
     * @return array<string, bool|int|null> Usage payload.
     */
    public function toArray(): array
    {
        return [
            'input' => $this->input,
            'output' => $this->output,
            'cached_input' => $this->cachedInput,
            'cache_write_input' => $this->cacheWriteInput,
            'reasoning' => $this->reasoning,
            'total' => $this->total,
            'input_includes_cached' => $this->inputIncludesCached,
            'output_applicable' => $this->outputApplicable,
        ];
    }
}
