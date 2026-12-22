<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class NoticeCategories
{
    public const OPTIONAL = [
        'messages' => ['message.new'],
        'marketplace' => ['request.published', 'request.revised', 'request.closed', 'request.withdrawn', 'request.invited', 'request.responded', 'request.cancelled', 'request.proposed', 'request.updated', 'request.countered', 'request.retracted', 'request.declined', 'request.hired', 'agreement.submitted', 'agreement.counter', 'agreement.replacement', 'agreement.declined', 'agreement.changes', 'agreement.accepted', 'agreement.finalized', 'agreement.shared'],
        'bookings' => ['booking.reserved', 'booking.voluntary', 'booking.proposed', 'booking.accepted', 'booking.declined', 'booking.withdrawn', 'booking.conflict', 'booking.replaced'],
        'participation' => ['group.invited', 'group.accepted', 'group.declined', 'group.cancelled', 'group.expired', 'group.left', 'guardian.requested', 'guardian.accepted', 'guardian.declined', 'guardian.cancelled', 'guardian.expired'],
    ];

    public static function category(string $type): string
    {
        foreach (self::OPTIONAL as $category => $types) {
            if (in_array($type, $types, true)) {
                return $category;
            }
        }

        return 'essential';
    }

    /** @return array<string,bool> */
    public static function preferences(User $user): array
    {
        return DB::table('notification_preferences')->where('user_id', $user->id)->pluck('enabled', 'category')->all()
            + array_fill_keys(array_keys(self::OPTIONAL), true);
    }

    public static function enabled(User $actor, string $type): bool
    {
        $category = self::category($type);

        return $category === 'essential' || ! DB::table('notification_preferences')
            ->where(['user_id' => $actor->id, 'category' => $category, 'enabled' => false])->exists();
    }
}
