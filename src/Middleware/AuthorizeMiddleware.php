<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Middleware;

use Cake\Http\Response;
use Crustum\AiObservability\Service\AiObservabilityService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * AuthorizeMiddleware
 *
 * Denies dashboard access with 403 unless the observability service authorizes
 * the request through the host-configured callback.
 */
final readonly class AuthorizeMiddleware implements MiddlewareInterface
{
    /**
     * Constructor
     *
     * @param \Crustum\AiObservability\Service\AiObservabilityService|null $service Observability service, or null to build from configuration.
     */
    public function __construct(
        private ?AiObservabilityService $service = null,
    ) {
    }

    /**
     * Authorize the dashboard request or respond with 403.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request Server request.
     * @param \Psr\Http\Server\RequestHandlerInterface $handler Request handler.
     * @return \Psr\Http\Message\ResponseInterface Response.
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $service = $this->service ?? AiObservabilityService::fromConfigure();

        if (! $service->isAuthorized($request)) {
            return new Response()
                ->withStatus(403)
                ->withType('application/json')
                ->withStringBody((string)json_encode(['message' => 'Forbidden.']));
        }

        return $handler->handle($request);
    }
}
