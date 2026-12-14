<?php
declare(strict_types=1);

use Cake\Core\Configure;
use Cake\Routing\RouteBuilder;
use Crustum\AiObservability\Middleware\AuthorizeMiddleware;

/**
 * AiObservability plugin routes.
 *
 * The dashboard path follows `AiObservability.ui.path` (default
 * `ai-observability`): the JSON API lives under `/api`, and every other GET
 * path serves the SPA shell. Authentication belongs to the host application
 * through its own `Application::middleware()` queue, which already runs before
 * these routes; the plugin contributes only the final authorization check
 * inside that scope via its authorize callback.
 *
 * @var \Cake\Routing\RouteBuilder $routes
 */
$uiPath = Configure::read('AiObservability.ui.path', 'ai-observability');
$uiPath = is_string($uiPath) && trim($uiPath, '/') !== '' ? trim($uiPath, '/') : 'ai-observability';

$routes->plugin(
    'Crustum/AiObservability',
    ['path' => '/' . $uiPath],
    function (RouteBuilder $builder): void {
        $builder->registerMiddleware(AuthorizeMiddleware::class, new AuthorizeMiddleware());
        $builder->applyMiddleware(AuthorizeMiddleware::class);

        $builder->scope('/api', function (RouteBuilder $api): void {
            $api->get('/traces', ['controller' => 'Traces', 'action' => 'index']);
            $api->get('/traces/{traceId}', ['controller' => 'Traces', 'action' => 'show'])
                ->setPass(['traceId']);
            $api->get('/conversations', ['controller' => 'Conversations', 'action' => 'index']);
            $api->get('/conversations/{conversationId}', ['controller' => 'Conversations', 'action' => 'show'])
                ->setPass(['conversationId']);
            $api->get('/overview', ['controller' => 'Overview', 'action' => 'index']);
        });

        $builder->get('/', ['controller' => 'Dashboard', 'action' => 'home'], 'AiObservability.home');
        $builder->get('/overview', ['controller' => 'Dashboard', 'action' => 'index'], 'AiObservability.overview');
        $builder->get('/traces', ['controller' => 'Dashboard', 'action' => 'index'], 'AiObservability.traces');
        $builder->get('/traces/{traceId}', ['controller' => 'Dashboard', 'action' => 'index'], 'AiObservability.trace')
            ->setPass(['traceId']);
        $builder->get('/conversations', ['controller' => 'Dashboard', 'action' => 'index'], 'AiObservability.conversations');
        $builder->get('/conversations/{conversationId}', ['controller' => 'Dashboard', 'action' => 'index'], 'AiObservability.conversation');
    }
);
