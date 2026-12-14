<?php
declare(strict_types=1);

namespace TestApp\Ai\Agents;

use Crustum\Ai\Contracts\Agent;
use Crustum\Ai\Contracts\CanActAsTool;
use Crustum\Ai\Trait\PromptableTrait;

/**
 * Research sub-agent fixture that can also act as a tool.
 */
final class ResearchAgent implements Agent, CanActAsTool
{
    use PromptableTrait;

    /**
     * Get the tool name.
     *
     * @return string
     */
    public function name(): string
    {
        return 'research_agent';
    }

    /**
     * Describe the tool purpose.
     *
     * @return string
     */
    public function description(): string
    {
        return 'Research a focused engineering question.';
    }

    /**
     * Describe the agent behavior.
     *
     * @return string
     */
    public function instructions(): string
    {
        return 'Return a concise, evidence-based engineering note.';
    }
}
