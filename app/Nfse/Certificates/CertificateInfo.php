<?php

namespace App\Nfse\Certificates;

use Carbon\CarbonImmutable;

final readonly class CertificateInfo
{
    public function __construct(
        public string $subjectName,
        public ?string $issuerName,
        public ?string $document,
        public ?string $serialNumber,
        public string $thumbprint,
        public CarbonImmutable $validFrom,
        public CarbonImmutable $validTo,
    ) {}
}
