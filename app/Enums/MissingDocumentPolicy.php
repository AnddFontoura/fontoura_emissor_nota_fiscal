<?php

namespace App\Enums;

enum MissingDocumentPolicy: string
{
    case Skip = 'skip';
    case IssueUnidentified = 'issue_unidentified';

    public function label(): string
    {
        return match ($this) {
            self::Skip => 'Não emitir (marcar como ignorada)',
            self::IssueUnidentified => 'Emitir sem identificar o tomador',
        };
    }
}
