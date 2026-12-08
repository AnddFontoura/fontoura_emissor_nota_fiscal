<?php

namespace App\Enums;

enum CompanyRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Operator = 'operator';
    case Viewer = 'viewer';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Proprietário',
            self::Admin => 'Administrador',
            self::Operator => 'Operador',
            self::Viewer => 'Leitura',
        };
    }

    /** Configura empresa, certificados, origens e membros. */
    public function canManage(): bool
    {
        return in_array($this, [self::Owner, self::Admin], true);
    }

    /** Importa receitas, emite/cancela notas, recalcula apurações. */
    public function canOperate(): bool
    {
        return $this !== self::Viewer;
    }
}
