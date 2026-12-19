<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Jobs\DeliverChallengeSms;
use App\Models\SmsOutbox;

final class RecoverPendingSms
{
    public function execute(bool $staleOnly): int
    {
        $query = SmsOutbox::query()->dispatchable();
        if ($staleOnly) {
            $query->where('updated_at', '<=', now()->subMinutes(2));
        }

        $ids = $query->oldest('updated_at')->limit(100)->pluck('id');
        foreach ($ids as $id) {
            DeliverChallengeSms::dispatch($id);
        }

        return $ids->count();
    }
}
