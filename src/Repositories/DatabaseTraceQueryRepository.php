<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Repositories;

use Cake\Chronos\Chronos;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Crustum\AiObservability\Contracts\Redactor;
use Crustum\AiObservability\Contracts\TraceQueryRepository;
use Crustum\AiObservability\Model\Entity\Trace;
use Crustum\AiObservability\Model\Table\ObservatoryEventsTable;
use Crustum\AiObservability\Model\Table\SpansTable;
use Crustum\AiObservability\Model\Table\TracesTable;
use Crustum\AiObservability\Support\PayloadLimiter;

/**
 * DatabaseTraceQueryRepository
 *
 * Queries stored traces, spans, and events for the dashboard.
 */
final readonly class DatabaseTraceQueryRepository implements TraceQueryRepository
{
    /**
     * Constructor
     *
     * @param \Crustum\AiObservability\Contracts\Redactor $redactor Payload redactor.
     * @param \Crustum\AiObservability\Support\PayloadLimiter $payloadLimiter Payload limiter.
     * @param \Crustum\AiObservability\Model\Table\TracesTable $traces Traces table.
     * @param \Crustum\AiObservability\Model\Table\SpansTable $spans Spans table.
     * @param \Crustum\AiObservability\Model\Table\ObservatoryEventsTable $events Events table.
     */
    public function __construct(
        private Redactor $redactor,
        private PayloadLimiter $payloadLimiter,
        private TracesTable $traces,
        private SpansTable $spans,
        private ObservatoryEventsTable $events,
    ) {
    }

    /**
     * Paginate stored traces by the given filters.
     *
     * @param array<string, mixed> $filters Search filters.
     * @return array{
     *     data: list<array<string, mixed>>,
     *     meta: array<string, mixed>
     * } Paginated traces and metadata.
     */
    public function paginate(array $filters): array
    {
        $query = $this->traces->find('filtered', filters: $filters)
            ->select([
                'id',
                'trace_id',
                'name',
                'status',
                'provider',
                'model',
                'agent_class',
                'conversation_id',
                'user_id',
                'user_type',
                'feature',
                'input_tokens',
                'output_tokens',
                'total_tokens',
                'estimated_cost',
                'currency',
                'duration_ms',
                'started_at',
                'ended_at',
            ]);

        $page = (int)($filters['page'] ?? 1);
        $perPage = (int)($filters['per_page'] ?? 25);
        $total = (clone $query)->count();
        $rows = $query
            ->orderByDesc('started_at')
            ->orderByDesc('trace_id')
            ->page($page, $perPage)
            ->all()
            ->toList();
        $traceIds = array_values(array_map(
            fn(EntityInterface $trace): string => (string)$trace->get('trace_id'),
            $rows,
        ));
        $spansCount = $this->spans->countByTraceId($traceIds);
        $toolCount = $this->spans->countByTraceId($traceIds, ['type IN' => ['tool', 'mcp']]);
        $errorCount = $this->spans->countByTraceId($traceIds, ['error_message IS NOT' => null]);
        $traces = array_values(array_map(
            fn(EntityInterface $trace): array => $this->traceSummary(
                $trace,
                (int)($spansCount[(string)$trace->get('trace_id')] ?? 0),
                (int)($toolCount[(string)$trace->get('trace_id')] ?? 0),
                (int)($errorCount[(string)$trace->get('trace_id')] ?? 0),
            ),
            $rows,
        ));

        return [
            'data' => $traces,
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int)ceil($total / $perPage)),
                'filter_options' => $filters['include_filter_options'] ?? true
                    ? $this->filterOptions()
                    : null,
            ],
        ];
    }

    /**
     * Find a stored trace with its spans and events.
     *
     * @param string $traceId Trace identifier.
     * @return array<string, mixed>|null Trace payload, or null when missing.
     */
    public function find(string $traceId): ?array
    {
        $trace = $this->traces->getByTraceId($traceId);

        if (!$trace instanceof Trace) {
            return null;
        }

        $maxSpans = max(
            1,
            (int)Configure::read('AiObservability.dashboard.max_spans_per_trace', 1_000),
        );
        $maxEvents = max(
            1,
            (int)Configure::read('AiObservability.dashboard.max_events_per_trace', 1_000),
        );
        $spanRows = array_values(array_map(
            $this->spanDetail(...),
            $this->spans->find()
                ->where(['trace_id' => $traceId])
                ->orderByAsc('sequence')
                ->limit($maxSpans)
                ->all()
                ->toList(),
        ));
        $eventRows = $this->events->find()
            ->where(['trace_id' => $traceId])
            ->orderByAsc('occurred_at')
            ->orderByAsc('id')
            ->limit($maxEvents + 1)
            ->all()
            ->toList();
        $eventsTruncated = count($eventRows) > $maxEvents;
        $events = array_map(
            fn(EntityInterface $event): array => [
                'id' => $event->get('id'),
                'span_id' => $event->get('span_id'),
                'event_type' => $event->get('event_type'),
                'occurred_at' => $this->date($event->get('occurred_at')),
                'payload' => $this->payload($event->get('payload'), 'event'),
            ],
            array_slice($eventRows, 0, $maxEvents),
        );

        return [
            'data' => [
                ...$this->traceSummary(
                    $trace,
                    $this->spans->find()->where(['trace_id' => $traceId])->count(),
                    $this->spans->find()->where(['trace_id' => $traceId])
                        ->whereInList('type', ['tool', 'mcp'])->count(),
                    $this->spans->find()->where(['trace_id' => $traceId])
                        ->whereNotNull('error_message')->count(),
                ),
                'operation' => $trace->get('operation'),
                'root_span_id' => $trace->get('root_span_id'),
                'cached_input_tokens' => $trace->get('cached_input_tokens'),
                'cache_write_input_tokens' => $trace->get('cache_write_input_tokens'),
                'reasoning_tokens' => $trace->get('reasoning_tokens'),
                'metadata' => $this->payload($trace->get('metadata')),
                'tags' => $this->payload($trace->get('tags')),
                'spans' => $this->spanTree($spanRows),
                'events' => $events,
                'detail_limits' => [
                    'spans_truncated' => $this->spans->find()->where(['trace_id' => $traceId])->count()
                        > count($spanRows),
                    'events_truncated' => $eventsTruncated,
                    'max_spans' => $maxSpans,
                    'max_events' => $maxEvents,
                ],
            ],
        ];
    }

    /**
     * Paginate stored conversations (traces grouped by conversation id).
     *
     * @param array<string, mixed> $filters Search filters.
     * @return array{
     *     data: list<array<string, mixed>>,
     *     meta: array<string, mixed>
     * } Paginated conversations and metadata.
     */
    public function paginateConversations(array $filters): array
    {
        $page = max(1, (int)($filters['page'] ?? 1));
        $perPage = max(1, (int)($filters['per_page'] ?? 25));

        $grouped = $this->traces->find('filtered', filters: $filters)
            ->select([
                'conversation_id',
                'turns' => $this->traces->find()->func()->count('*'),
                'first_started' => $this->traces->find()->func()->min('started_at'),
                'last_started' => $this->traces->find()->func()->max('started_at'),
            ])
            ->whereNotNull('conversation_id')
            ->groupBy('conversation_id')
            ->orderByDesc('last_started')
            ->orderByDesc('conversation_id');

        $total = count((clone $grouped)->all()->toList());
        $rows = $grouped
            ->page($page, $perPage)
            ->all()
            ->toList();
        $ids = array_values(array_map(
            fn(EntityInterface $row): string => (string)$row->get('conversation_id'),
            $rows,
        ));
        $details = $this->conversationDetails($ids, $filters);

        $conversations = array_values(array_map(
            fn(EntityInterface $row): array => $details[(string)$row->get('conversation_id')]
                ?? $this->conversationSummary(
                    (string)$row->get('conversation_id'),
                    [],
                    (int)$row->get('turns'),
                    $row->get('first_started'),
                    $row->get('last_started'),
                ),
            $rows,
        ));

        return [
            'data' => $conversations,
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int)ceil($total / $perPage)),
                'filter_options' => $filters['include_filter_options'] ?? true
                    ? $this->conversationFilterOptions()
                    : null,
            ],
        ];
    }

    /**
     * Find a stored conversation with its turns in chronological order.
     *
     * @param string $conversationId Conversation identifier.
     * @param array<string, mixed> $filters Search filters narrowing the turns.
     * @return array<string, mixed>|null Conversation payload, or null when missing.
     */
    public function findConversation(string $conversationId, array $filters = []): ?array
    {
        $traces = $this->traces->find('filtered', filters: $filters + ['conversation_id' => $conversationId])
            ->orderByAsc('started_at')
            ->orderByAsc('trace_id')
            ->all()
            ->toList();

        if ($traces === []) {
            return null;
        }

        $traceIds = array_values(array_map(
            fn(EntityInterface $trace): string => (string)$trace->get('trace_id'),
            $traces,
        ));
        $spansCount = $this->spans->countByTraceId($traceIds);
        $toolCount = $this->spans->countByTraceId($traceIds, ['type IN' => ['tool', 'mcp']]);
        $errorCount = $this->spans->countByTraceId($traceIds, ['error_message IS NOT' => null]);
        $roots = $this->rootAgentSpans($traceIds);

        $turns = array_values(array_map(
            function (EntityInterface $trace) use ($spansCount, $toolCount, $errorCount, $roots): array {
                $traceId = (string)$trace->get('trace_id');
                $root = $roots[$traceId] ?? null;
                $request = is_array($root) ? ($root['request'] ?? null) : null;
                $response = is_array($root) ? ($root['response'] ?? null) : null;

                return [
                    ...$this->traceSummary(
                        $trace,
                        (int)($spansCount[$traceId] ?? 0),
                        (int)($toolCount[$traceId] ?? 0),
                        (int)($errorCount[$traceId] ?? 0),
                    ),
                    'operation' => $trace->get('operation'),
                    'prompt' => is_array($request) && isset($request['prompt']) && is_string($request['prompt'])
                        ? $this->redactString($request['prompt'])
                        : null,
                    'response_text' => is_array($response) && isset($response['text']) && is_string($response['text'])
                        ? $this->redactString($response['text'])
                        : null,
                ];
            },
            $traces,
        ));

        $first = $traces[0];
        $last = $traces[count($traces) - 1];

        return [
            'data' => [
                ...$this->conversationSummary(
                    $conversationId,
                    $traces,
                    count($traces),
                    $first->get('started_at'),
                    $last->get('started_at'),
                ),
                'turns' => $turns,
            ],
        ];
    }

    /**
     * Aggregate trace rows into per-conversation summaries.
     *
     * @param list<string> $ids Conversation identifiers.
     * @param array<string, mixed> $filters Search filters narrowing the turns.
     * @return array<string, array<string, mixed>> Summaries keyed by conversation id.
     */
    private function conversationDetails(array $ids, array $filters): array
    {
        if ($ids === []) {
            return [];
        }

        $traces = $this->traces->find('filtered', filters: $filters)
            ->where(['conversation_id IN' => $ids])
            ->orderByAsc('started_at')
            ->orderByAsc('trace_id')
            ->all()
            ->toList();

        /** @var array<string, list<\Cake\Datasource\EntityInterface>> $grouped */
        $grouped = [];

        foreach ($traces as $trace) {
            $grouped[(string)$trace->get('conversation_id')][] = $trace;
        }

        $summaries = [];

        foreach ($grouped as $id => $rows) {
            $first = $rows[0];
            $last = $rows[count($rows) - 1];
            $summaries[$id] = $this->conversationSummary(
                $id,
                $rows,
                count($rows),
                $first->get('started_at'),
                $last->get('started_at'),
            );
        }

        return $summaries;
    }

    /**
     * Summarize one conversation from its ordered trace rows.
     *
     * @param string $conversationId Conversation identifier.
     * @param array<int, \Cake\Datasource\EntityInterface> $traces Ordered trace rows.
     * @param int $turns Turn count.
     * @param mixed $firstStarted First turn start.
     * @param mixed $lastStarted Last turn start.
     * @return array<string, mixed> Conversation summary.
     */
    private function conversationSummary(
        string $conversationId,
        array $traces,
        int $turns,
        mixed $firstStarted,
        mixed $lastStarted,
    ): array {
        $statuses = [];
        $input = null;
        $output = null;
        $total = null;
        $cost = null;
        $currency = null;
        $mixedCurrencies = false;
        $agentClass = null;
        $userId = null;
        $userType = null;
        $lastEnded = null;

        foreach ($traces as $trace) {
            $status = $trace->get('status');

            if (is_string($status)) {
                $statuses[$status] = true;
            }

            $input = $this->addNullable($input, $trace->get('input_tokens'));
            $output = $this->addNullable($output, $trace->get('output_tokens'));
            $total = $this->addNullable($total, $trace->get('total_tokens'));

            $amount = $trace->get('estimated_cost');
            $rowCurrency = $trace->get('currency');

            if (is_numeric($amount)) {
                $cost ??= 0.0;

                $cost += (float)$amount;

                if (is_string($rowCurrency) && $rowCurrency !== '') {
                    if ($currency === null) {
                        $currency = $rowCurrency;
                    } elseif ($currency !== $rowCurrency) {
                        $mixedCurrencies = true;
                    }
                } else {
                    $mixedCurrencies = true;
                }
            }

            if (is_string($trace->get('agent_class')) && $trace->get('agent_class') !== '') {
                $agentClass = $trace->get('agent_class');
            }

            if (is_string($trace->get('user_id')) && $trace->get('user_id') !== '') {
                $userId = $trace->get('user_id');
                $userType = is_string($trace->get('user_type')) ? $trace->get('user_type') : null;
            }

            $ended = $trace->get('ended_at');

            if ($ended instanceof Chronos && (!$lastEnded instanceof Chronos || $ended->greaterThan($lastEnded))) {
                $lastEnded = $ended;
            }
        }

        return [
            'conversation_id' => $conversationId,
            'turn_count' => $turns,
            'status' => isset($statuses['running'])
                ? 'running'
                : (isset($statuses['failed']) ? 'failed' : 'successful'),
            'has_error' => isset($statuses['failed']),
            'agent_class' => $agentClass,
            'user' => [
                'id' => $userId,
                'type' => $userType,
            ],
            'input_tokens' => $input,
            'output_tokens' => $output,
            'total_tokens' => $total,
            'estimated_cost' => $mixedCurrencies || $cost === null
                ? null
                : number_format($cost, 8, '.', ''),
            'currency' => $mixedCurrencies ? null : $currency,
            'first_started_at' => $this->date($firstStarted),
            'last_started_at' => $this->date($lastStarted),
            'last_ended_at' => $this->date($lastEnded),
        ];
    }

    /**
     * Add a nullable token value to a nullable running total.
     *
     * @param int|null $total Running total.
     * @param mixed $value Column value.
     * @return int|null Updated total, or null when neither side has a value.
     */
    private function addNullable(?int $total, mixed $value): ?int
    {
        if (!is_int($value) && !is_numeric($value)) {
            return $total;
        }

        return ($total ?? 0) + (int)$value;
    }

    /**
     * Load the first agent span (root prompt) for each trace.
     *
     * @param list<string> $traceIds Trace identifiers.
     * @return array<string, array<string, mixed>> Root agent spans keyed by trace id.
     */
    private function rootAgentSpans(array $traceIds): array
    {
        if ($traceIds === []) {
            return [];
        }

        $rows = $this->spans->find()
            ->where(['trace_id IN' => $traceIds, 'type' => 'agent'])
            ->orderByAsc('sequence')
            ->all()
            ->toList();
        $roots = [];

        foreach ($rows as $span) {
            $traceId = (string)$span->get('trace_id');

            $roots[$traceId] ??= $this->spanDetail($span);
        }

        return $roots;
    }

    /**
     * Get conversation filter options.
     *
     * @return array<string, list<string>> Filter options.
     */
    private function conversationFilterOptions(): array
    {
        $limit = max(
            1,
            (int)Configure::read('AiObservability.dashboard.max_filter_options', 100),
        );

        return [
            'providers' => $this->traces->distinctConversationValues('provider', $limit),
            'models' => $this->traces->distinctConversationValues('model', $limit),
            'agents' => $this->traces->distinctConversationValues('agent_class', $limit),
            'features' => $this->traces->distinctConversationValues('feature', $limit),
        ];
    }

    /**
     * Get dashboard filter options.
     *
     * @return array<string, list<string>> Filter options.
     */
    private function filterOptions(): array
    {
        $limit = max(
            1,
            (int)Configure::read('AiObservability.dashboard.max_filter_options', 100),
        );

        return [
            'statuses' => $this->traces->distinctValues('status', $limit),
            'providers' => $this->traces->distinctValues('provider', $limit),
            'models' => $this->traces->distinctValues('model', $limit),
            'agents' => $this->traces->distinctValues('agent_class', $limit),
            'features' => $this->traces->distinctValues('feature', $limit),
            'span_types' => $this->spans->distinctValues('type', $limit),
        ];
    }

    /**
     * Summarize the given trace entity for list output.
     *
     * @param \Cake\Datasource\EntityInterface $trace Trace entity.
     * @param int $spansCount Span count.
     * @param int $toolCount Tool span count.
     * @param int $errorCount Error span count.
     * @return array<string, mixed> Trace summary.
     */
    private function traceSummary(
        EntityInterface $trace,
        int $spansCount,
        int $toolCount,
        int $errorCount,
    ): array {
        return [
            'id' => $trace->get('id'),
            'trace_id' => $trace->get('trace_id'),
            'name' => $trace->get('name'),
            'status' => $trace->get('status'),
            'provider' => $trace->get('provider'),
            'model' => $trace->get('model'),
            'agent_class' => $trace->get('agent_class'),
            'conversation_id' => $trace->get('conversation_id'),
            'user' => [
                'id' => $trace->get('user_id'),
                'type' => $trace->get('user_type'),
            ],
            'feature' => $trace->get('feature'),
            'input_tokens' => $trace->get('input_tokens'),
            'output_tokens' => $trace->get('output_tokens'),
            'total_tokens' => $trace->get('total_tokens'),
            'estimated_cost' => $trace->get('estimated_cost'),
            'currency' => $trace->get('currency'),
            'duration_ms' => $trace->get('duration_ms'),
            'started_at' => $this->date($trace->get('started_at')),
            'ended_at' => $this->date($trace->get('ended_at')),
            'span_count' => $spansCount,
            'tool_count' => $toolCount,
            'has_error' => $errorCount > 0,
        ];
    }

    /**
     * Detail the given span entity.
     *
     * @param \Cake\Datasource\EntityInterface $span Span entity.
     * @return array<string, mixed> Span detail.
     */
    private function spanDetail(EntityInterface $span): array
    {
        $metadata = $this->payload($span->get('metadata'));
        $currency = is_array($metadata)
            && is_array($metadata['pricing'] ?? null)
            && is_string($metadata['pricing']['currency'] ?? null)
                ? $metadata['pricing']['currency']
                : null;

        return [
            'id' => $span->get('id'),
            'span_id' => $span->get('span_id'),
            'parent_span_id' => $span->get('parent_span_id'),
            'type' => $span->get('type'),
            'name' => $span->get('name'),
            'status' => $span->get('status'),
            'provider' => $span->get('provider'),
            'model' => $span->get('model'),
            'sequence' => $span->get('sequence'),
            'started_at' => $this->date($span->get('started_at')),
            'ended_at' => $this->date($span->get('ended_at')),
            'duration_ms' => $span->get('duration_ms'),
            'input_tokens' => $span->get('input_tokens'),
            'output_tokens' => $span->get('output_tokens'),
            'cached_input_tokens' => $span->get('cached_input_tokens'),
            'cache_write_input_tokens' => $span->get('cache_write_input_tokens'),
            'reasoning_tokens' => $span->get('reasoning_tokens'),
            'total_tokens' => $span->get('total_tokens'),
            'estimated_cost' => $span->get('estimated_cost'),
            'currency' => $currency,
            'request' => $this->payload($span->get('request_payload'), 'request'),
            'response' => $this->payload($span->get('response_payload'), 'response'),
            'metadata' => $metadata,
            'error' => [
                'type' => $span->get('error_type'),
                'message' => $this->redactString($span->get('error_message')),
                'stack' => Configure::read('AiObservability.capture.stack_traces')
                    ? $this->redactString($span->get('error_stack'))
                    : null,
            ],
        ];
    }

    /**
     * Build the parent-child span tree for the given span details.
     *
     * @param list<array<string, mixed>> $spans Span details.
     * @return list<array<string, mixed>> Span tree.
     */
    private function spanTree(array $spans): array
    {
        /** @var array<string, array<string, mixed>> $byId */
        $byId = [];
        /** @var array<string, list<string>> $children */
        $children = [];
        /** @var list<string> $order */
        $order = [];

        foreach ($spans as $span) {
            $spanId = $span['span_id'] ?? null;

            if (! is_string($spanId) || isset($byId[$spanId])) {
                continue;
            }

            $byId[$spanId] = $span;
            $children[$spanId] = [];
            $order[] = $spanId;
        }

        $roots = [];

        foreach ($order as $spanId) {
            $parentId = $byId[$spanId]['parent_span_id'] ?? null;

            if (
                is_string($parentId)
                && $parentId !== $spanId
                && isset($byId[$parentId])
            ) {
                $children[$parentId][] = $spanId;
            } else {
                $roots[] = $spanId;
            }
        }

        /** @var array<string, true> $visited */
        $visited = [];
        $build = function (
            string $spanId,
            array $ancestors = [],
        ) use (
            &$build,
            &$visited,
            $byId,
            $children,
        ): ?array {
            if (isset($ancestors[$spanId])) {
                return null;
            }

            $visited[$spanId] = true;
            $ancestors[$spanId] = true;
            $span = $byId[$spanId];
            $span['children'] = array_values(array_filter(array_map(
                fn(string $childId): ?array => $build($childId, $ancestors),
                $children[$spanId],
            )));

            return $span;
        };

        $tree = array_values(array_filter(array_map(
            fn(string $spanId): ?array => $build($spanId),
            $roots,
        )));

        foreach ($order as $spanId) {
            if (! isset($visited[$spanId])) {
                $orphanedCycle = $build($spanId);

                if ($orphanedCycle !== null) {
                    $tree[] = $orphanedCycle;
                }
            }
        }

        return $tree;
    }

    /**
     * Redact and limit the given stored value.
     *
     * @param mixed $value Stored value.
     * @param string|null $root Payload root key.
     * @return array<array-key, mixed>|string|null Redacted value.
     */
    private function payload(mixed $value, ?string $root = null): array|string|null
    {
        if (! is_array($value) && ! is_string($value)) {
            return null;
        }

        $redacted = $root === null
            ? $this->redactor->redact($value)
            : $this->redactor->redact([$root => $value]);

        if ($root !== null) {
            $redacted = is_array($redacted)
                ? ($redacted[$root] ?? null)
                : null;
        }

        return is_array($redacted)
            ? $this->payloadLimiter->limit($redacted)
            : $redacted;
    }

    /**
     * Redact the given string value.
     *
     * @param mixed $value Raw value.
     * @return string|null Redacted string, or null when not a string.
     */
    private function redactString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $redacted = $this->redactor->redact($value);

        return is_string($redacted) ? $redacted : null;
    }

    /**
     * Format the given timestamp.
     *
     * @param mixed $value Raw value.
     * @return string|null ISO-8601 timestamp, or null when not a timestamp.
     */
    private function date(mixed $value): ?string
    {
        if ($value instanceof Chronos) {
            return $value->format('Y-m-d\TH:i:sP');
        }

        return null;
    }
}
