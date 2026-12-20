<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Contracts\ActivitySource;
use App\Enums\AccountCategory;
use App\Enums\Activity;
use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Inertia\Inertia;

final readonly class MemberActivities
{
    public function __construct(private Session $session) {}

    /** @return list<string> */
    public function available(User $member): array
    {
        if (! $member->isEligible() || $member->category !== AccountCategory::Member) {
            return [];
        }
        $list = [Activity::Overview->value];
        /** @var ActivitySource $source */
        foreach (app()->tagged(ActivitySource::class) as $source) {
            foreach ($source->available($member) as $activity) {
                $list[] = $activity->value;
            }
        }

        return array_values(array_unique($list));
    }

    public function select(User $member, string $code): void
    {
        $current = $member->fresh();
        abort_unless($current && $current->session_version === $member->session_version && in_array($code, $this->available($current), true), 403);
        if ($code !== $this->current($current)) {
            $this->rotate($current, $code);
        }
    }

    public function current(User $user): ?string
    {
        $key = 'activity.'.$user->id;
        $activity = $this->session->get($key.'.current', Activity::Overview->value);
        $available = $this->available($user);
        if (! $available) {
            return null;
        }
        $codes = $available;
        sort($codes);
        $previous = $this->session->get($key.'.available', [Activity::Overview->value]);
        if ($previous !== $codes) {
            $this->session->put($key.'.available', $codes);
            $this->session->put($key.'.nonce', bin2hex(random_bytes(16)));
            Inertia::clearHistory();
        }
        if (! in_array($activity, $available, true)) {
            $this->rotate($user, Activity::Overview->value);
            $this->session->flash('workspace_notice', 'accessUpdated');

            return Activity::Overview->value;
        }

        return $activity;
    }

    private function rotate(User $member, string $code): void
    {
        $this->session->put('activity.'.$member->id.'.current', $code);
        $this->session->put('activity.'.$member->id.'.nonce', bin2hex(random_bytes(16)));
        Inertia::clearHistory();
    }

    public function context(User $user): string
    {
        if ($user->isPrivileged()) {
            return ':'.$user->category->value.':'.$user->access_version.':'.(int) $user->privilegedReady();
        }
        $this->current($user);
        $nonce = $this->session->get('activity.'.$user->id.'.nonce');

        return $nonce ? ':'.$nonce : '';
    }
}
