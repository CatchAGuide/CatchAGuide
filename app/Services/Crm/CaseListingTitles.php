<?php

namespace App\Services\Crm;

use App\Enums\Crm\ProductType;
use App\Models\Crm\CrmCase;

/**
 * Listing titles for a page of cases (the "Product / offer" column of All requests, as in the mockup):
 * one query per listing type, whatever the number of cases.
 */
class CaseListingTitles
{
    /**
     * @param  iterable<CrmCase>  $cases
     * @return array<int, string> case id => listing title (cases without a known listing are left out)
     */
    public function for(iterable $cases): array
    {
        $ids = [];
        foreach ($cases as $case) {
            if ($case->listing_id && ProductType::tryFrom((string) $case->listing_type)?->listingModel() !== null) {
                $ids[$case->listing_type][$case->listing_id] = true;
            }
        }

        $titles = [];
        foreach ($ids as $type => $listingIds) {
            $titles[$type] = ProductType::from($type)->listingModel()::query()->whereIn('id', array_keys($listingIds))->pluck('title', 'id')->all();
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
