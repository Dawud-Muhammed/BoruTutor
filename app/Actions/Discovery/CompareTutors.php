<?php

declare(strict_types=1);

namespace App\Actions\Discovery;

use App\Data\ServiceAreas;
use App\Models\User;

final readonly class CompareTutors
{
    public function __construct(private SearchTutors $search) {}

    /**
     * @param  list<string>  $ids
     * @param  array<string,mixed>  $origin
     * @return list<array<string,mixed>>
     */
    public function execute(array $ids, ?User $member = null, array $origin = []): array
    {
        abort_if(! $ids || count($ids) > 3 || count(array_unique($ids)) !== count($ids), 422);
        $ids = array_map('strtolower', $ids);
        $rows = array_column($this->search->execute([], $member, $ids)['tutors'], null, 'publicId');
        abort_unless(count($rows) === count($ids), 404);
        // A mixed shortlist can include online tutors outside this local search.
        if (isset(ServiceAreas::POINTS[$origin['area'] ?? '']) || isset($origin['lat'], $origin['lng'])) {
            $area = array_intersect_key($origin, array_flip(['area', 'lat', 'lng', 'radius']));
            foreach ($this->search->execute($area, $member, $ids)['tutors'] as $local) {
                $rows[$local['publicId']]['distance'] = $local['distance'];
            }
        }

        return array_map(static fn (string $id): array => $rows[$id], $ids);
    }
}
