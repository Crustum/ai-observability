<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Test\Support;

use Cake\Chronos\Chronos;
use Cake\Queue\Job\Message;
use Crustum\AiObservability\Context\TraceContext;
use Crustum\AiObservability\Contracts\Recorder;
use Crustum\AiObservability\Data\SpanFinished;
use Crustum\AiObservability\Data\SpanStarted;
use Crustum\AiObservability\Data\TraceFinished;
use Crustum\AiObservability\Data\TraceStarted;
use Crustum\AiObservability\Enum\SpanStatus;
use Crustum\AiObservability\Enum\SpanType;
use Crustum\AiObservability\Enum\TraceStatus;
use Crustum\AiObservability\Queue\Middleware\PropagateAiTraceContextMiddleware;
use Crustum\Queue\Job\ConfigurableInterface;
use Crustum\Queue\Job\MiddlewareJob;

/**
 * ContextProbeJob
 *
 * Test-only job proving queue context propagation through the real Crustum
 * middleware pipeline. Observes the trace context visible during execution
 * and optionally records a trace with it.
 */
final class ContextProbeJob extends MiddlewareJob implements ConfigurableInterface
{
    /**
     * @var \Crustum\AiObservability\Context\TraceContext|null
     */
    public static ?TraceContext $context = null;

    /**
     * @var array<string, mixed>|null
     */
    public static ?array $observed = null;

    /**
     * @var \Crustum\AiObservability\Contracts\Recorder|null
     */
    public static ?Recorder $recorder = null;

    /**
     * Reset the static test wiring.
     *
     * @return void
     */
    public static function reset(): void
    {
        self::$context = null;
        self::$observed = null;
        self::$recorder = null;
    }

    /**
     * @inheritDoc
     */
    public static function getQueueConfig(): array
    {
        return [
            'queue' => 'default',
            'config' => 'default',
            'maxAttempts' => 1,
            'retryDelay' => 0,
        ];
    }

    /**
     * @inheritDoc
     */
    public function middleware(Message $message): array
    {
        if (!self::$context instanceof TraceContext) {
            return [];
        }

        return [new PropagateAiTraceContextMiddleware(self::$context)];
    }

    /**
     * @inheritDoc
     */
    protected function doExecute(Message $message): ?string
    {
        self::$observed = self::$context?->snapshot();

        $traceId = $message->getArgument('trace_id');
        $spanId = $message->getArgument('span_id');

        if (is_string($traceId) && is_string($spanId) && self::$recorder instanceof Recorder) {
            $now = Chronos::now();
            self::$recorder->record(new TraceStarted($traceId, $spanId, 'Queued probe trace', $now));
            self::$recorder->record(new SpanStarted(
                $traceId,
                $spanId,
                null,
                SpanType::Agent,
                'Queued probe agent',
                $now,
            ));
            self::$recorder->record(new SpanFinished(
                $traceId,
                $spanId,
                $now->addSeconds(1),
                SpanStatus::Successful,
            ));
            self::$recorder->record(new TraceFinished($traceId, $now->addSeconds(1), TraceStatus::Successful));
        }

        return null;
    }
}
