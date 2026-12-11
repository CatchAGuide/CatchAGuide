<?php

namespace App\Enums;

/**
 * The legal pages whose text is managed in Admin › Terms & Conditions.
 * Each value is stored in `terms_sections.page`.
 */
enum LegalPage: string
{
    case Terms = 'terms';
    case Privacy = 'privacy';
    case Imprint = 'imprint';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** Admin-facing label (sidebar submenu, page titles). */
    public function adminLabel(): string
    {
        return __('admin.legal_pages.pages.' . $this->value);
    }

    /** Name of the public route that renders this page. */
    public function publicRouteName(): string
    {
        return match ($this) {
            self::Terms => 'law.agb',
            self::Privacy => 'law.data-protection',
            self::Imprint => 'law.imprint',
        };
    }
}
