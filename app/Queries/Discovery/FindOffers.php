<?php

declare(strict_types=1);

namespace App\Queries\Discovery;

use App\Data\Hundredths;
use App\Data\ServiceAreas;
use App\Queries\TutorEligibility;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class FindOffers
{
    public function __construct(private TutorEligibility $eligibility) {}

    /**
     * @param  array<string,mixed>  $filters
     * @param  list<string>  $subjects
     */
    public function matching(array $filters, array $subjects): Builder
    {
        $sort = $filters['sort'] ?? 'relevant';
        $format = $filters['format'] ?? null;
        $nearby = $format !== 'formatOnline' && (isset($filters['area']) || isset($filters['lat'], $filters['lng']));
        if ($nearby) {
            $filters['format'] = 'formatInPerson';
        }
        $query = $this->eligibility->discoverable($subjects, $filters)->toBase();
        // Subject labels are authoritative. A passing mention in a biography
        // must never join one subject to a grade taught for another.
        if (isset($filters['q']) && (! $subjects || isset($filters['subject']))) {
            $q = $filters['q'];
            $query->whereRaw("strpos(lower(concat_ws(' ',display_name,headline,biography)), lower(?)) > 0", [$q]);
            if ($sort === 'relevant') {
                $query->orderByRaw('CASE WHEN lower(display_name) = lower(?) THEN 0
                    WHEN strpos(lower(headline), lower(?)) > 0 THEN 1 ELSE 2 END', [$q, $q]);
            }
        }
        $required = [...($filters['support'] ?? []), $filters['language'] ?? null, $filters['method'] ?? null];
        foreach (array_filter($required) as $code) {
            $query->whereExists(TutorOffers::references()->where('tr.code', $code));
        }

        $this->price($query, $filters);

        return $this->geography($query, $filters, $nearby)
            ->orderBy('member_profiles.display_name')->orderBy('member_profiles.public_id');
    }

    /** @param array<string,mixed> $filters */
    private function price(Builder $query, array $filters): void
    {
        $sort = $filters['sort'] ?? 'relevant';
        if (! isset($filters['unit']) && (isset($filters['min']) || isset($filters['max']) || in_array($sort, ['low', 'high'], true))) {
            throw new \DomainException('A comparable pricing unit is required.');
        }
        if (isset($filters['unit'])) {
            $query->where('unit', $filters['unit']);
        }
        foreach (['min' => '>=', 'max' => '<='] as $field => $operation) {
            if (isset($filters[$field])) {
                $query->where('rate_santim', $operation, Hundredths::parse((string) $filters[$field]));
            }
        }
        if (in_array($sort, ['low', 'high'], true)) {
            $query->orderBy('rate_santim', $sort === 'low' ? 'asc' : 'desc');
        }
    }

    /** @param array<string,mixed> $filters */
    private function geography(Builder $query, array $filters, bool $nearby): Builder
    {
        $query->select('member_profiles.user_id')->selectRaw('count(*) over () as total');
        if (! $nearby) {
            return $query->selectRaw('NULL AS distance');
        }
        [$latitude,$longitude] = isset($filters['area'])
            ? ServiceAreas::POINTS[$filters['area']]
            : [round((float) $filters['lat'], 2), round((float) $filters['lng'], 2)];
        $point = 'ST_SetSRID(ST_MakePoint(?, ?),4326)::geography';
        $coordinates = [$longitude, $latitude];
        $distance = "ST_Distance(service.origin, $point)";
        $metres = ($filters['radius'] ?? 5) * 1000;
        // A projected boundary point can differ below a micrometre. Keep
        // both indexed candidates, then use the reported spheroid distance.
        // Keep the bounded spatial scan independent of the account joins.
        // PostgreSQL can otherwise choose one service lookup per profile.
        $candidates = DB::table('tutor_service_areas as service')->select('user_id', 'origin')
            ->whereRaw("ST_DWithin(service.origin, $point, ?)", [...$coordinates, $metres + 0.000001])
            ->whereRaw("ST_DWithin(service.origin, $point, service.coverage_m + 0.000001)", $coordinates)
            ->whereRaw("$distance <= LEAST(?, service.coverage_m)", [...$coordinates, $metres])->offset(0);
        $query->joinSub($candidates, 'service', 'service.user_id', 'member_profiles.user_id')
            ->selectRaw("GREATEST(1, round($distance/1000))::integer AS distance", $coordinates);
        if (($filters['sort'] ?? 'relevant') === 'nearest') {
            $query->orderByRaw($distance, $coordinates);
        }

        return $query;
    }
}
