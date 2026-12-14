<?php
declare(strict_types=1);

namespace TestApp\Ai\Demo;

use Crustum\Ai\Responses\Data\ToolCall;
use TestApp\Ai\Agents\FailingToolAgent;
use TestApp\Ai\Agents\NestedAgent;
use TestApp\Ai\Agents\ResearchAgent;
use TestApp\Ai\Agents\SimpleChatAgent;
use TestApp\Ai\Agents\StreamingAgent;
use TestApp\Ai\Agents\ToolCallingAgent;

/**
 * Demo trace seeder.
 *
 * Generates realistic observability traces using Cake AI SDK fakes, mirroring
 * the upstream workbench demo command.
 */
final class DemoTraceSeeder
{
    /**
     * Seed chat, tool, streaming, nested-agent, and recovered failure traces.
     *
     * The failing tool scenario exercises the SDK 2.2 recovery behavior: the
     * tool fails, the model sees the failure as a result, and the trace ends
     * successfully with a failed tool span. No stale recovery is needed.
     *
     * @return void
     */
    public static function seed(): void
    {
        SimpleChatAgent::fake(['Your ticket has been summarized and assigned.']);
        new SimpleChatAgent()->prompt('Summarize support ticket #1842.');
        ToolCallingAgent::fake([
            new ToolCall('call_weather', 'GetWeatherTool', ['city' => 'Amman']),
            'It is sunny in Amman.',
        ]);
        new ToolCallingAgent()->prompt('Should I take an umbrella in Amman?');
        StreamingAgent::fake(['A streamed response rendered in small chunks.']);
        new StreamingAgent()->stream('Show a streamed answer.')->each(fn(): bool => true);
        NestedAgent::fake([
            new ToolCall('call_research', 'research_agent', ['task' => 'Review queue safety']),
            'The research agent completed the review.',
        ]);
        ResearchAgent::fake(['Queue context must be restored and cleared per job.']);
        new NestedAgent()->prompt('Delegate a queue-safety review.');
        FailingToolAgent::fake([
            new ToolCall('call_failure', 'FailingTool', []),
        ]);
        new FailingToolAgent()->prompt('Exercise tool failure handling.');
    }
}
