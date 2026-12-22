<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Enums\AccountCategory;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Local credentials also bind the scenario to the identity we created, even after a test schema refresh. */
final class DemoAccounts
{
    /** @var array<string,array<string,mixed>> */
    private array $entries = [];

    private readonly string $path;

    public function __construct()
    {
        $this->path = DemoEnvironment::credentialsPath();
        if (is_file($this->path)) {
            $this->entries = json_decode((string) file_get_contents($this->path), true, flags: JSON_THROW_ON_ERROR);
            foreach ($this->entries as $key => $entry) {
                if (! isset(DemoScenarios::NAMES[$key], $entry['binding'], $entry['id'], $entry['mobile'], $entry['password'])) {
                    throw new DomainException('This directory contains a different account file. Choose a private demo directory.');
                }
            }
        }
    }

    public function existing(string $key): ?User
    {
        $user = User::where('email', self::email($key))->lockForUpdate()->first();
        if (! $user) {
            if ($key === 'owner' && User::where('category', AccountCategory::Owner)->exists()) {
                throw new DomainException('A different Owner already exists. Keep that identity and its data intact.');
            }

            return null;
        }
        $entry = $this->entries[$key] ?? [];
        if (($entry['id'] ?? null) !== $user->id || ($entry['mobile'] ?? null) !== $user->mobile
            || $user->category !== DemoScenarios::category($key)
            || ! hash_equals(self::binding($key, $user), $entry['binding'] ?? '')
            || ! Hash::check($entry['password'] ?? '', $user->password)) {
            throw new DomainException('Demo identity mismatch. Restore the original private account file or inspect the test database.');
        }

        return $user;
    }

    public function create(string $key): User
    {
        $category = DemoScenarios::category($key);
        $factory = User::factory();
        if ($category !== AccountCategory::Member) {
            $factory = $factory->withTwoFactor();
        }
        $password = bin2hex(random_bytes(16)).'!aA1';
        do {
            $mobile = '+2519'.random_int(10000000, 99999999);
        } while (User::where('mobile', $mobile)->exists());
        if ($category === AccountCategory::Member) {
            $factory = $factory->fictionalMember(DemoScenarios::NAMES[$key], $mobile);
        }
        if ($key === 'local-12') {
            $factory = $factory->withReadingPreferences();
        }
        $user = $factory->create([
            'name' => DemoScenarios::NAMES[$key], 'email' => self::email($key),
            'mobile' => $mobile, 'password' => $password, 'category' => $category,
        ]);
        $this->entries[$key] = [
            'id' => $user->id, 'name' => $user->name, 'mobile' => $mobile, 'password' => $password,
            'secret' => $user->two_factor_secret !== null ? decrypt($user->two_factor_secret) : null,
            'binding' => self::binding($key, $user),
        ];

        return $user;
    }

    /** Never delete linked records, retained reviews, media or authentication history. */
    public function remove(string $key, User $user): void
    {
        if (! hash_equals(self::binding($key, $user), $this->entries[$key]['binding'] ?? '')
            || ! in_array($key, ['member', 'no-profile', 'staff'], true)
            || $user->name !== DemoScenarios::NAMES[$key] || $user->isDirty()
            || $user->created_at != $user->updated_at || $user->session_version !== 0 || $user->access_version !== 0) {
            throw new DomainException('Removal is limited to untouched member, no-profile and staff examples.');
        }

        foreach ([
            'member_profiles' => 'user_id', 'security_events' => 'user_id', 'auth_challenges' => 'user_id',
            'notifications' => 'notifiable_id', 'passkeys' => 'user_id', 'assistant_conversations' => 'user_id',
            'translation_sources' => 'owner_id', 'media' => 'owner_id', 'access_events' => 'actor_id',
            'tutor_bookmarks' => 'user_id', 'staff_grants' => 'staff_id', 'sessions' => 'user_id', 'review_records' => 'subject_id',
            'request_bookmarks' => 'user_id', 'tutoring_requests' => 'creator_id', 'request_requirements' => 'user_id',
            'tutor_invitations' => 'tutor_id', 'tutor_proposals' => 'tutor_id',
            'conversation_participants' => 'user_id', 'notification_preferences' => 'user_id',
        ] as $table => $column) {
            if (DB::table($table)->where($column, $user->id)->exists()) {
                throw new DomainException('This example has linked data or history. No records removed.');
            }
        }
        $user->delete();
        unset($this->entries[$key]);
    }

    public function save(): void
    {
        $json = json_encode($this->entries, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
        $temporary = $this->path.'.'.Str::random(24);
        try {
            if (file_put_contents($temporary, $json, LOCK_EX) !== strlen($json)
                || ! chmod($temporary, 0600) || ! rename($temporary, $this->path)) {
                throw new DomainException('Cannot save private demo credentials.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    private static function email(string $key): string
    {
        return "bt-demo-{$key}@example.invalid";
    }

    private static function binding(string $key, User $user): string
    {
        return hash_hmac('sha256', $key.'|'.$user->id.'|'.$user->mobile.'|'.$user->password, config('app.key'));
    }
}
