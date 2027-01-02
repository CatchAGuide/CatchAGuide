<?php

namespace Tests\Feature\Backoffice;

use App\Models\Employee;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * The admin WYSIWYG is Jodit (MIT), self-hosted, behind the RichEditor adapter
 * (public/assets/admin/js/rich-editor.js), which loads Jodit only on pages with an editor.
 * CKEditor 4 from the public CDN showed a "not secure" banner in every editor and must not come back.
 */
class RichEditorTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config(['backoffice.enabled' => true, 'app.url' => 'http://cag.local']);
        URL::forceRootUrl('http://cag.local');
        $this->actingAs(Employee::factory()->create(['name' => 'Editor '.Str::random(6)]), 'employees');
    }

    public function test_no_view_loads_ckeditor_or_calls_its_global(): void
    {
        $offenders = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views'))) as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            if (str_contains($source, 'cdn.ckeditor.com') || str_contains($source, 'CKEDITOR.')) {
                $offenders[] = str_replace(resource_path('views'), '', $file->getPathname());
            }
        }

        $this->assertSame([], $offenders);
    }

    public function test_the_editor_files_are_self_hosted(): void
    {
        foreach (['vendor/jodit/jodit.fat.min.js', 'vendor/jodit/jodit.fat.min.css', 'assets/admin/js/rich-editor.js'] as $path) {
            $this->assertFileExists(public_path($path));
        }

        $adapter = (string) file_get_contents(public_path('assets/admin/js/rich-editor.js'));
        foreach ([
            'class AssetLoader', 'class RichEditorRegistry', 'class RichEditorInstance', 'class HtmlFormatter',
            'class StylesControl', 'class ContentCheck', 'class DraftStore', 'class TypingShortcuts',
            'class ImageUpload', 'class LinkList', 'suggestFromText', 'Jodit.atom', "'openImageProperties'", "setAttribute('loading', 'lazy')", 'X-CSRF-TOKEN',
            'IntersectionObserver', "'instanceReady'", 'getData()', 'setData(html)',
            'updateElement()', 'destroy()',
            // No CDN at run time: Jodit would load Ace and js-beautify from cdnjs otherwise.
            "sourceEditor: 'area'", 'beautifyHTMLCDNUrlsJS: []',
            // Images by URL only; Word paste cleaned (Jodit's "Clean" action).
            'insertImageAsBase64URI: false', "defaultActionOnPasteFromWord: 'insert_as_text'",
            // Web / Google Docs paste keeps structure but drops fonts, colours and classes (CKEditor's content filter).
            "defaultActionOnPaste: 'insert_clear_html'",
            // Drafts are never kept for pop-ups (the reply modals are reused for different people).
            ".closest('.modal, dialog')",
        ] as $needle) {
            $this->assertStringContainsString($needle, $adapter);
        }
        $this->assertStringNotContainsString('cdnjs', $adapter);
    }

    public function test_admin_pages_in_both_shells_load_the_editor_lazily(): void
    {
        foreach (['backoffice', 'admin'] as $shell) {
            $this->get("/{$shell}/faq/create/home")->assertOk()
                // Versioned by file time, so a deploy never leaves staff on a cached old editor.
                ->assertSee('assets/admin/js/rich-editor.js?v='.filemtime(public_path('assets/admin/js/rich-editor.js')), false)
                ->assertSee('data-jodit-js="'.asset('vendor/jodit/jodit.fat.min.js').'?v='.filemtime(public_path('vendor/jodit/jodit.fat.min.js')).'"', false)
                ->assertSee('data-jodit-css="'.asset('vendor/jodit/jodit.fat.min.css').'?v='.filemtime(public_path('vendor/jodit/jodit.fat.min.css')).'"', false)
                ->assertDontSee('<script src="'.asset('vendor/jodit/jodit.fat.min.js').'"', false)
                ->assertSee('RichEditor.replace', false)
                ->assertDontSee('cdn.ckeditor.com', false);
        }
    }

    public function test_the_editor_copy_follows_the_admin_language(): void
    {
        foreach (['en' => 'Heading :level', 'de' => 'Überschrift :level'] as $locale => $heading) {
            app()->setLocale($locale);
            $copy = __('admin.rich_editor');
            $this->assertSame($heading, $copy['heading']);
            $this->assertArrayHasKey('ins', $copy['style_names']);
        }

        $en = array_keys(__('admin.rich_editor', [], 'en'));
        $de = array_keys(__('admin.rich_editor', [], 'de'));
        $this->assertSame($en, $de);

        app()->setLocale('de');
        $this->get('/backoffice/faq/create/home')->assertOk()
            ->assertSee(e(json_encode(__('admin.rich_editor'))), false);
    }
}
