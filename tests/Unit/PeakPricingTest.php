<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Test\Unit;

use Cake\Chronos\Chronos;
use Cake\Core\Configure;
use Crustum\AiObservability\Data\TokenUsage;
use Crustum\AiObservability\Pricing\ConfigCostCalculator;
use Crustum\AiObservability\Test\Support\AiObservabilityTestCase;

/**
 * PeakPricingTest
 *
 * Covers time-based pricing windows: peak rates, fallbacks, boundaries,
 * overnight windows, invalid configuration, and the recorded tier.
 */
final class PeakPricingTest extends AiObservabilityTestCase
{
    /**
     * Test that peak timestamps use peak rates with a peak tier.
     *
     * @return void
     */
    public function testPeakTimestampUsesPeakRates(): void
    {
        $this->configurePeakPricing();
        $cost = new ConfigCostCalculator()->calculate(
            'test-provider',
            'test-model',
            new TokenUsage(input: 1_000, output: 500, total: 1_500),
            Chronos::parse('2026-07-29 02:00:00', 'UTC'),
        );

        $this->assertNotNull($cost);
        $this->assertSame('0.06000000', $cost->amount);
        $this->assertSame('USD', $cost->currency);
        $this->assertSame('peak', $cost->tier);
    }

    /**
     * Test that off-peak timestamps use base rates with an offpeak tier.
     *
     * @return void
     */
    public function testOffPeakTimestampUsesBaseRates(): void
    {
        $this->configurePeakPricing();
        $cost = new ConfigCostCalculator()->calculate(
            'test-provider',
            'test-model',
            new TokenUsage(input: 1_000, output: 500, total: 1_500),
            Chronos::parse('2026-08-02 12:00:00', 'UTC'),
        );

        $this->assertNotNull($cost);
        $this->assertSame('0.02000000', $cost->amount);
        $this->assertSame('offpeak', $cost->tier);
    }

    /**
     * Test that window start is inclusive and window end is exclusive.
     *
     * @return void
     */
    public function testWindowBoundaries(): void
    {
        $this->configurePeakPricing();
        $calculator = new ConfigCostCalculator();
        $usage = new TokenUsage(input: 1_000, output: 500, total: 1_500);

        $atStart = $calculator->calculate(
            'test-provider',
            'test-model',
            $usage,
            Chronos::parse('2026-07-29 01:00:00', 'UTC'),
        );
        $atEnd = $calculator->calculate(
            'test-provider',
            'test-model',
            $usage,
            Chronos::parse('2026-07-29 04:00:00', 'UTC'),
        );

        $this->assertSame('peak', $atStart?->tier);
        $this->assertSame('offpeak', $atEnd?->tier);
        $this->assertSame('0.06000000', $atStart?->amount);
        $this->assertSame('0.02000000', $atEnd?->amount);
    }

    /**
     * Test that overnight windows span midnight.
     *
     * @return void
     */
    public function testOvernightWindow(): void
    {
        Configure::write('AiObservability.pricing', [
            'peak' => [
                'timezone' => 'UTC',
                'windows' => [
                    ['days' => [3], 'start' => '22:00', 'end' => '02:00'],
                ],
            ],
            'test-provider' => [
                'test-model' => [
                    'input_per_million' => 10,
                    'output_per_million' => 20,
                    'peak_input_per_million' => 30,
                    'peak_output_per_million' => 60,
                    'currency' => 'USD',
                ],
            ],
        ]);

        $calculator = new ConfigCostCalculator();
        $usage = new TokenUsage(input: 1_000, output: 500, total: 1_500);

        $evening = $calculator->calculate(
            'test-provider',
            'test-model',
            $usage,
            Chronos::parse('2026-07-29 23:30:00', 'UTC'),
        );
        $morning = $calculator->calculate(
            'test-provider',
            'test-model',
            $usage,
            Chronos::parse('2026-07-29 03:00:00', 'UTC'),
        );

        $this->assertSame('peak', $evening?->tier);
        $this->assertSame('offpeak', $morning?->tier);
    }

    /**
     * Test that missing peak rates fall back to base rates with a peak tier.
     *
     * @return void
     */
    public function testMissingPeakRatesFallBackToBase(): void
    {
        Configure::write('AiObservability.pricing', [
            'peak' => [
                'timezone' => 'UTC',
                'windows' => [
                    ['days' => [1, 2, 3, 4, 5], 'start' => '01:00', 'end' => '04:00'],
                ],
            ],
            'test-provider' => [
                'test-model' => [
                    'input_per_million' => 10,
                    'output_per_million' => 20,
                    'currency' => 'USD',
                ],
            ],
        ]);

        $cost = new ConfigCostCalculator()->calculate(
            'test-provider',
            'test-model',
            new TokenUsage(input: 1_000, output: 500, total: 1_500),
            Chronos::parse('2026-07-29 02:00:00', 'UTC'),
        );

        $this->assertNotNull($cost);
        $this->assertSame('0.02000000', $cost->amount);
        $this->assertSame('peak', $cost->tier);
    }

    /**
     * Test that invalid peak configuration is ignored without throwing.
     *
     * @return void
     */
    public function testInvalidPeakConfigurationFallsBackToBase(): void
    {
        Configure::write('AiObservability.pricing', [
            'peak' => [
                'timezone' => 'Not/AZone',
                'windows' => [
                    ['days' => [0, 8], 'start' => '25:00', 'end' => 'xx'],
                    'not-an-array',
                    ['days' => [3], 'start' => '02:00', 'end' => '02:00'],
                ],
            ],
            'test-provider' => [
                'test-model' => [
                    'input_per_million' => 10,
                    'output_per_million' => 20,
                    'currency' => 'USD',
                ],
            ],
        ]);

        $cost = new ConfigCostCalculator()->calculate(
            'test-provider',
            'test-model',
            new TokenUsage(input: 1_000, output: 500, total: 1_500),
            Chronos::parse('2026-07-29 02:00:00', 'UTC'),
        );

        $this->assertNotNull($cost);
        $this->assertSame('0.02000000', $cost->amount);
        $this->assertSame('offpeak', $cost->tier);
    }

    /**
     * Test that a missing timestamp and missing peak section record no tier.
     *
     * @return void
     */
    public function testMissingTimestampUsesBaseRatesWithoutTier(): void
    {
        $this->configurePeakPricing();
        $withoutTimestamp = new ConfigCostCalculator()->calculate(
            'test-provider',
            'test-model',
            new TokenUsage(input: 1_000, output: 500, total: 1_500),
        );

        $this->assertNotNull($withoutTimestamp);
        $this->assertSame('0.02000000', $withoutTimestamp->amount);
        $this->assertSame('offpeak', $withoutTimestamp->tier);

        Configure::write('AiObservability.pricing', [
            'test-provider' => [
                'test-model' => [
                    'input_per_million' => 10,
                    'output_per_million' => 20,
                    'currency' => 'USD',
                ],
            ],
        ]);

        $withoutPeakSection = new ConfigCostCalculator()->calculate(
            'test-provider',
            'test-model',
            new TokenUsage(input: 1_000, output: 500, total: 1_500),
            Chronos::parse('2026-07-29 02:00:00', 'UTC'),
        );

        $this->assertNotNull($withoutPeakSection);
        $this->assertSame('0.02000000', $withoutPeakSection->amount);
        $this->assertNull($withoutPeakSection->tier);
    }

    /**
     * Configure test pricing with peak windows.
     *
     * @return void
     */
    private function configurePeakPricing(): void
    {
        Configure::write('AiObservability.pricing', [
            '_meta' => [
                'version' => 'test-v1',
                'effective_date' => '2026-07-01',
            ],
            'peak' => [
                'timezone' => 'UTC',
                'windows' => [
                    ['days' => [1, 2, 3, 4, 5], 'start' => '01:00', 'end' => '04:00'],
                    ['days' => [1, 2, 3, 4, 5], 'start' => '06:00', 'end' => '10:00'],
                ],
            ],
            'test-provider' => [
                'test-model' => [
                    'input_per_million' => 10,
                    'output_per_million' => 20,
                    'peak_input_per_million' => 30,
                    'peak_output_per_million' => 60,
                    'currency' => 'USD',
                ],
            ],
        ]);
    }
}
