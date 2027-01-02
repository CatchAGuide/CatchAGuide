<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;

/**
 * Admin search for listing attributes with a German `name` and an English `name_en` (methods, target fish).
 */
trait SearchableByName
{
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $like = '%'.addcslashes(trim($term), '%_\\').'%';

        return $query->where(fn (Builder $w) => $w->where('name', 'like', $like)->orWhere('name_en', 'like', $like));
    }
}
