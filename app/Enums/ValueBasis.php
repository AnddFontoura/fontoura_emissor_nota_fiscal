<?php

namespace App\Enums;

/**
 * Qual valor vira o "valor do serviço" da nota.
 *
 * - PlatformFee: o que o pagador efetivamente pagou à plataforma (taxa do
 *   sistema). É o preço do serviço — o correto para a NFS-e na maioria dos casos.
 * - NetProfit: taxa do sistema menos o custo bancário/adquirência. Use apenas se
 *   o seu contador orientar (o ISS, em regra, não admite essa dedução).
 */
enum ValueBasis: string
{
    case PlatformFee = 'platform_fee';
    case NetProfit = 'net_profit';

    public function label(): string
    {
        return match ($this) {
            self::PlatformFee => 'Taxa paga à plataforma',
            self::NetProfit => 'Lucro líquido (taxa − custo bancário)',
        };
    }
}
