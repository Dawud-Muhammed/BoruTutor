<?php

declare(strict_types=1);

namespace App\Enums;

enum ReviewPermission: string
{
    case View = 'reviews.view';
    case Review = 'reviews.review';
    case TutorCredentials = 'tutor_credentials.review';
    case BasicApproval = 'profiles.review';
    case Evidence = 'tutor_evidence.view';
    case Revoke = 'verification.revoke';
    case Disputes = 'disputes.review';

    public function available(): bool
    {
        return $this !== self::Disputes;
    }

    public function group(): string
    {
        return match ($this) {
            self::View, self::Review, self::BasicApproval, self::Revoke => 'reviews',
            self::TutorCredentials, self::Evidence => 'qualifications',
            self::Disputes => 'disputes',
        };
    }
}
