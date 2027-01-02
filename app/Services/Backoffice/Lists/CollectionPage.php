<?php

namespace App\Services\Backoffice\Lists;

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Pages a collection that is built in PHP (e.g. All listings, which merges four tables).
 */
final class CollectionPage
{
    public static function make(Collection $items, int $perPage, Request $request): LengthAwarePaginator
    {
        $page = max(1, (int) $request->query('page', 1));
        $lastPage = max(1, (int) ceil($items->count() / $perPage));
        $page = min($page, $lastPage);

        return (new LengthAwarePaginator(
            $items->forPage($page, $perPage)->values(),
            $items->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'pageName' => 'page'],
        ))->withQueryString();
    }
}
