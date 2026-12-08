<?php

namespace App\Nfse;

use App\Models\Company;
use App\Nfse\Contracts\NfseGateway;
use App\Nfse\Gateways\FakeGateway;
use App\Nfse\Gateways\NacionalGateway;
use InvalidArgumentException;

class NfseManager
{
    public const DRIVERS = [
        'nacional' => 'NFS-e Nacional (Sefin Nacional / ADN)',
        'fake' => 'Simulação (sem validade fiscal)',
    ];

    public function for(Company $company): NfseGateway
    {
        return $this->driver($company->nfse_driver);
    }

    public function driver(string $name): NfseGateway
    {
        return match ($name) {
            'nacional' => app(NacionalGateway::class),
            'fake' => app(FakeGateway::class),
            default => throw new InvalidArgumentException("Driver de NFS-e [{$name}] não suportado."),
        };
    }
}
