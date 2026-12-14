<?php
declare(strict_types=1);

namespace TestApp\Ai\Agents;

use Crustum\Ai\Contracts\Agent;
use Crustum\Ai\Trait\PromptableTrait;

/**
 * Streaming agent fixture.
 */
final class StreamingAgent implements Agent
{
    use PromptableTrait;

    /**
     * Describe the agent behavior.
     *
     * @return string
     */
    public function instructions(): string
    {
        return 'Stream a clear answer.';
    }
}
