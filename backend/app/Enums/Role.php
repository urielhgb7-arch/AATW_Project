<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Accountant = 'accountant';
    case Secretary = 'secretary';
    case Guardian = 'guardian';
}
