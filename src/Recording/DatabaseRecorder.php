<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Recording;

use Cake\Chronos\Chronos;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;
use Cake\Routing\Router;
use Crustum\AiObservability\Context\TraceContext;
use Crustum\AiObservability\Contracts\CostCalculator;
use Crustum\AiObservability\Contracts\Recorder;
use Crustum\AiObservability\Data\EventRecorded;
use Crustum\AiObservability\Data\Money;
use Crustum\AiObservability\Data\SpanFinished;
use Crustum\AiObservability\Data\SpanStarted;
use Crustum\AiObservability\Data\ThrowableData;
use Crustum\AiObservability\Data\TokenUsage;
use Crustum\AiObservability\Data\TraceFinished;
use Crustum\AiObservability\Data\TraceStarted;
use Crustum\AiObservability\Enum\SpanType;
use Crustum\AiObservability\Model\Entity\Trace;
use Crustum\AiObservability\Model\Table\ObservatoryEventsTable;
use Crustum\AiObservability\Model\Table\SpansTable;
use Crustum\AiObservability\Model\Table\TracesTable;
use Crustum\AiObservability\Support\RequestIdentityResolver;
use Throwable;
use function collection;

/**
 * DatabaseRecorder
 *
 * Persists internal events to the observability tables.
 */
class DatabaseRecorder implements Recorder
{
    use LocatorAwareTrait;

    /**
     * @var \Crustum\AiObservability\Model\Table\TracesTable
     */
    private readonly TracesTable $traces;

    /**
     * @var \Crustum\AiObservability\Model\Table\SpansTable
     */
    private readonly SpansTable $spans;

    /**
     * @var \Crustum\AiObservability\Model\Table\ObservatoryEventsTable
     */
    private readonly ObservatoryEventsTable $events;

    /**
     * Constructor
     *
     * Tables resolve through the table locator under the plugin aliases, so
     * callers never wire table objects by hand. Override the locator with
     * `setTableLocator()` where the global one does not apply, such as tests.
     *
     * @param \Crustum\AiObservability\Context\TraceContext $context Trace context.
     * @param \Crustum\AiObservability\Contracts\CostCalculator $costCalculator Cost calculator.
     * @param \Crustum\AiObservability\Support\RequestIdentityResolver|null $identityResolver Identity resolver.
     */
    public function __construct(
        private readonly TraceContext $context,
        private readonly CostCalculator $costCalculator,
        private readonly ?RequestIdentityResolver $identityResolver = null,
    ) {
        $this->traces = $this->fetchTable('Crustum/AiObservability.Traces');
        $this->spans = $this->fetchTable('Crustum/AiObservability.Spans');
        $this->events = $this->fetchTable('Crustum/AiObservability.ObservatoryEvents');
    }

    /**
     * Persist the given event.
     *
     * @param object $event Internal event.
     * @return void
     */
    public function record(object $event): void
    {
        match (true) {
            $event instanceof TraceStarted => $this->startTrace($event),
            $event instanceof SpanStarted => $this->startSpan($event),
            $event instanceof SpanFinished => $this->finishSpan($event),
            $event instanceof EventRecorded => $this->recordEvent($event),
            $event instanceof TraceFinished => $this->finishTrace($event),
            default => null,
        };
    }

    /**
     * Persist a started trace.
     *
     * @param \Crustum\AiObservability\Data\TraceStarted $event Trace started event.
     * @return void
     */
    private function startTrace(TraceStarted $event): void
    {
        $capturedContext = $event->context;
        $capturedAttributes = $capturedContext['attributes'] ?? null;
        $contextAttributes = is_array($capturedAttributes)
            ? $capturedAttributes
            : $this->context->attributes();
        $contextAttributes = $this->resolveRequestIdentity($contextAttributes);

        $capturedTraceId = $capturedContext['parent_trace_id'] ?? null;
        $capturedSpanId = $capturedContext['parent_span_id'] ?? null;
        $propagatedTraceId = is_string($capturedTraceId)
            ? $capturedTraceId
            : $this->context->currentTraceId();
        $propagatedSpanId = is_string($capturedSpanId)
            ? $capturedSpanId
            : $this->context->currentSpanId();
        $this->context->start($event->traceId, $event->spanId);

        $trace = $this->traces->find()->where(['trace_id' => $event->traceId])->first()
            ?? $this->traces->newEmptyEntity();
        $trace = $this->traces->patchEntity($trace, [
            'trace_id' => $event->traceId,
            'root_span_id' => $event->spanId,
            'name' => $event->name,
            'operation' => $event->attributes['operation'] ?? null,
            'status' => 'running',
            'provider' => $event->attributes['provider'] ?? null,
            'model' => $event->attributes['model'] ?? null,
            'agent_class' => $event->attributes['agent_class'] ?? null,
            'conversation_id' => $this->conversationId($event->attributes['conversation_id'] ?? null),
            'user_id' => $this->nullableString($contextAttributes['user_id'] ?? null),
            'user_type' => $this->nullableString($contextAttributes['user_type'] ?? null),
            'feature' => $event->attributes['feature']
                ?? $contextAttributes['feature']
                ?? null,
            'started_at' => $event->startedAt,
            'metadata' => [
                ...$event->attributes,
                ...($propagatedTraceId === null || $propagatedTraceId === $event->traceId
                    ? []
                    : ['propagated_context' => [
                        'parent_trace_id' => $propagatedTraceId,
                        'parent_span_id' => $propagatedSpanId,
                    ]]),
            ],
            'tags' => $contextAttributes,
        ]);
        $this->traces->save($trace);
    }

    /**
     * Persist a started span.
     *
     * @param \Crustum\AiObservability\Data\SpanStarted $event Span started event.
     * @return void
     */
    private function startSpan(SpanStarted $event): void
    {
        $this->context->enterSpan($event->spanId);

        $span = $this->spans->find()->where([
            'trace_id' => $event->traceId,
            'span_id' => $event->spanId,
        ])->first() ?? $this->spans->newEmptyEntity();
        $span = $this->spans->patchEntity($span, [
            'trace_id' => $event->traceId,
            'span_id' => $event->spanId,
            'parent_span_id' => $event->parentSpanId,
            'type' => $event->type->value,
            'name' => $event->name,
            'status' => 'running',
            'provider' => $event->attributes['provider'] ?? null,
            'model' => $event->attributes['model'] ?? null,
            'sequence' => $span->isNew()
                ? $this->nextSequence($event->traceId)
                : $span->get('sequence'),
            'started_at' => $span->get('started_at') ?? $event->startedAt,
            'request_payload' => $event->request === [] ? null : $event->request,
            'metadata' => $event->attributes === [] ? null : $event->attributes,
        ]);
        $this->spans->save($span);
    }

    /**
     * Persist a finished span.
     *
     * @param \Crustum\AiObservability\Data\SpanFinished $event Span finished event.
     * @return void
     */
    private function finishSpan(SpanFinished $event): void
    {
        $span = $this->spans->find()
            ->where(['trace_id' => $event->traceId, 'span_id' => $event->spanId])
            ->first();

        if ($span === null && is_string($event->attributes['tool_name'] ?? null)) {
            $span = $this->spans->find()
                ->where(['trace_id' => $event->traceId])
                ->whereInList('type', [SpanType::Tool->value, SpanType::Mcp->value])
                ->where(['name' => $event->attributes['tool_name'], 'status' => 'running'])
                ->orderByDesc('sequence')
                ->first();
        }

        if ($span === null) {
            return;
        }

        $usage = $event->usage;
        $provider = $event->attributes['provider'] ?? $span->get('provider');
        $model = $event->attributes['model'] ?? $span->get('model');
        $startedAt = $span->get('started_at');
        $cost = $this->supportsUsageCost((string)$span->get('type'))
            && is_string($provider)
            && is_string($model)
            && $usage instanceof TokenUsage
                ? $this->costCalculator->calculate(
                    $provider,
                    $model,
                    $usage,
                    $startedAt instanceof Chronos ? $startedAt : null,
                )
                : null;
        $span = $this->spans->patchEntity($span, [
            'status' => $event->status->value,
            'provider' => $provider,
            'model' => $model,
            'ended_at' => $event->endedAt,
            'duration_ms' => $span->get('started_at') === null
                ? null
                : (int)round($this->elapsedMilliseconds($span->get('started_at'), $event->endedAt)),
            'input_tokens' => $usage?->input,
            'output_tokens' => $usage?->output,
            'cached_input_tokens' => $usage?->cachedInput,
            'cache_write_input_tokens' => $usage?->cacheWriteInput,
            'reasoning_tokens' => $usage?->reasoning,
            'total_tokens' => $usage?->total,
            'estimated_cost' => $cost?->amount,
            'response_payload' => $event->response === [] ? null : $event->response,
            'metadata' => [
                ...($span->get('metadata') ?? []),
                ...$event->attributes,
                ...($cost instanceof Money ? ['pricing' => [
                    'currency' => $cost->currency,
                    'catalog_version' => $cost->catalogVersion,
                    'effective_date' => $cost->effectiveDate,
                    'estimated' => true,
                    'tier' => $cost->tier,
                ]] : []),
            ],
            'error_type' => $event->error?->type,
            'error_message' => $event->error?->message,
            'error_stack' => $event->error?->stack,
        ]);
        $this->spans->save($span);

        $this->context->leaveSpan((string)$span->get('span_id'));
    }

    /**
     * Persist a finished trace.
     *
     * @param \Crustum\AiObservability\Data\TraceFinished $event Trace finished event.
     * @return void
     */
    private function finishTrace(TraceFinished $event): void
    {
        $trace = $this->traces->getByTraceId($event->traceId);

        if (!$trace instanceof Trace) {
            $this->context->clear($event->traceId);

            return;
        }

        $usageSpans = $this->usageSpans($trace);
        $cost = $this->aggregateCost(clone $usageSpans);

        $trace = $this->traces->patchEntity($trace, [
            'status' => $event->status->value,
            'provider' => $event->attributes['provider'] ?? $trace->get('provider'),
            'model' => $event->attributes['model'] ?? $trace->get('model'),
            'conversation_id' => $this->conversationId($event->attributes['conversation_id'] ?? null)
                ?? $trace->get('conversation_id'),
            'ended_at' => $event->endedAt,
            'duration_ms' => $trace->get('started_at') === null
                ? null
                : (int)round($this->elapsedMilliseconds($trace->get('started_at'), $event->endedAt)),
            'input_tokens' => $this->nullableSum(clone $usageSpans, 'input_tokens'),
            'output_tokens' => $this->nullableSum(clone $usageSpans, 'output_tokens'),
            'cached_input_tokens' => $this->nullableSum(clone $usageSpans, 'cached_input_tokens'),
            'cache_write_input_tokens' => $this->nullableSum(clone $usageSpans, 'cache_write_input_tokens'),
            'reasoning_tokens' => $this->nullableSum(clone $usageSpans, 'reasoning_tokens'),
            'total_tokens' => $this->nullableSum(clone $usageSpans, 'total_tokens'),
            'estimated_cost' => $cost['amount'],
            'currency' => $cost['currency'],
            'metadata' => [
                ...($trace->get('metadata') ?? []),
                ...$event->attributes,
                ...($cost['mixed_currencies'] ? ['cost_aggregation' => 'mixed_currencies'] : []),
                ...($event->error instanceof ThrowableData ? ['error' => [
                    'type' => $event->error->type,
                    'message' => $event->error->message,
                ]] : []),
            ],
        ]);
        $this->traces->save($trace);

        $this->context->clear($event->traceId);
    }

    /**
     * Persist a standalone recorded event.
     *
     * @param \Crustum\AiObservability\Data\EventRecorded $event Recorded event.
     * @return void
     */
    private function recordEvent(EventRecorded $event): void
    {
        $traceId = $event->traceId ?? $this->context->currentTraceId();

        if ($traceId === null || $this->traces->find()->where(['trace_id' => $traceId])->count() === 0) {
            return;
        }

        $observatoryEvent = $this->events->newEntity([
            'trace_id' => $traceId,
            'span_id' => $event->spanId ?? $this->context->currentSpanId(),
            'event_type' => $event->eventType,
            'occurred_at' => $event->occurredAt,
            'payload' => $this->normalize($event->payload),
        ]);
        $this->events->save($observatoryEvent);
    }

    /**
     * Get the next span sequence for the given trace.
     *
     * @param string $traceId Trace identifier.
     * @return int Next sequence number.
     */
    private function nextSequence(string $traceId): int
    {
        $sequences = $this->spans->find()
            ->select(['sequence'])
            ->where(['trace_id' => $traceId])
            ->all()
            ->extract('sequence')
            ->toList();

        return (count($sequences) > 0 ? max($sequences) : 0) + 1;
    }

    /**
     * Build the usage-bearing spans query for the given trace.
     *
     * @param \Crustum\AiObservability\Model\Entity\Trace $trace Trace entity.
     * @return \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> Usage spans query.
     */
    private function usageSpans(Trace $trace): SelectQuery
    {
        $query = $this->spans->find()->where(['trace_id' => $trace->get('trace_id')]);

        if ($trace->get('agent_class') !== null) {
            return $query->where(['type' => SpanType::Model->value]);
        }

        return $query->where(fn($exp): object => $exp->or([
            'input_tokens IS NOT' => null,
            'output_tokens IS NOT' => null,
            'cached_input_tokens IS NOT' => null,
            'cache_write_input_tokens IS NOT' => null,
            'reasoning_tokens IS NOT' => null,
            'total_tokens IS NOT' => null,
        ]));
    }

    /**
     * Check whether the given span type supports usage costing.
     *
     * @param string $type Span type value.
     * @return bool True when usage costing applies.
     */
    private function supportsUsageCost(string $type): bool
    {
        return in_array($type, [
            SpanType::Model->value,
            SpanType::Embedding->value,
            SpanType::Rerank->value,
            SpanType::Image->value,
            SpanType::Audio->value,
            SpanType::Transcription->value,
        ], true);
    }

    /**
     * Fill missing user identity from the current HTTP request.
     *
     * Explicit context (`withContext(['user' => ...])`) always wins; when it
     * is absent, the request identity is read without depending on any
     * authentication package. Consoles have no request and record no user.
     *
     * @param array<string, mixed> $attributes Context attributes.
     * @return array<string, mixed> Attributes with identity filled in.
     */
    private function resolveRequestIdentity(array $attributes): array
    {
        if (($attributes['user_id'] ?? null) !== null && $attributes['user_id'] !== '') {
            return $attributes;
        }

        try {
            $identity = Router::getRequest()?->getAttribute('identity');
        } catch (Throwable) {
            return $attributes;
        }

        if ($identity === null) {
            return $attributes;
        }

        $resolved = ($this->identityResolver ?? new RequestIdentityResolver())->resolve($identity);

        foreach (['user_id', 'user_type'] as $key) {
            if (($attributes[$key] ?? null) === null || $attributes[$key] === '') {
                if ($resolved[$key] !== null) {
                    $attributes[$key] = $resolved[$key];
                }
            }
        }

        return $attributes;
    }

    /**
     * Cast the given value to a nullable conversation identifier.
     *
     * @param mixed $value Raw value.
     * @return string|null Conversation identifier, or null when missing.
     */
    private function conversationId(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    /**
     * Cast the given value to a nullable string.
     *
     * @param mixed $value Raw value.
     * @return string|null String value, or null when not scalar.
     */
    private function nullableString(mixed $value): ?string
    {
        return is_string($value) || is_int($value)
            ? (string)$value
            : null;
    }

    /**
     * Sum the given column over the given query, ignoring nulls.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> $query Spans query.
     * @param string $column Column name.
     * @return int|null Column sum, or null when no values exist.
     */
    private function nullableSum(SelectQuery $query, string $column): ?int
    {
        $values = array_filter(
            $query->select([$column])->all()->extract($column)->toList(),
            fn(mixed $value): bool => $value !== null,
        );

        if ($values === []) {
            return null;
        }

        return array_sum($values);
    }

    /**
     * Aggregate estimated cost over the given spans query.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> $query Spans query.
     * @return array{amount: string|null, currency: string|null, mixed_currencies: bool} Aggregated cost.
     */
    private function aggregateCost(SelectQuery $query): array
    {
        if ((clone $query)->count() === 0 || (clone $query)->whereNotNull('estimated_cost')->count() === 0) {
            return [
                'amount' => null,
                'currency' => null,
                'mixed_currencies' => false,
            ];
        }

        $spans = $query->select(['estimated_cost', 'metadata'])->all()->toList();

        /** @var list<string> $currencies */
        $currencies = [];

        foreach ($spans as $span) {
            $metadata = $span->get('metadata');
            $currency = is_array($metadata) ? ($metadata['pricing']['currency'] ?? null) : null;

            if (is_string($currency) && ! in_array($currency, $currencies, true)) {
                $currencies[] = $currency;
            }
        }

        if (count($currencies) !== 1) {
            return [
                'amount' => null,
                'currency' => null,
                'mixed_currencies' => count($currencies) > 1,
            ];
        }

        return [
            'amount' => number_format(
                collection($spans)->sumOf(fn(EntityInterface $span): float => (float)$span->get('estimated_cost')),
                8,
                '.',
                '',
            ),
            'currency' => $currencies[0],
            'mixed_currencies' => false,
        ];
    }

    /**
     * Normalize the given payload through JSON encoding.
     *
     * @param array<string, mixed> $payload Payload to normalize.
     * @return array<string, mixed> Normalized payload.
     */
    private function normalize(array $payload): array
    {
        $normalized = json_decode(
            json_encode(
                $payload,
                JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE,
            ),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        return is_array($normalized) ? $normalized : [];
    }

    /**
     * Measure the absolute elapsed milliseconds between two timestamps.
     *
     * @param \Cake\Chronos\Chronos $start Start timestamp.
     * @param \Cake\Chronos\Chronos $end End timestamp.
     * @return float Elapsed milliseconds.
     */
    private function elapsedMilliseconds(Chronos $start, Chronos $end): float
    {
        return abs(
            ((float)$end->format('U.u') - (float)$start->format('U.u')) * 1000,
        );
    }
}
