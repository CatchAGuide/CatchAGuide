<?php

namespace App\Http\Controllers\Admin;

use App\Enums\LegalPage;
use App\Helpers\TranslationHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreTermsSectionRequest;
use App\Http\Requests\Admin\UpdateTermsSectionRequest;
use App\Models\TermsSection;
use App\Models\TermsSectionTranslation;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AdminTermsSectionController extends Controller
{
    private array $languages = ['de', 'en'];

    public function index(?string $legalPage = null)
    {
        $legalPage = LegalPage::from($legalPage ?? LegalPage::Terms->value);

        $sections = TermsSection::forPage($legalPage)
            ->with('translations')
            ->ordered()
            ->get();

        return view('admin.pages.terms.index', [
            'sections' => $sections,
            'legalPage' => $legalPage,
        ]);
    }

    public function create(string $legalPage)
    {
        $legalPage = LegalPage::from($legalPage);

        return view('admin.pages.terms.form', [
            'section' => null,
            'translation' => null,
            'language' => 'de',
            'legalPage' => $legalPage,
            'route' => route('admin.terms.store'),
            'method' => 'POST',
            'pageTitle' => __('admin.legal_pages.create_title', ['page' => $legalPage->adminLabel()]),
        ]);
    }

    public function store(StoreTermsSectionRequest $request)
    {
        $data = $request->validated();

        try {
            DB::beginTransaction();

            $legalPage = LegalPage::from($data['page']);
            $sortOrder = $data['sort_order'] ?? ((int) TermsSection::forPage($legalPage)->max('sort_order') + 1);

            $section = TermsSection::create([
                'page' => $legalPage->value,
                'sort_order' => $sortOrder,
                'is_active' => $data['is_active'] ?? true,
            ]);

            TermsSectionTranslation::create([
                'terms_section_id' => $section->id,
                'language' => $data['language'],
                'title' => $data['title'],
                'content' => $data['content'],
            ]);

            $this->autoTranslate($section, $data['language'], $data['title'], $data['content']);

            DB::commit();

            return redirect()
                ->route('admin.terms.index', ['legalPage' => $legalPage->value])
                ->with('success', __('admin.legal_pages.flash.created'));
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Terms section store failed', ['message' => $e->getMessage()]);

            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['message' => 'Something went wrong. Please try again.']);
        }
    }

    public function edit(TermsSection $termsSection)
    {
        $language = request('language', 'de');
        $translation = $termsSection->translationFor($language);

        return view('admin.pages.terms.form', [
            'section' => $termsSection,
            'translation' => $translation,
            'language' => $language,
            'legalPage' => $termsSection->page,
            'route' => route('admin.terms.update', $termsSection),
            'method' => 'PUT',
            'pageTitle' => __('admin.legal_pages.edit_title', ['page' => $termsSection->page->adminLabel()]),
        ]);
    }

    public function update(UpdateTermsSectionRequest $request, TermsSection $termsSection)
    {
        $data = $request->validated();

        try {
            DB::beginTransaction();

            $termsSection->update([
                'is_active' => $data['is_active'] ?? $termsSection->is_active,
                'sort_order' => $data['sort_order'] ?? $termsSection->sort_order,
            ]);

            TermsSectionTranslation::updateOrCreate(
                [
                    'terms_section_id' => $termsSection->id,
                    'language' => $data['language'],
                ],
                [
                    'title' => $data['title'],
                    'content' => $data['content'],
                ]
            );

            DB::commit();

            return redirect()
                ->route('admin.terms.edit', ['termsSection' => $termsSection, 'language' => $data['language']])
                ->with('success', __('admin.legal_pages.flash.updated'));
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Terms section update failed', ['message' => $e->getMessage()]);

            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['message' => 'Something went wrong. Please try again.']);
        }
    }

    public function destroy(TermsSection $termsSection)
    {
        $termsSection->delete();

        return back()->with('success', __('admin.legal_pages.flash.deleted'));
    }

    public function reorder(Request $request)
    {
        $request->validate([
            'id' => ['required', 'integer', 'exists:terms_sections,id'],
            'direction' => ['required', 'string', 'in:up,down'],
        ]);

        $section = TermsSection::findOrFail($request->id);
        // The direct neighbour above/below (no ->ordered() here: its ASC sort would win
        // over the DESC one and "up" would swap with the first section).
        $swapWith = TermsSection::forPage($section->page)
            ->when($request->direction === 'up', function ($query) use ($section) {
                return $query->where('sort_order', '<', $section->sort_order)
                    ->orderByDesc('sort_order')
                    ->orderByDesc('id');
            }, function ($query) use ($section) {
                return $query->where('sort_order', '>', $section->sort_order)
                    ->orderBy('sort_order')
                    ->orderBy('id');
            })
            ->first();

        if (!$swapWith) {
            return back()->with('success', __('admin.legal_pages.flash.edge'));
        }

        $currentOrder = $section->sort_order;
        $section->update(['sort_order' => $swapWith->sort_order]);
        $swapWith->update(['sort_order' => $currentOrder]);

        return back()->with('success', __('admin.legal_pages.flash.reordered'));
    }

    public function getTranslation(Request $request, TermsSection $termsSection)
    {
        $language = $request->input('language', 'de');
        $translation = $termsSection->translationFor($language);

        if (!$translation) {
            return response()->json([
                'exists' => false,
                'language' => $language,
                'title' => '',
                'content' => '',
            ]);
        }

        return response()->json([
            'exists' => true,
            'language' => $language,
            'title' => $translation->title,
            'content' => $translation->content,
        ]);
    }

    private function autoTranslate(TermsSection $section, string $fromLanguage, string $title, string $content): void
    {
        foreach ($this->languages as $toLanguage) {
            if ($toLanguage === $fromLanguage) {
                continue;
            }

            $exists = TermsSectionTranslation::where('terms_section_id', $section->id)
                ->where('language', $toLanguage)
                ->exists();

            if ($exists) {
                continue;
            }

            try {
                $translated = TranslationHelper::batchTranslate(
                    [
                        'title' => $title,
                        'content' => $content,
                    ],
                    $toLanguage,
                    $fromLanguage,
                    'terms'
                );

                TermsSectionTranslation::create([
                    'terms_section_id' => $section->id,
                    'language' => $toLanguage,
                    'title' => $translated['title'] ?? $title,
                    'content' => $translated['content'] ?? $content,
                ]);
            } catch (Exception $e) {
                Log::error('Terms section auto-translate failed', [
                    'section_id' => $section->id,
                    'from' => $fromLanguage,
                    'to' => $toLanguage,
                    'message' => $e->getMessage(),
                ]);

                // Fallback: copy source text so the other language row exists for editing
                TermsSectionTranslation::create([
                    'terms_section_id' => $section->id,
                    'language' => $toLanguage,
                    'title' => $title,
                    'content' => $content,
                ]);
            }
        }
    }
}
