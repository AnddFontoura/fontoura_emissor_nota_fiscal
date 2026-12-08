<?php

namespace App\Sources;

use Carbon\CarbonImmutable;

/** Uma receita da plataforma lida da origem, já normalizada. */
final readonly class SourceRecord
{
    public function __construct(
        public string $externalId,
        public ?string $transactionId,
        public string $revenueType,
        public ?string $description,
        public CarbonImmutable $occurredAt,
        public ?string $payerExternalId,
        public ?string $payerName,
        public ?string $payerDocument,
        public ?string $payerEmail,
        public int $grossAmountCents,     // total movimentado na operação
        public int $platformFeeCents,     // o que o pagador pagou à plataforma
        public int $bankFeeCents,         // custo bancário/adquirência
        public int $netProfitCents,       // lucro da plataforma
        public ?string $sourceStatus,
        public array $raw = [],
    ) {}
}
