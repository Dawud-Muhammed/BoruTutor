<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use App\Support\MobileNumber;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
final class MemberResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        if ($request->routeIs('tutors.show', 'profile.preview', 'discovery.*', 'bookmarks.*')) {
            return ['id' => $this->id, 'name' => $this->name, 'email' => null, 'mobile' => '', 'mobile_verified' => $this->hasVerifiedMobile(), 'photo' => null, 'photoRevision' => 0];
        }

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'mobile' => MobileNumber::mask((string) $this->mobile),
            'mobile_verified' => $this->hasVerifiedMobile(),
            'photo' => $this->photo_uuid ? route('photo.show', $this->photo_uuid, false) : null,
            'photoRevision' => (int) $this->photo_revision,
        ];
    }
}
