<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Controller;

use Cake\Controller\Controller;
use Cake\Core\Configure;
use Cake\Http\Response;
use Crustum\AiObservability\Redaction\DefaultRedactor;
use Crustum\AiObservability\Redaction\RedactionManager;
use Crustum\AiObservability\Repositories\DatabaseTraceQueryRepository;
use Crustum\AiObservability\Support\PayloadLimiter;

/**
 * Dashboard controllers share one wiring point.
 *
 * Actions compose their query repository here from the table locator and the
 * plugin configuration.
 */
abstract class AiObservabilityController extends Controller
{
    /**
     * Trace queries for the dashboard API.
     *
     * @return \Crustum\AiObservability\Repositories\DatabaseTraceQueryRepository Query repository.
     */
    protected function queryRepository(): DatabaseTraceQueryRepository
    {
        /** @var list<string> $keys */
        $keys = Configure::read('AiObservability.redaction.keys', []);
        /** @var list<string> $paths */
        $paths = Configure::read('AiObservability.redaction.paths', []);
        $redactor = new RedactionManager(new DefaultRedactor(
            $keys,
            $paths,
            (string)Configure::read('AiObservability.redaction.replacement', '[REDACTED]'),
        ));
        $locator = $this->getTableLocator();
        $traces = $locator->get('Crustum/AiObservability.Traces');
        $spans = $locator->get('Crustum/AiObservability.Spans');
        $events = $locator->get('Crustum/AiObservability.ObservatoryEvents');

        return new DatabaseTraceQueryRepository(
            $redactor,
            new PayloadLimiter((int)Configure::read('AiObservability.payloads.max_bytes', 100_000)),
            $traces,
            $spans,
            $events,
        );
    }

    /**
     * Render a JSON payload.
     *
     * The payload goes on the wire exactly as given — no envelope — matching
     * the dashboard client contract. It is also exposed as the `data` view
     * variable for tests.
     *
     * @param array<string, mixed> $payload Response payload.
     * @param int $status Response status.
     * @return \Cake\Http\Response
     */
    protected function json(array $payload, int $status = 200): Response
    {
        $this->autoRender = false;
        $this->set('data', $payload);

        return $this->response
            ->withStatus($status)
            ->withType('application/json')
            ->withStringBody((string)json_encode($payload));
    }

    /**
     * Render a validation failure.
     *
     * @param array<string, mixed> $errors Validation errors.
     * @return \Cake\Http\Response
     */
    protected function invalid(array $errors): Response
    {
        return $this->json(['message' => 'The given data was invalid.', 'errors' => $errors], 422);
    }

    /**
     * Dashboard base path without slashes.
     *
     * @return string
     */
    protected function basePath(): string
    {
        $path = Configure::read('AiObservability.ui.path', 'ai-observability');

        return trim(is_string($path) && $path !== '' ? $path : 'ai-observability', '/');
    }
}
