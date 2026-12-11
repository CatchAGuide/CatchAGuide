<?php

namespace Tests\Feature\Legal;

use App\Enums\LegalPage;
use App\Http\Middleware\DDoSProtectionMiddleware;
use App\Models\Employee;
use App\Models\TermsSection;
use App\Models\TermsSectionTranslation;
use App\Services\Legal\LegalPageStaticImporter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'http://localhost']);
        URL::forceRootUrl('http://localhost');

        $this->withoutMiddleware([ThrottleRequests::class, DDoSProtectionMiddleware::class]);

        // Start every test from empty legal tables (rolled back afterwards).
        TermsSection::query()->delete();
    }

    public function test_admin_lists_only_the_sections_of_the_selected_page(): void
    {
        $this->section(LegalPage::Terms, 'Haftung');
        $this->section(LegalPage::Imprint, 'Impressum-Abschnitt');

        $this->actingAs(Employee::factory()->create(), 'employees')
            ->get(route('admin.terms.index', ['legalPage' => 'imprint']))
            ->assertOk()
            ->assertSee('Impressum-Abschnitt')
            ->assertDontSee('Haftung');
    }

    public function test_admin_index_defaults_to_terms_and_sidebar_has_the_three_submenu_items(): void
    {
        $this->section(LegalPage::Terms, 'Haftung');

        $this->actingAs(Employee::factory()->create(), 'employees')
            ->get(route('admin.terms.index'))
            ->assertOk()
            ->assertSee('Haftung')
            ->assertSee(route('admin.terms.index', ['legalPage' => 'terms']), false)
            ->assertSee(route('admin.terms.index', ['legalPage' => 'privacy']), false)
            ->assertSee(route('admin.terms.index', ['legalPage' => 'imprint']), false);
    }

    public function test_unknown_legal_page_is_not_found(): void
    {
        $this->actingAs(Employee::factory()->create(), 'employees')
            ->get('/admin/terms/cookies/create')
            ->assertNotFound();
    }

    public function test_admin_creates_a_section_on_the_given_page(): void
    {
        $this->actingAs(Employee::factory()->create(), 'employees')
            ->post(route('admin.terms.store'), [
                'page' => 'imprint',
                'language' => 'de',
                'title' => 'Impressum',
                'content' => '<p>Catch A Guide UG</p>',
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.terms.index', ['legalPage' => 'imprint']));

        $section = TermsSection::forPage(LegalPage::Imprint)->with('translations')->sole();
        $this->assertSame('Impressum', $section->translationFor('de')->title);
    }

    public function test_admin_edits_an_imprint_section(): void
    {
        $section = $this->section(LegalPage::Imprint, 'Impressum', '<p>Alt</p>');

        $this->actingAs(Employee::factory()->create(), 'employees')
            ->put(route('admin.terms.update', $section), [
                'language' => 'de',
                'title' => 'Impressum',
                'content' => '<p>Neu</p>',
                'is_active' => 1,
            ])
            ->assertRedirect();

        $this->assertSame('<p>Neu</p>', $section->fresh()->translationFor('de')->content);
        $this->assertSame(LegalPage::Imprint, $section->fresh()->page);
    }

    public function test_reorder_only_swaps_within_the_same_page(): void
    {
        $terms = $this->section(LegalPage::Terms, 'T', sortOrder: 1);
        $imprint = $this->section(LegalPage::Imprint, 'I', sortOrder: 2);

        $this->actingAs(Employee::factory()->create(), 'employees')
            ->post(route('admin.terms.reorder'), ['id' => $imprint->id, 'direction' => 'up'])
            ->assertRedirect();

        $this->assertSame(1, $terms->fresh()->sort_order);
        $this->assertSame(2, $imprint->fresh()->sort_order);
    }

    public function test_move_up_swaps_with_the_section_directly_above(): void
    {
        $first = $this->section(LegalPage::Privacy, 'A', sortOrder: 1);
        $second = $this->section(LegalPage::Privacy, 'B', sortOrder: 2);
        $third = $this->section(LegalPage::Privacy, 'C', sortOrder: 3);

        $this->actingAs(Employee::factory()->create(), 'employees')
            ->post(route('admin.terms.reorder'), ['id' => $third->id, 'direction' => 'up'])
            ->assertRedirect();

        $this->assertSame(1, $first->fresh()->sort_order);
        $this->assertSame(3, $second->fresh()->sort_order);
        $this->assertSame(2, $third->fresh()->sort_order);
    }

    public function test_imprint_page_shows_the_admin_sections(): void
    {
        $this->section(LegalPage::Imprint, 'Impressum', '<p>Bearbeiteter Impressumstext</p>');
        $this->section(LegalPage::Imprint, 'Versteckt', '<p>Inaktiv</p>', active: false);

        $this->get(route('law.imprint'))
            ->assertOk()
            ->assertSee('Bearbeiteter Impressumstext', false)
            ->assertDontSee('Inaktiv');
    }

    public function test_imprint_page_falls_back_to_the_static_text_without_sections(): void
    {
        $this->get(route('law.imprint'))
            ->assertOk()
            ->assertSee('HRB96629');
    }

    public function test_privacy_page_shows_the_admin_sections_with_a_contents_sidebar(): void
    {
        $this->section(LegalPage::Privacy, 'Erster Abschnitt', '<p>Eins</p>', sortOrder: 1);
        $this->section(LegalPage::Privacy, 'Zweiter Abschnitt', '<p>Zwei</p>', sortOrder: 2);

        $this->get(route('law.data-protection'))
            ->assertOk()
            ->assertSeeInOrder(['Erster Abschnitt', 'Zweiter Abschnitt'])
            ->assertSee('id="termsToc"', false);
    }

    public function test_terms_page_ignores_privacy_and_imprint_sections(): void
    {
        config(['terms.dynamic_enabled' => true]);
        $this->section(LegalPage::Terms, 'Haftung', '<p>AGB-Text</p>');
        $this->section(LegalPage::Imprint, 'Impressum', '<p>Impressumstext</p>');

        $this->get(route('law.agb'))
            ->assertOk()
            ->assertSee('AGB-Text', false)
            ->assertDontSee('Impressumstext');
    }

    public function test_importer_copies_the_static_text_once(): void
    {
        $importer = app(LegalPageStaticImporter::class);

        $this->assertSame(1, $importer->importIfEmpty(LegalPage::Imprint));
        $this->assertSame(0, $importer->importIfEmpty(LegalPage::Imprint));

        $privacy = $importer->importIfEmpty(LegalPage::Privacy);
        $this->assertGreaterThan(1, $privacy);

        $imprint = TermsSection::forPage(LegalPage::Imprint)->with('translations')->sole();
        $this->assertStringContainsString('HRB96629', $imprint->translationFor('de')->content);
        $this->assertStringContainsString('HRB96629', $imprint->translationFor('en')->content);
        $this->assertStringContainsString('href="/notice-and-takedown"', $imprint->translationFor('de')->content);
    }

    private function section(
        LegalPage $page,
        string $title,
        string $content = '<p>Text</p>',
        bool $active = true,
        int $sortOrder = 1,
    ): TermsSection {
        $section = TermsSection::create(['page' => $page->value, 'sort_order' => $sortOrder, 'is_active' => $active]);

        TermsSectionTranslation::create([
            'terms_section_id' => $section->id,
            'language' => 'de',
            'title' => $title,
            'content' => $content,
        ]);

        return $section;
    }
}
