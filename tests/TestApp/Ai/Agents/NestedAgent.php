<?php
declare(strict_types=1);

namespace TestApp\Ai\Agents;

use Crustum\Ai\Contracts\Agent;
use Crustum\Ai\Contracts\HasTools;
use Crustum\Ai\Trait\PromptableTrait;

/**
 * Nested agent fixture delegating to the research agent.
 */
final class NestedAgent implements Agent, HasTools
{
    use PromptableTrait;

    /**
     * Describe the agent behavior.
     *
     * @return string
     */
    public function instructions(): string
    {
        return 'Delegate focused research to the research agent.';
    }

    /**
     * List the exposed tools.
     *
     * @return iterable
     */
    public function tools(): iterable
    {
        return [
            new ResearchAgent(),
        ];
    }
}
