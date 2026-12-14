<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Controller;

use Cake\Core\Configure;
use Cake\Http\Response;
use Crustum\AiObservability\AiObservability;
use Crustum\AiObservability\Frontend\Assets;

/**
 * Dashboard shell: the Vue frontend owns every route below it.
 */
class DashboardController extends AiObservabilityController
{
    /**
     * Redirect the dashboard root to the overview screen.
     *
     * @return \Cake\Http\Response|null
     */
    public function home(): ?Response
    {
        return $this->redirect(['_name' => 'AiObservability.overview']);
    }

    /**
     * Serve the single-page application shell.
     *
     * @param string|null $traceId Trace identifier from the trace route.
     * @return \Cake\Http\Response|null
     */
    public function index(?string $traceId = null): ?Response
    {
        $basePath = $this->basePath();
        $assetFile = Assets::diskFile(Assets::JS);
        $assetVersion = is_file($assetFile)
            ? substr((string)hash_file('sha256', $assetFile), 0, 12)
            : 'missing';

        $this->set('aiObservabilityVariables', AiObservability::scriptVariables() + [
            'basePath' => '/' . $basePath,
            'recordingMode' => (string)Configure::read('AiObservability.recording_mode', 'sync'),
            'assetVersion' => $assetVersion,
            'initialTraceId' => $traceId ?? $this->request->getQuery('trace'),
        ]);
        $this->viewBuilder()->setLayout('ai_observability');

        return null;
    }
}
