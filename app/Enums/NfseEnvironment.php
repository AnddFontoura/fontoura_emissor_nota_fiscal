<?php

namespace App\Enums;

enum NfseEnvironment: string
{
    case Production = 'producao';
    case Homologation = 'homologacao';

    /** tpAmb da DPS: 1 = produção, 2 = homologação (produção restrita). */
    public function code(): int
    {
        return $this === self::Production ? 1 : 2;
    }

    public function label(): string
    {
        return $this === self::Production ? 'Produção' : 'Homologação (produção restrita)';
    }
}
