<?php

declare(strict_types=1);

namespace App\Enums;

enum Activity: string
{
    case Overview = 'overview';
    case Student = 'student';
    case Guardian = 'guardian';
    case Tutor = 'tutor';
    case Leader = 'leader';
    case Participant = 'participant';
    case Creator = 'creator';
    case Seller = 'seller';
    case Buyer = 'buyer';
    case Volunteer = 'volunteer';
}
