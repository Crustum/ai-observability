<?php
declare(strict_types=1);

namespace TestApp\Ai\Tools;

use Crustum\Ai\Contracts\Tool;
use Crustum\Ai\Tools\Request;
use Crustum\JsonSchema\Contracts\JsonSchema;
use RuntimeException;
use Stringable;

/**
 * Failing tool fixture.
 */
final class FailingTool implements Tool
{
    /**
     * Describe the tool purpose.
     *
     * @return string
     */
    public function description(): string
    {
        return 'Always fail so error recording can be inspected.';
    }

    /**
     * Run the tool.
     *
     * @param \Crustum\Ai\Tools\Request $request Tool request.
     * @return \Stringable|string
     */
    public function handle(Request $request): Stringable|string
    {
        throw new RuntimeException('Intentional workbench tool failure.');
    }

    /**
     * Define the tool input schema.
     *
     * @param \Crustum\JsonSchema\Contracts\JsonSchema $schema Schema factory.
     * @return array<string, \Crustum\JsonSchema\Types\Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
