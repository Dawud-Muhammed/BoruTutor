<?php

declare(strict_types=1);

namespace App\Enums;

enum ReviewPermission: string
{
    case View = 'reviews.view';
    case Review = 'reviews.review';
    case TutorCredentials = 'tutor_credentials.review';
    case Disputes = 'disputes.review';

    public function available(): bool
    {
        return $this === self::View || $this === self::Review;
    }

    public function group(): string
    {
        return match ($this) {
            self::View, self::Review => 'reviews',
            self::TutorCredentials => 'qualifications',
            self::Disputes => 'disputes',
        };
    }
}
