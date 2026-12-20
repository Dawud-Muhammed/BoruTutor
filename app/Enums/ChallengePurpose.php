<?php

declare(strict_types=1);

namespace App\Enums;

enum ChallengePurpose: string
{
    case Registration = 'registration';
    case Legacy = 'legacy';
    case Recovery = 'recovery';
    case Invitation = 'invitation';
    case Change = 'change';
}
