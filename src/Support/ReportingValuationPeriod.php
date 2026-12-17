<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

final readonly class ReportingValuationPeriod
{
    private function __construct(
        public CarbonImmutable $observedUntil,
        public ?CarbonImmutable $valuationDate,
    ) {}

    public static function endingAt(?DateTimeInterface $end = null): self
    {
        $now = CarbonImmutable::now();

        if ($end !== null) {
            $now = $now->setTimezone($end->getTimezone());
        }

        $observedUntil = $end === null ? $now : CarbonImmutable::instance($end)->min($now);

        return new self($observedUntil, $observedUntil->lessThan($now->startOfDay()) ? $observedUntil : null);
    }
}
