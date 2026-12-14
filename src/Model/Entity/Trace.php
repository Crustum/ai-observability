<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Model\Entity;

use Cake\ORM\Entity;

/**
 * Trace
 *
 * A stored AI operation trace.
 *
 * @property string|null $id Record identifier.
 * @property string|null $trace_id Trace identifier.
 * @property string|null $root_span_id Root span identifier.
 * @property string|null $name Trace name.
 * @property string|null $operation Operation name.
 * @property string|null $status Trace status.
 * @property string|null $provider Provider name.
 * @property string|null $model Model name.
 * @property string|null $agent_class Agent class name.
 * @property string|null $conversation_id Conversation identifier.
 * @property string|null $user_id User identifier.
 * @property string|null $user_type User type.
 * @property string|null $feature Feature tag.
 * @property int|null $input_tokens Input tokens.
 * @property int|null $output_tokens Output tokens.
 * @property int|null $cached_input_tokens Cached input tokens.
 * @property int|null $cache_write_input_tokens Cache write input tokens.
 * @property int|null $reasoning_tokens Reasoning tokens.
 * @property int|null $total_tokens Total tokens.
 * @property string|null $estimated_cost Estimated cost.
 * @property string|null $currency Currency code.
 * @property int|null $duration_ms Duration in milliseconds.
 * @property \Cake\Chronos\Chronos|null $started_at Start timestamp.
 * @property \Cake\Chronos\Chronos|null $ended_at End timestamp.
 * @property array<string, mixed>|null $metadata Trace metadata.
 * @property array<string, mixed>|null $tags Trace tags.
 * @property \Cake\Chronos\Chronos|null $created_at Creation timestamp.
 * @property \Cake\Chronos\Chronos|null $updated_at Update timestamp.
 */
class Trace extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'trace_id' => true,
        'root_span_id' => true,
        'name' => true,
        'operation' => true,
        'status' => true,
        'provider' => true,
        'model' => true,
        'agent_class' => true,
        'conversation_id' => true,
        'user_id' => true,
        'user_type' => true,
        'feature' => true,
        'input_tokens' => true,
        'output_tokens' => true,
        'cached_input_tokens' => true,
        'cache_write_input_tokens' => true,
        'reasoning_tokens' => true,
        'total_tokens' => true,
        'estimated_cost' => true,
        'currency' => true,
        'duration_ms' => true,
        'started_at' => true,
        'ended_at' => true,
        'metadata' => true,
        'tags' => true,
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
