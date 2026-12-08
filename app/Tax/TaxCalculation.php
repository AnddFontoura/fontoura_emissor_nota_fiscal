<?php

namespace App\Tax;

final class TaxCalculation
{
    /**
     * @param  list<array<string, mixed>>  $breakdown
     * @param  list<string>  $notes
     */
    public function __construct(
        public readonly int $totalCents,
        public readonly array $breakdown,
        public readonly array $notes = [],
        public readonly ?string $annex = null,
        public readonly ?int $bracket = null,
        public readonly ?float $nominalRate = null,
        public readonly ?float $effectiveRate = null,
        public readonly ?int $rbt12Cents = null,
        public readonly ?string $dueDate = null,
    ) {}
}
