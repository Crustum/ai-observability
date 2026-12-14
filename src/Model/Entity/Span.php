<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Model\Entity;

use Cake\ORM\Entity;

/**
 * Span
 *
 * A stored AI operation span.
 *
 * @property string|null $id Record identifier.
 * @property string|null $trace_id Trace identifier.
 * @property string|null $span_id Span identifier.
 * @property string|null $parent_span_id Parent span identifier.
 * @property string|null $type Span operation type.
 * @property string|null $name Span name.
 * @property string|null $status Span status.
 * @property string|null $provider Provider name.
 * @property string|null $model Model name.
 * @property int|null $sequence Span sequence.
 * @property \Cake\Chronos\Chronos|null $started_at Start timestamp.
 * @property \Cake\Chronos\Chronos|null $ended_at End timestamp.
 * @property int|null $duration_ms Duration in milliseconds.
 * @property int|null $input_tokens Input tokens.
 * @property int|null $output_tokens Output tokens.
 * @property int|null $cached_input_tokens Cached input tokens.
 * @property int|null $cache_write_input_tokens Cache write input tokens.
 * @property int|null $reasoning_tokens Reasoning tokens.
 * @property int|null $total_tokens Total tokens.
 * @property string|null $estimated_cost Estimated cost.
 * @property array<string, mixed>|null $request_payload Request payload.
 * @property array<string, mixed>|null $response_payload Response payload.
 * @property array<string, mixed>|null $metadata Span metadata.
 * @property string|null $error_type Error type.
 * @property string|null $error_message Error message.
 * @property string|null $error_stack Error stack trace.
 * @property \Cake\Chronos\Chronos|null $created_at Creation timestamp.
 * @property \Cake\Chronos\Chronos|null $updated_at Update timestamp.
 */
class Span extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'trace_id' => true,
        'span_id' => true,
        'parent_span_id' => true,
        'type' => true,
        'name' => true,
        'status' => true,
        'provider' => true,
        'model' => true,
        'sequence' => true,
        'started_at' => true,
        'ended_at' => true,
        'duration_ms' => true,
        'input_tokens' => true,
        'output_tokens' => true,
        'cached_input_tokens' => true,
        'cache_write_input_tokens' => true,
        'reasoning_tokens' => true,
        'total_tokens' => true,
        'estimated_cost' => true,
        'request_payload' => true,
        'response_payload' => true,
        'metadata' => true,
        'error_type' => true,
        'error_message' => true,
        'error_stack' => true,
        'created_at' => true,
        'updated_at' => true,
    ];

    /**
     * Format the estimated cost with fixed decimal precision.
     *
     * @param mixed $value Raw cost value.
     * @return string|null Formatted cost, or null when missing.
     */
    protected function _getEstimatedCost(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return number_format((float)$value, 8, '.', '');
    }
}
