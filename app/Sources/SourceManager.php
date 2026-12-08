<?php

namespace App\Sources;

use App\Models\RevenueSource;
use InvalidArgumentException;

class SourceManager
{
    public const DRIVERS = [
        'sisbrasfute_db' => 'Sisbrasfute (banco de dados, somente leitura)',
    ];

    public function for(RevenueSource $source): RevenueSourceDriver
    {
        return $this->driver($source->driver);
    }

    public function driver(string $name): RevenueSourceDriver
    {
        return match ($name) {
            'sisbrasfute_db' => app(SisbrasfuteDatabaseDriver::class),
            default => throw new InvalidArgumentException("Origem [{$name}] não suportada."),
        };
    }
}
