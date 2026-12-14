<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Test\Unit;

use Cake\Core\Configure;
use Crustum\AiObservability\Data\TokenUsage;
use Crustum\AiObservability\Pricing\ConfigCostCalculator;
use Crustum\AiObservability\Sampling\ConfigSampler;
use Crustum\AiObservability\Test\Support\AiObservabilityTestCase;

/**
 * SamplingCostTest
 *
 * Covers deterministic sampling and configured pricing.
 */
final class SamplingCostTest extends AiObservabilityTestCase
{
    /**
     * Test that sampling is deterministic with an approximate rate.
     *
     * @return void
     */
    public function testUsesDeterministicApproximateSampleRate(): void
    {
        $sampler = new ConfigSampler();
        $sampled = 0;

        foreach (range(1, 10_000) as $index) {
            $traceId = sprintf('trace-%05d', $index);
            $decision = $sampler->shouldSample($traceId, 0.1);

            $this->assertSame($decision, $sampler->shouldSample($traceId, 0.1));
            $sampled += $decision ? 1 : 0;
        }

        $this->assertGreaterThanOrEqual(850, $sampled);
        $this->assertLessThanOrEqual(1_150, $sampled);
        $this->assertFalse($sampler->shouldSample('trace-00001', 0.0));
        $this->assertTrue($sampler->shouldSample('trace-00001', 1.0));
    }

    /**
     * Test that configured input, output, and cached-input prices calculate.
     *
     * @return void
     */
    public function testCalculatesConfiguredPrices(): void
    {
        $this->configurePricing();
        $cost = new ConfigCostCalculator()->calculate(
            'test-provider',
            'test-model',
            new TokenUsage(input: 1_000, output: 500, cachedInput: 200, total: 1_500),
        );

        $this->assertNotNull($cost);
        $this->assertSame('0.01840000', $cost->amount);
        $this->assertSame('USD', $cost->currency);
        $this->assertSame('test-v1', $cost->catalogVersion);
        $this->assertSame('2026-07-01', $cost->effectiveDate);
    }

    /**
     * Test that separately reported cached input is priced.
     *
     * @return void
     */
    public function testPricesSeparatelyReportedCachedInput(): void
    {
        $this->configurePricing();
        $cost = new ConfigCostCalculator()->calculate(
            'test-provider',
            'test-model',
            new TokenUsage(
                input: 2_000,
                output: 500,
                cachedInput: 8_000,
                total: 10_500,
                inputIncludesCached: false,
            ),
        );

        $this->assertSame('0.04600000', $cost?->amount);
    }

    /**
     * Test that cache-write input is priced as an independent category.
     *
     * @return void
     */
    public function testPricesCacheWriteInput(): void
    {
        $this->configurePricing();
        $cost = new ConfigCostCalculator()->calculate(
            'test-provider',
            'test-model',
            new TokenUsage(
                input: 100,
                output: 50,
                total: 1_150,
                cacheWriteInput: 1_000,
                inputIncludesCached: false,
            ),
        );

        $this->assertSame('0.00700000', $cost?->amount);
    }

    /**
     * Test that input-only operations price without output usage.
     *
     * @return void
     */
    public function testPricesInputOnlyOperations(): void
    {
        $this->configurePricing();
        Configure::write(
            'AiObservability.pricing.test-provider.test-model.output_per_million',
        );
        $cost = new ConfigCostCalculator()->calculate(
            'test-provider',
            'test-model',
            new TokenUsage(
                input: 1_000,
                total: 1_000,
                outputApplicable: false,
            ),
        );

        $this->assertSame('0.01000000', $cost?->amount);
    }

    /**
     * Test that unknown pricing returns null without inventing costs.
     *
     * @return void
     */
    public function testReturnsNullForUnknownPricing(): void
    {
        $this->configurePricing();
        $calculator = new ConfigCostCalculator();

        $this->assertNull($calculator->calculate(
            'test-provider',
            'unknown-model',
            new TokenUsage(input: 100, output: 100),
        ));

        Configure::write(
            'AiObservability.pricing.test-provider.test-model.cached_input_per_million',
        );

        $this->assertNull($calculator->calculate(
            'test-provider',
            'test-model',
            new TokenUsage(input: 100, output: 100, cachedInput: 50),
        ));

        Configure::write('AiObservability.pricing.test-provider.test-model', [
            'input_per_million' => null,
            'output_per_million' => null,
            'cached_input_per_million' => null,
            'currency' => 'USD',
        ]);

        $this->assertNull($calculator->calculate(
            'test-provider',
            'test-model',
            new TokenUsage(input: 0, output: 0),
        ));
    }

    /**
     * Configure test pricing.
     *
     * @return void
     */
    private function configurePricing(): void
    {
        Configure::write('AiObservability.pricing', [
            '_meta' => [
                'version' => 'test-v1',
                'effective_date' => '2026-07-01',
            ],
            'test-provider' => [
                'test-model' => [
                    'input_per_million' => 10,
                    'output_per_million' => 20,
                    'cached_input_per_million' => 2,
                    'cache_write_input_per_million' => 5,
                    'currency' => 'USD',
                ],
            ],
        ]);
    }
}
