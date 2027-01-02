<?php

namespace App\Services\Crm;

use App\Enums\Crm\ProductType;
use App\Models\Camp;
use App\Models\Crm\CrmCase;
use App\Models\Guiding;
use App\Models\Trip;

/**
 * Listing titles for a page of cases (the "Product / offer" column of All requests, as in the mockup):
 * one query per listing type, whatever the number of cases.
 */
class CaseListingTitles
{
    /** Listing type => model. Vouchers and contact messages have no listing of their own. */
    private const MODELS = [
        ProductType::Tour->value => Guiding::class,
        ProductType::Camp->value => Camp::class,
        ProductType::Trip->value => Trip::class,
    ];

    /**
     * @param  iterable<CrmCase>  $cases
     * @return array<int, string> case id => listing title (cases without a known listing are left out)
     */
    public function for(iterable $cases): array
    {
        $ids = [];
        foreach ($cases as $case) {
            if ($case->listing_id && isset(self::MODELS[$case->listing_type])) {
                $ids[$case->listing_type][$case->listing_id] = true;
            }
        }

        $titles = [];
        foreach ($ids as $type => $listingIds) {
            $titles[$type] = self::MODELS[$type]::query()->whereIn('id', array_keys($listingIds))->pluck('title', 'id')->all();
        }

        $result = [];
        foreach ($cases as $case) {
            $title = $titles[$case->listing_type][$case->listing_id] ?? null;
            if (filled($title)) {
                $result[$case->id] = (string) $title;
            }
        }

        return $result;
    }
}
