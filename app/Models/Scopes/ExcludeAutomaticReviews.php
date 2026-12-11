<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Hides system-generated "successfully completed fishing tour" reviews (is_automatic = true)
 * everywhere Review is queried: tour pages, guide averages, catalog rating sort, cards, maps,
 * testimonials. The rows stay in the database; admin listings opt out with
 * Review::withAutomatic().
 */
class ExcludeAutomaticReviews implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $column = $model->qualifyColumn('is_automatic');

        $builder->where(function (Builder $query) use ($column) {
            $query->where($column, false)->orWhereNull($column);
        });
    }
}
