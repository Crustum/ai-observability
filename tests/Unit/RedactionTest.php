<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Test\Unit;

use Crustum\AiObservability\Redaction\DefaultRedactor;
use Crustum\AiObservability\Redaction\RedactionManager;
use Crustum\AiObservability\Support\PayloadLimiter;
use Crustum\AiObservability\Test\Support\AiObservabilityTestCase;

/**
 * RedactionTest
 *
 * Covers key redaction, dot paths, custom callbacks, and payload limits.
 */
final class RedactionTest extends AiObservabilityTestCase
{
    /**
     * Test that sensitive keys are redacted recursively and case insensitively.
     *
     * @return void
     */
    public function testRedactsSensitiveKeysRecursively(): void
    {
        $redactor = new DefaultRedactor(['authorization', 'password'], []);

        $this->assertSame(
            [
                'headers' => ['Authorization' => '[REDACTED]'],
                'user' => ['password' => '[REDACTED]', 'name' => 'Safe'],
            ],
            $redactor->redact([
                'headers' => ['Authorization' => 'Bearer secret'],
                'user' => ['password' => 'secret', 'name' => 'Safe'],
            ]),
        );
    }

    /**
     * Test that configured dot paths with wildcards are redacted.
     *
     * @return void
     */
    public function testRedactsDotPathsWithWildcards(): void
    {
        $redactor = new DefaultRedactor([], ['request.tools.*.arguments.pin']);

        $this->assertSame(
            [
                'request' => [
                    'tools' => [
                        ['arguments' => ['pin' => '[REDACTED]', 'city' => 'Amman']],
                        ['arguments' => ['pin' => '[REDACTED]']],
                    ],
                ],
            ],
            $redactor->redact([
                'request' => [
                    'tools' => [
                        ['arguments' => ['pin' => '1234', 'city' => 'Amman']],
                        ['arguments' => ['pin' => '5678']],
                    ],
                ],
            ]),
        );
    }

    /**
     * Test that oversized payloads are replaced with truncation metadata.
     *
     * @return void
     */
    public function testReplacesOversizedPayloads(): void
    {
        $limited = new PayloadLimiter(20)->limit(['text' => str_repeat('x', 100)]);

        $this->assertTrue($limited['_truncated']);
        $this->assertGreaterThan(100, $limited['_original_bytes']);
    }

    /**
     * Test that custom redactors run after default redaction.
     *
     * @return void
     */
    public function testRunsCustomRedactorsAfterDefault(): void
    {
        $manager = new RedactionManager($this->defaultRedactor());
        $manager->add(function (mixed $payload): mixed {
            if (is_array($payload)) {
                $payload['custom'] = '[MASKED]';
            }

            return $payload;
        });

        $this->assertSame(['custom' => '[MASKED]'], $manager->redact(['custom' => 'secret']));
    }
}
