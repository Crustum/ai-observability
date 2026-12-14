<?php
declare(strict_types=1);

namespace TestApp\Ai\Tools;

use Crustum\Ai\Contracts\Tool;
use Crustum\Ai\Tools\Request;
use Crustum\JsonSchema\Contracts\JsonSchema;

/**
 * Order search tool fixture.
 */
final class SearchOrdersTool implements Tool
{
    /**
     * Describe the tool purpose.
     *
     * @return string
     */
    public function description(): string
    {
        return 'Find orders for a customer.';
    }

    /**
     * Run the tool.
     *
     * @param \Crustum\Ai\Tools\Request $request Tool request.
     * @return string
     */
    public function handle(Request $request): string
    {
        return '{"orders":[{"id":"ORD-1042","status":"shipped"}]}';
    }

    /**
     * Define the tool input schema.
     *
     * @param \Crustum\JsonSchema\Contracts\JsonSchema $schema Schema factory.
     * @return array<string, \Crustum\JsonSchema\Types\Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'customer_id' => $schema->string()->required(),
        ];
    }
}
