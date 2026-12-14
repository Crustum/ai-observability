<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Test\Fixture;

use Crustum\Ai\Contracts\Tool;
use Crustum\Ai\Tools\Request;
use Crustum\JsonSchema\Contracts\JsonSchema;
use Stringable;

/**
 * WeatherTool
 *
 * Fixture tool for adapter tests.
 */
class WeatherTool implements Tool
{
    /**
     * Get the tool description.
     *
     * @return \Stringable|string Tool description.
     */
    public function description(): Stringable|string
    {
        return 'Get the weather.';
    }

    /**
     * Handle the tool invocation.
     *
     * @param \Crustum\Ai\Tools\Request $request Tool request.
     * @return \Stringable|string Tool result.
     */
    public function handle(Request $request): Stringable|string
    {
        return 'Sunny';
    }

    /**
     * Get the tool schema.
     *
     * @param \Crustum\JsonSchema\Contracts\JsonSchema $schema Schema builder.
     * @return array<string, \Crustum\JsonSchema\Types\Type> Schema definition.
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
