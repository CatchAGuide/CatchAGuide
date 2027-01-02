<?php

namespace Tests\Feature\Backoffice;

use App\Models\Employee;
use App\Models\Faq;
use App\Models\Payment;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The old admin pages follow the admin language: in English none of their labels, headers,
 * buttons or placeholders is German (they used to be hard-coded), in both shells.
 *
 * Only whole labels count (the full text of a header, label, button, heading or breadcrumb, or a
 * whole placeholder/title), so German content from the database, such as FAQ answers, post titles
 * or category names in table cells, doesn't trip it.
 */
class AdminLegacyPagesLanguageTest extends TestCase
{
    use DatabaseTransactions;

    private const GERMAN_LABELS = [
        'Speichern', 'Abbrechen', 'abbrechen', 'Aktionen', 'Zurück', 'Löschen', 'Erstellen', 'Vorname', 'Nachname', 'Geburtstag',
        'Straße', 'PLZ', 'Stadt', 'Telefonnummer', 'Email Adresse', 'E-Mail Adresse', 'Passwort', 'Sprache', 'Sprachen', 'Titel',
        'Inhalt', 'Kategorie', 'Autor', 'Frage', 'Antwort', 'Verwaltung', 'Mitarbeiter', 'Kunden', 'Kunde', 'Adresse', 'Steuer-ID',
        'Keine Steuer-ID vorhanden', 'Umsatzsteuer-Identifikationsnummer', 'Über mich', 'Lieblingsfisch', 'Anglererfahrung',
        'Bar vor Ort', 'Überweisung', 'Bankverbindung', 'Kunden löschen', 'Beitrag erstellen', 'Mitarbeiter erstellen',
        'FAQ Erstellen', 'Name des Guidings', 'Preis pro Person', 'Preis 2 Personen', 'Preis 3 Personen', 'Gewässer', 'Dauer',
        'Beschreibung', 'Zielfisch', 'Zahlungen', 'Profilbild', 'Kein Bild',
    ];

    public function test_old_admin_pages_have_no_german_labels_in_english(): void
    {
        config(['backoffice.enabled' => true]);
        $this->actingAs(Employee::factory()->create(), 'employees');

        $failures = [];
        $checked = 0;
        foreach (['admin', 'backoffice'] as $shell) {
            foreach ($this->pages() as $path) {
                $response = $this->withSession(['locale' => 'en'])->get("/{$shell}/{$path}");
                if ($response->getStatusCode() !== 200) {
                    $failures[] = "{$shell}/{$path}: HTTP ".$response->getStatusCode();

                    continue;
                }
                $checked++;
                $found = $this->germanLabels($response->getContent());
                if ($found !== []) {
                    $failures[] = "{$shell}/{$path}: ".implode(', ', $found);
                }
            }
        }

        $this->assertGreaterThan(20, $checked);
        $this->assertSame([], $failures, 'German labels on English admin pages: '.implode(' | ', $failures));
    }

    /**
     * @return list<string>
     */
    private function pages(): array
    {
        $pages = [
            'customers', 'employees', 'employees/create', 'employees/trashed', 'guides', 'blog/categories', 'blog/threads',
            'blog/threads/create', 'newblog/threads', 'newblog/threads/create', 'faq/home', 'faq/create/home',
            'page-attribute/en', 'category/country', 'category/region', 'category/city', 'guidings',
        ];

        $customer = User::query()->latest('id')->value('id');
        $guide = User::query()->whereVerifiedGuide()->latest('id')->value('id');
        $employee = Employee::query()->latest('id')->value('id');
        $payment = Payment::query()->whereHas('user')->latest('id')->value('id');
        $thread = Thread::query()->latest('id')->value('id');
        $faq = Faq::query()->whereNotNull('page')->latest('id')->first();

        $pages[] = $customer ? "customers/{$customer}/edit" : null;
        $pages[] = $guide ? "guides/{$guide}/edit" : null;
        $pages[] = $guide ? "guides/{$guide}" : null;
        $pages[] = $employee ? "employees/{$employee}/edit" : null;
        $pages[] = $payment ? "payments/showoutpayments/{$payment}" : null;
        $pages[] = $thread ? "blog/threads/{$thread}/edit" : null;
        $pages[] = $faq ? "faq/edit/{$faq->id}/{$faq->page}" : null;

        return array_values(array_filter($pages));
    }

    /**
     * @return list<string>
     */
    private function germanLabels(string $html): array
    {
        $html = preg_replace('#<script\b.*?</script>#is', '', $html);
        $found = [];
        foreach (self::GERMAN_LABELS as $label) {
            $quoted = preg_quote($label, '#');
            // Labels live in headers, form labels, buttons, headings and breadcrumbs; table cells hold data.
            $asLabel = '#<(th|label|button|h[1-6]|strong)\b[^>]*>\s*'.$quoted.'\s*<#u';
            $asLink = '#<a\b[^>]*(class="[^"]*btn[^"]*"|href="\#")[^>]*>\s*'.$quoted.'\s*<#u';
            if (preg_match($asLabel, $html) || preg_match($asLink, $html) || preg_match('#(placeholder|title)="'.$quoted.'"#u', $html)) {
                $found[] = $label;
            }
        }

        return array_values(array_unique($found));
    }
}
