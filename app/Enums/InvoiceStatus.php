<?php

namespace App\Enums;

enum InvoiceStatus: string
{
    case Draft = 'draft';             // criada, aguardando envio
    case Queued = 'queued';           // na fila de emissão
    case Processing = 'processing';   // enviada, aguardando retorno
    case Authorized = 'authorized';   // NFS-e gerada
    case Rejected = 'rejected';       // DPS rejeitada (erro de validação)
    case Error = 'error';             // falha técnica (rede, certificado...) — pode tentar de novo
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Rascunho',
            self::Queued => 'Na fila',
            self::Processing => 'Processando',
            self::Authorized => 'Autorizada',
            self::Rejected => 'Rejeitada',
            self::Error => 'Erro',
            self::Cancelled => 'Cancelada',
        };
    }

    public function canRetry(): bool
    {
        return in_array($this, [self::Draft, self::Rejected, self::Error], true);
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Authorized, self::Cancelled], true);
    }
}
