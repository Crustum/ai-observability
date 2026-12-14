<?php
declare(strict_types=1);

/**
 * Test database schema for Crustum/AiObservability.
 *
 * Mirrors the plugin migrations without foreign key constraints.
 *
 * @return array<string, mixed>
 */
return [
    'ai_observatory_traces' => [
        'columns' => [
            'id' => ['type' => 'uuid', 'null' => false],
            'trace_id' => ['type' => 'uuid', 'null' => false],
            'root_span_id' => ['type' => 'uuid', 'null' => false],
            'name' => ['type' => 'string', 'length' => 255, 'null' => false],
            'operation' => ['type' => 'string', 'length' => 255, 'null' => true, 'default' => null],
            'status' => ['type' => 'string', 'length' => 32, 'null' => false],
            'provider' => ['type' => 'string', 'length' => 255, 'null' => true, 'default' => null],
            'model' => ['type' => 'string', 'length' => 255, 'null' => true, 'default' => null],
            'agent_class' => ['type' => 'string', 'length' => 255, 'null' => true, 'default' => null],
            'conversation_id' => ['type' => 'string', 'length' => 36, 'null' => true, 'default' => null],
            'user_id' => ['type' => 'string', 'length' => 255, 'null' => true, 'default' => null],
            'user_type' => ['type' => 'string', 'length' => 255, 'null' => true, 'default' => null],
            'feature' => ['type' => 'string', 'length' => 255, 'null' => true, 'default' => null],
            'input_tokens' => ['type' => 'biginteger', 'null' => true, 'default' => null],
            'output_tokens' => ['type' => 'biginteger', 'null' => true, 'default' => null],
            'cached_input_tokens' => ['type' => 'biginteger', 'null' => true, 'default' => null],
            'cache_write_input_tokens' => ['type' => 'biginteger', 'null' => true, 'default' => null],
            'reasoning_tokens' => ['type' => 'biginteger', 'null' => true, 'default' => null],
            'total_tokens' => ['type' => 'biginteger', 'null' => true, 'default' => null],
            'estimated_cost' => ['type' => 'decimal', 'length' => 20, 'precision' => 8, 'null' => true, 'default' => null],
            'currency' => ['type' => 'string', 'length' => 3, 'null' => true, 'default' => null],
            'duration_ms' => ['type' => 'biginteger', 'null' => true, 'default' => null],
            'started_at' => ['type' => 'datetime', 'null' => false],
            'ended_at' => ['type' => 'datetime', 'null' => true, 'default' => null],
            'metadata' => ['type' => 'json', 'null' => true, 'default' => null],
            'tags' => ['type' => 'json', 'null' => true, 'default' => null],
            'created_at' => ['type' => 'datetime', 'null' => true, 'default' => null],
            'updated_at' => ['type' => 'datetime', 'null' => true, 'default' => null],
        ],
        'constraints' => [
            'primary' => ['type' => 'primary', 'columns' => ['id']],
            'trace_id_unique' => ['type' => 'unique', 'columns' => ['trace_id']],
        ],
        'indexes' => [
            'traces_status' => ['type' => 'index', 'columns' => ['status']],
            'traces_provider' => ['type' => 'index', 'columns' => ['provider']],
            'traces_model' => ['type' => 'index', 'columns' => ['model']],
            'traces_agent_class' => ['type' => 'index', 'columns' => ['agent_class']],
            'traces_conversation_id' => ['type' => 'index', 'columns' => ['conversation_id']],
            'traces_feature' => ['type' => 'index', 'columns' => ['feature']],
            'traces_started_at' => ['type' => 'index', 'columns' => ['started_at']],
            'traces_created_at' => ['type' => 'index', 'columns' => ['created_at']],
        ],
    ],
    'ai_observatory_spans' => [
        'columns' => [
            'id' => ['type' => 'uuid', 'null' => false],
            'trace_id' => ['type' => 'uuid', 'null' => false],
            'span_id' => ['type' => 'uuid', 'null' => false],
            'parent_span_id' => ['type' => 'uuid', 'null' => true, 'default' => null],
            'type' => ['type' => 'string', 'length' => 32, 'null' => false],
            'name' => ['type' => 'string', 'length' => 255, 'null' => false],
            'status' => ['type' => 'string', 'length' => 32, 'null' => false],
            'provider' => ['type' => 'string', 'length' => 255, 'null' => true, 'default' => null],
            'model' => ['type' => 'string', 'length' => 255, 'null' => true, 'default' => null],
            'sequence' => ['type' => 'integer', 'null' => false],
            'started_at' => ['type' => 'datetime', 'null' => false],
            'ended_at' => ['type' => 'datetime', 'null' => true, 'default' => null],
            'duration_ms' => ['type' => 'biginteger', 'null' => true, 'default' => null],
            'input_tokens' => ['type' => 'biginteger', 'null' => true, 'default' => null],
            'output_tokens' => ['type' => 'biginteger', 'null' => true, 'default' => null],
            'cached_input_tokens' => ['type' => 'biginteger', 'null' => true, 'default' => null],
            'cache_write_input_tokens' => ['type' => 'biginteger', 'null' => true, 'default' => null],
            'reasoning_tokens' => ['type' => 'biginteger', 'null' => true, 'default' => null],
            'total_tokens' => ['type' => 'biginteger', 'null' => true, 'default' => null],
            'estimated_cost' => ['type' => 'decimal', 'length' => 20, 'precision' => 8, 'null' => true, 'default' => null],
            'request_payload' => ['type' => 'json', 'null' => true, 'default' => null],
            'response_payload' => ['type' => 'json', 'null' => true, 'default' => null],
            'metadata' => ['type' => 'json', 'null' => true, 'default' => null],
            'error_type' => ['type' => 'string', 'length' => 255, 'null' => true, 'default' => null],
            'error_message' => ['type' => 'text', 'length' => 16777215, 'null' => true, 'default' => null],
            'error_stack' => ['type' => 'text', 'length' => 16777215, 'null' => true, 'default' => null],
            'created_at' => ['type' => 'datetime', 'null' => true, 'default' => null],
            'updated_at' => ['type' => 'datetime', 'null' => true, 'default' => null],
        ],
        'constraints' => [
            'primary' => ['type' => 'primary', 'columns' => ['id']],
            'trace_span_unique' => ['type' => 'unique', 'columns' => ['trace_id', 'span_id']],
        ],
        'indexes' => [
            'spans_parent_span_id' => ['type' => 'index', 'columns' => ['parent_span_id']],
            'spans_type' => ['type' => 'index', 'columns' => ['type']],
            'spans_status' => ['type' => 'index', 'columns' => ['status']],
            'spans_provider' => ['type' => 'index', 'columns' => ['provider']],
            'spans_model' => ['type' => 'index', 'columns' => ['model']],
            'spans_started_at' => ['type' => 'index', 'columns' => ['started_at']],
            'spans_trace_sequence' => ['type' => 'index', 'columns' => ['trace_id', 'sequence']],
        ],
    ],
    'ai_observatory_events' => [
        'columns' => [
            'id' => ['type' => 'uuid', 'null' => false],
            'trace_id' => ['type' => 'uuid', 'null' => false],
            'span_id' => ['type' => 'uuid', 'null' => true, 'default' => null],
            'event_type' => ['type' => 'string', 'length' => 255, 'null' => false],
            'occurred_at' => ['type' => 'datetime', 'null' => false],
            'payload' => ['type' => 'json', 'null' => true, 'default' => null],
            'created_at' => ['type' => 'datetime', 'null' => true, 'default' => null],
        ],
        'constraints' => [
            'primary' => ['type' => 'primary', 'columns' => ['id']],
        ],
        'indexes' => [
            'events_trace_occurred' => ['type' => 'index', 'columns' => ['trace_id', 'occurred_at']],
            'events_span_id' => ['type' => 'index', 'columns' => ['span_id']],
            'events_event_type' => ['type' => 'index', 'columns' => ['event_type']],
        ],
    ],
];
