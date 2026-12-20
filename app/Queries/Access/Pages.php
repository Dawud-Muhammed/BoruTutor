<?php

declare(strict_types=1);

namespace App\Queries\Access;

use Illuminate\Pagination\LengthAwarePaginator;

final class Pages
{
    /**
     * @param  LengthAwarePaginator<int,mixed>  $result
     * @return array<string,mixed>
     */
    public static function present(LengthAwarePaginator $result, callable $map): array
    {
        return ['data' => array_map($map, $result->items()), 'page' => $result->currentPage(), 'last' => $result->lastPage(), 'total' => $result->total()];
    }

    public static function search(string $term): string
    {
        return '%'.addcslashes($term, '\\%_').'%';
    }
}
