<?php

namespace App\Services\Backoffice\EditorLinks;

/**
 * What kind of page a link target is, from its sitemap section and path; shown in grey next to it
 * in the editor's link list (copy: admin.rich_editor.link_kinds.*).
 */
final class EditorLinkKind
{
    public static function for(string $section, string $path): string
    {
        return match ($section) {
            'tours' => 'tour',
            'holidays' => str_starts_with($path, '/vacations/trips/') ? 'trip' : 'camp',
            'facets-global' => str_starts_with($path, '/targets') ? 'target' : 'destination',
            'facets-tours' => match (true) {
                str_starts_with($path, '/guidings/targets') => 'tours_target',
                str_starts_with($path, '/guidings/methods') => 'tours_method',
                default => 'tours_country',
            },
            'geo-tours' => 'tours_region',
            'facets-holidays' => str_contains($path, '/targets') ? 'holidays_target' : 'holidays_country',
            'magazine' => match (true) {
                substr_count(trim($path, '/'), '/') === 0 && ! in_array(trim($path, '/'), ['angelmagazin', 'fishing-magazine'], true) => 'guide_article',
                str_contains($path, '/categories/') => 'magazine_category',
                default => 'magazine',
            },
            default => 'page',
        };
    }
}
