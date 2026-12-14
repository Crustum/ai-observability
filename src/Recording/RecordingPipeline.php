<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Recording;

use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;
use Crustum\AiObservability\Context\TraceContext;
use Crustum\AiObservability\Contracts\Recorder;
use Crustum\AiObservability\Contracts\Redactor;
use Crustum\AiObservability\Data\EventRecorded;
use Crustum\AiObservability\Data\SpanFinished;
use Crustum\AiObservability\Data\SpanStarted;
use Crustum\AiObservability\Data\ThrowableData;
use Crustum\AiObservability\Data\TraceFinished;
use Crustum\AiObservability\Data\TraceStarted;
use Crustum\AiObservability\Enum\SpanType;
use Crustum\AiObservability\Support\PayloadLimiter;

/**
 * RecordingPipeline
 *
 * Applies capture toggles, redaction, and limits before persistence.
 */
class RecordingPipeline implements Recorder
{
    /**
     * Constructor
     *
     * @param \Crustum\AiObservability\Recording\PersistenceRecorder $recorder Persisting recorder.
     * @param \Crustum\AiObservability\Contracts\Redactor $redactor Payload redactor.
     * @param \Crustum\AiObservability\Support\PayloadLimiter $limiter Payload limiter.
     * @param \Crustum\AiObservability\Context\TraceContext $context Trace context.
     */
    public function __construct(
        private readonly PersistenceRecorder $recorder,
        private readonly Redactor $redactor,
        private readonly PayloadLimiter $limiter,
        private readonly TraceContext $context,
    ) {
    }

    /**
     * Process and record the given event.
     *
     * @param object $event Recorded event.
     * @return void
     */
    public function record(object $event): void
    {
        if ($event instanceof TraceStarted) {
            $processed = $this->traceStarted($event);
            $this->context->start($event->traceId, $event->spanId);
            $this->recorder->record($processed);

            return;
        }

        if ($event instanceof SpanStarted) {
            $this->context->enterSpan($event->spanId);
            $this->recorder->record($this->spanStarted($event));

            return;
        }

        if ($event instanceof SpanFinished) {
            try {
                $this->recorder->record($this->spanFinished($event));
            } finally {
                $this->context->leaveSpan($event->spanId);
            }

            return;
        }

        if ($event instanceof TraceFinished) {
            try {
                $this->recorder->record($this->traceFinished($event));
            } finally {
                $this->context->clear($event->traceId);
            }

            return;
        }

        if ($event instanceof EventRecorded) {
            $this->recorder->record(new EventRecorded(
                $event->traceId ?? $this->context->currentTraceId(),
                $event->spanId ?? $this->context->currentSpanId(),
                $event->eventType,
                $event->occurredAt,
                $this->process('event', $event->payload),
            ));

            return;
        }

        $this->recorder->record($event);
    }

    /**
     * Process a started trace.
     *
     * @param \Crustum\AiObservability\Data\TraceStarted $event Trace started event.
     * @return \Crustum\AiObservability\Data\TraceStarted Processed event.
     */
    private function traceStarted(TraceStarted $event): TraceStarted
    {
        $snapshot = $this->context->snapshot();
        $spanStack = $snapshot['span_stack'];
        $attributes = $snapshot['attributes'];

        return new TraceStarted(
            $event->traceId,
            $event->spanId,
            $event->name,
            $event->startedAt,
            $this->process('metadata', $event->attributes),
            [
                'parent_trace_id' => is_string($snapshot['trace_id'])
                    ? $snapshot['trace_id']
                    : null,
                'parent_span_id' => $spanStack === [] ? null : $spanStack[array_key_last($spanStack)],
                'attributes' => $this->process(
                    'tags',
                    $this->normalizeContextAttributes($attributes),
                ),
            ],
        );
    }

    /**
     * Process a finished trace.
     *
     * @param \Crustum\AiObservability\Data\TraceFinished $event Trace finished event.
     * @return \Crustum\AiObservability\Data\TraceFinished Processed event.
     */
    private function traceFinished(TraceFinished $event): TraceFinished
    {
        return new TraceFinished(
            $event->traceId,
            $event->endedAt,
            $event->status,
            $this->error($event->error),
            $this->process('metadata', $event->attributes),
        );
    }

    /**
     * Process a started span.
     *
     * @param \Crustum\AiObservability\Data\SpanStarted $event Span started event.
     * @return \Crustum\AiObservability\Data\SpanStarted Processed event.
     */
    private function spanStarted(SpanStarted $event): SpanStarted
    {
        $request = $event->request;

        if (! Configure::read('AiObservability.capture.prompts', true)) {
            unset($request['prompt'], $request['text'], $request['inputs'], $request['query'], $request['documents']);
        }

        if (
            in_array($event->type, [SpanType::Tool, SpanType::Mcp], true)
            && ! Configure::read('AiObservability.capture.tool_arguments', true)
        ) {
            unset($request['arguments']);
        }

        return new SpanStarted(
            $event->traceId,
            $event->spanId,
            $event->parentSpanId,
            $event->type,
            $event->name,
            $event->startedAt,
            $this->process('request', $request),
            $this->process('metadata', $event->attributes),
        );
    }

    /**
     * Process a finished span.
     *
     * @param \Crustum\AiObservability\Data\SpanFinished $event Span finished event.
     * @return \Crustum\AiObservability\Data\SpanFinished Processed event.
     */
    private function spanFinished(SpanFinished $event): SpanFinished
    {
        $response = $event->response;

        if (! Configure::read('AiObservability.capture.responses', true)) {
            unset($response['text'], $response['answers']);
        }

        if (
            isset($response['result'])
            && ! Configure::read('AiObservability.capture.tool_results', true)
        ) {
            unset($response['result']);
        }

        if (! Configure::read('AiObservability.capture.tool_arguments', true)) {
            $response = $this->withoutToolArguments($response);
        }

        return new SpanFinished(
            $event->traceId,
            $event->spanId,
            $event->endedAt,
            $event->status,
            $this->process('response', $response),
            $event->usage,
            $this->error($event->error),
            $this->process('metadata', $event->attributes),
        );
    }

    /**
     * Strip tool arguments from the given response.
     *
     * @param array<string, mixed> $response Response payload.
     * @return array<string, mixed> Response without tool arguments.
     */
    private function withoutToolArguments(array $response): array
    {
        $toolCalls = $response['tool_calls'] ?? null;

        if (! is_array($toolCalls)) {
            return $response;
        }

        foreach ($toolCalls as $index => $toolCall) {
            if (is_array($toolCall)) {
                unset($toolCall['arguments']);
                $toolCalls[$index] = $toolCall;
            }
        }

        $response['tool_calls'] = $toolCalls;

        return $response;
    }

    /**
     * Process failure data.
     *
     * @param \Crustum\AiObservability\Data\ThrowableData|null $error Failure data.
     * @return \Crustum\AiObservability\Data\ThrowableData|null Processed failure data.
     */
    private function error(?ThrowableData $error): ?ThrowableData
    {
        if (!$error instanceof ThrowableData) {
            return null;
        }

        $processed = $this->process('error', [
            'type' => $error->type,
            'message' => $error->message,
            'stack' => Configure::read('AiObservability.capture.stack_traces', false)
                ? $error->stack
                : null,
        ]);

        if (($processed['_truncated'] ?? false) === true) {
            return new ThrowableData(
                $error->type,
                'Error details were truncated before storage.',
            );
        }

        return new ThrowableData(
            is_string($processed['type'] ?? null) ? $processed['type'] : $error->type,
            is_string($processed['message'] ?? null)
                ? $processed['message']
                : '[REDACTED]',
            is_string($processed['stack'] ?? null) ? $processed['stack'] : null,
        );
    }

    /**
     * Normalize the user identity attribute.
     *
     * @param array<string, mixed> $attributes Context attributes.
     * @return array<string, mixed> Normalized attributes.
     */
    private function normalizeContextAttributes(array $attributes): array
    {
        $value = $attributes['user'] ?? null;

        if ($value instanceof EntityInterface) {
            $key = $this->entityKey($value);

            if ($key !== null) {
                $attributes['user_id'] = $key;
            }

            $attributes['user_type'] = $value->getSource();
            unset($attributes['user']);
        } elseif (is_string($value) || is_int($value)) {
            $attributes['user_id'] = (string)$value;
            unset($attributes['user']);
        } elseif (is_array($value)) {
            $id = $value['id'] ?? null;
            $type = $value['type'] ?? null;

            if (is_string($id) || is_int($id)) {
                $attributes['user_id'] = (string)$id;
            }

            if (is_string($type)) {
                $attributes['user_type'] = $type;
            }

            unset($attributes['user']);
        }

        return $attributes;
    }

    /**
     * Resolve the primary key value of the given entity.
     *
     * @param \Cake\Datasource\EntityInterface $entity Context entity.
     * @return string|null Primary key value, or null when composite or missing.
     */
    private function entityKey(EntityInterface $entity): ?string
    {
        $primaryKey = (array)TableRegistry::getTableLocator()
            ->get($entity->getSource())
            ->getPrimaryKey();

        if (count($primaryKey) !== 1) {
            return null;
        }

        $key = $entity->get($primaryKey[0]);

        return is_string($key) || is_int($key) ? (string)$key : null;
    }

    /**
     * Redact and limit the given payload under the given root.
     *
     * @param string $root Payload root key.
     * @param array<string, mixed> $payload Payload to process.
     * @return array<string, mixed> Processed payload.
     */
    private function process(string $root, array $payload): array
    {
        $normalized = $this->limiter->normalize([$root => $payload]);
        $wrapped = $this->redactor->redact($normalized);

        if (! is_array($wrapped)) {
            return [];
        }

        $processed = is_array($wrapped[$root] ?? null) ? $wrapped[$root] : [];

        return $this->limiter->limit($processed);
    }
}
