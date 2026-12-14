<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Job;

use Cake\Core\Configure;
use Cake\Core\ContainerInterface;
use Cake\Log\Log;
use Cake\Queue\Job\JobInterface;
use Cake\Queue\Job\Message;
use Crustum\AiObservability\Context\TraceContext;
use Crustum\AiObservability\Contracts\Recorder;
use Crustum\AiObservability\Pricing\ConfigCostCalculator;
use Crustum\AiObservability\Recording\DatabaseRecorder;
use Crustum\AiObservability\Recording\InternalEventSerializer;
use Crustum\AiObservability\Redaction\DefaultRedactor;
use Crustum\AiObservability\Redaction\RedactionManager;
use Crustum\AiObservability\Sampling\ConfigSampler;
use Crustum\AiObservability\Sampling\SamplingRecorder;
use Crustum\AiObservability\Support\PayloadLimiter;
use Crustum\Queue\ContainerRegistry;
use Crustum\Queue\Job\ConfigurableInterface;
use Crustum\Queue\Job\DispatchableTrait;
use Throwable;

/**
 * PersistRecordedEventsJob
 *
 * Persists a batch of serialized recorded events from the queue.
 */
final class PersistRecordedEventsJob implements ConfigurableInterface, JobInterface
{
    use DispatchableTrait;

    /**
     * @var list<array<string, mixed>>
     */
    public array $events = [];

    /**
     * @var string Encoded event batch.
     */
    public string $encodedEvents;

    /**
     * Constructor
     *
     * Workers build the job with no arguments and read payloads from the
     * queue message, so the batch defaults to empty.
     *
     * @param list<array<string, mixed>> $events Serialized event payloads.
     */
    public function __construct(array $events = [])
    {
        $json = json_encode(
            $events,
            JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE,
        );
        $compressed = function_exists('gzencode')
            ? gzencode($json, 6)
            : false;
        $this->encodedEvents = $compressed === false
            ? 'json:' . base64_encode($json)
            : 'gzip:' . base64_encode($compressed);
    }

    /**
     * Get the queue configuration for the job.
     *
     * @return array<string, mixed> Queue configuration.
     */
    public static function getQueueConfig(): array
    {
        return [
            'queue' => 'default',
            'config' => 'default',
            'maxAttempts' => 3,
            'retryDelay' => 60,
        ];
    }

    /**
     * Get the encoded batch size with overhead.
     *
     * @return int Batch size in bytes.
     */
    public function payloadBytes(): int
    {
        return strlen($this->encodedEvents) + 2_000;
    }

    /**
     * Decode the event batch payloads.
     *
     * @return list<array<string, mixed>> Event payloads.
     */
    public function payloads(): array
    {
        if ($this->events !== []) {
            return $this->events;
        }

        $separator = strpos($this->encodedEvents, ':');

        if ($separator === false) {
            return [];
        }

        $encoding = substr($this->encodedEvents, 0, $separator);
        $decoded = base64_decode(
            substr($this->encodedEvents, $separator + 1),
            true,
        );

        if ($decoded === false) {
            return [];
        }

        if ($encoding === 'gzip') {
            $decoded = function_exists('gzdecode') ? gzdecode($decoded) : false;
        }

        if (! is_string($decoded)) {
            return [];
        }

        $payloads = json_decode($decoded, true);

        if (! is_array($payloads) || ! array_is_list($payloads)) {
            return [];
        }

        $normalized = [];

        foreach ($payloads as $payload) {
            $event = $this->stringKeyedArray($payload);

            if ($event !== null) {
                $normalized[] = $event;
            }
        }

        return $normalized;
    }

    /**
     * Execute the job from a queue message.
     *
     * @param \Cake\Queue\Job\Message $message Job message.
     * @return string|null Job result.
     */
    public function execute(Message $message): ?string
    {
        $context = $this->sharedContext();
        $before = $context->snapshot();
        $snapshot = $message->getArgument(TraceContext::CONTEXT_KEY);

        if (is_array($snapshot) && $snapshot !== []) {
            $context->restore($snapshot);
        }

        try {
            $recorder = new SamplingRecorder(
                new DatabaseRecorder($context, new ConfigCostCalculator()),
                new ConfigSampler(),
            );
            $raw = $message->getArgument('payloads', []);
            $payloads = [];

            if (is_array($raw)) {
                foreach ($raw as $item) {
                    $normalized = $this->stringKeyedArray($item);

                    if ($normalized !== null) {
                        $payloads[] = $normalized;
                    }
                }
            }

            $this->run(new InternalEventSerializer(), $recorder, $payloads);
        } finally {
            $context->restore($before);
        }

        return null;
    }

    /**
     * Resolve the shared trace context from the application container.
     *
     * Falls back to a context built from configuration when the container
     * holds no shared instance, so workers without the plugin service wiring
     * still record.
     *
     * @return \Crustum\AiObservability\Context\TraceContext Shared trace context.
     */
    private function sharedContext(): TraceContext
    {
        $container = ContainerRegistry::getInstance();

        if ($container instanceof ContainerInterface && $container->has(TraceContext::class)) {
            $context = $container->get(TraceContext::class);

            if ($context instanceof TraceContext) {
                return $context;
            }
        }

        /** @var list<string> $keys */
        $keys = Configure::read('AiObservability.redaction.keys', []);
        /** @var list<string> $paths */
        $paths = Configure::read('AiObservability.redaction.paths', []);

        return new TraceContext(
            new RedactionManager(new DefaultRedactor(
                $keys,
                $paths,
                (string)Configure::read('AiObservability.redaction.replacement', '[REDACTED]'),
            )),
            new PayloadLimiter((int)Configure::read('AiObservability.payloads.max_bytes', 100_000)),
        );
    }

    /**
     * Persist the given event payloads.
     *
     * @param \Crustum\AiObservability\Recording\InternalEventSerializer $serializer Event serializer.
     * @param \Crustum\AiObservability\Contracts\Recorder $recorder Sampling recorder.
     * @param list<array<string, mixed>>|null $payloads Event payloads, or null for the encoded batch.
     * @return void
     */
    public function run(
        InternalEventSerializer $serializer,
        Recorder $recorder,
        ?array $payloads = null,
    ): void {
        foreach ($payloads ?? $this->payloads() as $payload) {
            try {
                $event = $serializer->unserialize($payload);
            } catch (Throwable $throwable) {
                $this->debug(
                    'AI Observability ignored a malformed queued event.',
                    $throwable,
                    $payload['type'] ?? null,
                );

                continue;
            }

            if ($event === null) {
                continue;
            }

            try {
                $recorder->record($event);
            } catch (Throwable $throwable) {
                $this->debug(
                    'AI Observability failed to persist a queued event.',
                    $throwable,
                    $payload['type'] ?? null,
                );

                throw $throwable;
            }
        }
    }

    /**
     * Log the given exhausted batch failure.
     *
     * @param \Throwable|null $throwable Batch failure, or null when unknown.
     * @return void
     */
    public function failed(?Throwable $throwable): void
    {
        if ($throwable instanceof Throwable) {
            $this->debug(
                'AI Observability exhausted retries for a queued event batch.',
                $throwable,
            );
        }
    }

    /**
     * Log a debug message when debugging is enabled.
     *
     * @param string $message Log message.
     * @param \Throwable $throwable Logged exception.
     * @param mixed $eventType Event type name.
     * @return void
     */
    private function debug(
        string $message,
        Throwable $throwable,
        mixed $eventType = null,
    ): void {
        Log::debug($message, [
            'event_type' => $eventType,
            'exception' => $throwable,
        ]);
    }

    /**
     * Normalize the given value to a string-keyed array.
     *
     * @param mixed $value Raw value.
     * @return array<string, mixed>|null String-keyed array, or null when invalid.
     */
    private function stringKeyedArray(mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }

        $normalized = [];

        foreach ($value as $key => $item) {
            if (! is_string($key)) {
                return null;
            }

            $normalized[$key] = $item;
        }

        return $normalized;
    }
}
