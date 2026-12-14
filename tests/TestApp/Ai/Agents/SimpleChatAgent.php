<?php
declare(strict_types=1);

namespace TestApp\Ai\Agents;

use Crustum\Ai\Contracts\Agent;
use Crustum\Ai\Trait\PromptableTrait;

/**
 * Simple chat agent fixture.
 */
final class SimpleChatAgent implements Agent
{
    use PromptableTrait;

    /**
     * Describe the agent behavior.
     *
     * @return string
     */
    public function instructions(): string
    {
        return 'Answer support questions concisely.';
    }
}
