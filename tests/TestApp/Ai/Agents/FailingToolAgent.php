<?php
declare(strict_types=1);

namespace TestApp\Ai\Agents;

use Crustum\Ai\Contracts\Agent;
use Crustum\Ai\Contracts\HasTools;
use Crustum\Ai\Trait\PromptableTrait;
use TestApp\Ai\Tools\FailingTool;

/**
 * Failing tool agent fixture.
 */
final class FailingToolAgent implements Agent, HasTools
{
    use PromptableTrait;

    /**
     * Describe the agent behavior.
     *
     * @return string
     */
    public function instructions(): string
    {
        return 'Use the failing tool to exercise error handling.';
    }

    /**
     * List the exposed tools.
     *
     * @return iterable
     */
    public function tools(): iterable
    {
        return [
            new FailingTool(),
        ];
    }
}
