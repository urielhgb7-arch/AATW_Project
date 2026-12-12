<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Accountant = 'accountant';
    case Secretary = 'secretary';
    case Guardian = 'guardian';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrateur',
            self::Accountant => 'Comptable',
            self::Secretary => 'Secrétaire',
            self::Guardian => 'Parent/Tuteur',
        };
    }
}
