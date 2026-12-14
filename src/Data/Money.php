<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Data;

/**
 * Money
 *
 * Estimated monetary cost of AI usage.
 */
final readonly class Money
{
    /**
     * Constructor
     *
     * @param string $amount Minor-units amount.
     * @param string $currency Currency code.
     * @param string|null $catalogVersion Pricing catalog version.
     * @param string|null $effectiveDate Pricing effective date.
     * @param string|null $tier Applied rate tier (`peak` or `offpeak`), or null when untimed.
     */
    public function __construct(
        public string $amount,
        public string $currency,
        public ?string $catalogVersion = null,
        public ?string $effectiveDate = null,
        public ?string $tier = null,
    ) {
    }
}
