<?php

declare(strict_types=1);

namespace App\Enums;

enum AccountCategory: string
{
    case Member = 'member';
    case Staff = 'staff';
    case Owner = 'owner';
}
