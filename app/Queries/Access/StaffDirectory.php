<?php

declare(strict_types=1);

namespace App\Queries\Access;

use App\Enums\AccountCategory;
use App\Models\User;
use App\Services\Access\Authority;
use App\Support\MobileNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class StaffDirectory
{
    public function __construct(private Authority $authority) {}

    private const STATUS = "CASE WHEN mobile IS NULL THEN 'cancelled' WHEN suspended_at IS NOT NULL THEN 'suspended'
        WHEN mobile_verified_at IS NULL THEN 'pending' WHEN two_factor_secret IS NULL OR two_factor_confirmed_at IS NULL THEN 'enrolling' ELSE 'active' END";

    /** @return Builder<User> */
    private function staff(User $actor): Builder
    {
        $this->authority->owner($actor);

        return User::where('category', AccountCategory::Staff)->select(['id', 'name', 'mobile', 'access_version'])->selectRaw(self::STATUS.' AS staff_status')
            ->addSelect(['expires' => DB::table('auth_challenges')->whereColumn('user_id', 'users.id')->where('purpose', 'invitation')
                ->whereNull('invalidated_at')->whereNull('consumed_at')->latest('created_at')->limit(1)->select('expires_at')]);
    }

    /** @return array<string,mixed> */
    private static function person(User $person): array
    {
        return ['id' => $person->id, 'name' => $person->name, 'mobile' => $person->mobile ? MobileNumber::mask($person->mobile) : '—',
            'status' => $person->getAttribute('staff_status'), 'version' => $person->access_version, 'expires' => $person->getAttribute('expires') ? Date::parse($person->getAttribute('expires'))->toISOString() : null];
    }

    /** @return array<string,mixed> */
    public function listing(User $actor, string $q, string $status): array
    {
        $query = $this->staff($actor)->orderByDesc('id');
        if ($status !== '') {
            $query->whereRaw(self::STATUS.' = ?', [$status]);
        }
        if ($q !== '') {
            $query->where('name', 'ilike', Pages::search($q));
        }

        return Pages::present($query->paginate(12), self::person(...));
    }

    /** @return array<string,mixed> */
    public function detail(User $actor, int $id): array
    {
        return self::person($this->staff($actor)->whereKey($id)->firstOrFail());
    }

    /** @return array<string,int> */
    public function counts(User $actor): array
    {
        $this->authority->owner($actor);
        $counts = DB::table('users')->where('category', 'staff')->selectRaw(self::STATUS.' as status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return ['staff' => $counts->sum(), 'active' => $counts->get('active', 0), 'pending' => $counts->get('pending', 0),
            'suspended' => $counts->get('suspended', 0), 'roles' => DB::table('roles')->whereNull('archived_at')->count(),
            'grants' => DB::table('staff_grants')->whereNull('revoked_at')->count()];
    }

    /** @return array<string,mixed> */
    public function assignments(User $actor): array
    {
        $people = $this->staff($actor)->select('id', 'name')->whereRaw(self::STATUS."='active'")->orderBy('name')->toBase()->get();
        $records = DB::table('review_records as r')->where('r.open', true)->where('r.consent', true)
            ->join('review_queues as q', 'q.id', '=', 'r.queue_id')->leftJoin('users as u', 'u.id', '=', 'r.assigned_to')
            ->orderBy('r.id')->paginate(12, ['r.id', 'r.queue_id', 'r.version', 'r.assigned_to', 'q.name as queue', 'u.name as staff']);

        return ['people' => $people, 'queues' => DB::table('review_queues')->orderBy('name')->get(['id', 'name']),
            'records' => Pages::present($records, static fn (stdClass $row): array => [
                'id' => $row->id, 'name' => '#'.$row->id, 'version' => $row->version, 'queue' => ['id' => $row->queue_id, 'name' => $row->queue],
                'staff' => $row->assigned_to ? ['id' => $row->assigned_to, 'name' => $row->staff] : null,
            ])];
    }
}
