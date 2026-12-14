<?php
declare(strict_types=1);

namespace TestApp\Ai\Tools;

use Crustum\Ai\Contracts\Tool;
use Crustum\Ai\Tools\Request;
use Crustum\JsonSchema\Contracts\JsonSchema;

/**
 * Ticket tool fixture.
 */
final class CreateTicketTool implements Tool
{
    /**
     * Describe the tool purpose.
     *
     * @return string
     */
    public function description(): string
    {
        return 'Create a support ticket.';
    }

    /**
     * Run the tool.
     *
     * @param \Crustum\Ai\Tools\Request $request Tool request.
     * @return string
     */
    public function handle(Request $request): string
    {
        return '{"ticket_id":"TKT-1842","status":"open"}';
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
            'subject' => $schema->string()->required(),
            'description' => $schema->string()->required(),
        ];
    }
}
