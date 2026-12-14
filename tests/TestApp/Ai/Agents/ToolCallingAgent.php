<?php
declare(strict_types=1);

namespace TestApp\Ai\Agents;

use Crustum\Ai\Contracts\Agent;
use Crustum\Ai\Contracts\HasTools;
use Crustum\Ai\Trait\PromptableTrait;
use TestApp\Ai\Tools\CreateTicketTool;
use TestApp\Ai\Tools\GetWeatherTool;
use TestApp\Ai\Tools\SearchOrdersTool;

/**
 * Tool-calling agent fixture.
 */
final class ToolCallingAgent implements Agent, HasTools
{
    use PromptableTrait;

    /**
     * Describe the agent behavior.
     *
     * @return string
     */
    public function instructions(): string
    {
        return 'Use the available tools when they can answer the request.';
    }

    /**
     * List the exposed tools.
     *
     * @return iterable
     */
    public function tools(): iterable
    {
        return [
            new GetWeatherTool(),
            new SearchOrdersTool(),
            new CreateTicketTool(),
        ];
    }
}
