<?php

namespace App\Enum;

enum MeioContacto: string
{
    case Telefone = 'Telefone';
    case SMS = 'SMS';
    case Email = 'Email';
    case Carta = 'Carta';
    case Presencial = 'Presencial';
    case Outro = 'Outro';

    public static function getAll(): array
    {
        return array_map(fn($case) => $case->value, self::cases());
    }
}
