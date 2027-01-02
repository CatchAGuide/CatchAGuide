<?php

namespace App\Http\Controllers\Admin\Category;

use App\Domain\CategoryPage\CategoryPageDimension;
use App\Domain\CategoryPage\CategoryPageEntityType;
use App\Domain\CategoryPage\CategoryPageScope;
use App\Http\Controllers\Admin\Category\Concerns\HandlesScopedCategoryContent;
use App\Http\Controllers\Controller;
use App\Models\CategoryEntity;
use App\Models\DestinationFishChart;
use App\Models\DestinationFishSizeLimit;
use App\Models\DestinationFishTimeLimit;
use App\Models\Faq;
use App\Models\Language;
use App\Services\CategoryPage\CategoryPageContentService;
use DB;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Intervention\Image\Facades\Image;
use Illuminate\Database\QueryException;

class AdminCategoryCityController extends Controller
{
    use HandlesScopedCategoryContent;

    public function __construct(
        private CategoryPageContentService $content,
    ) {
    }

    public function index(Request $request)
    {
        $rows = CategoryEntity::cities()->with(['country', 'region'])
            ->when(filled($request->query('q')), fn ($query) => $query->search((string) $request->query('q')))
            ->paginate(25)->withQueryString();
        $languagesByEntity = $this->languagesByEntity($rows->pluck('id'), CategoryPageEntityType::GEO_CITY);

        $data = compact('rows', 'languagesByEntity');
        return view('admin.pages.category.city', $data);
    }

    public function create()
    {
        $form = 'City';
        $route = route('admin.category.city.store');
        $method = '';
        $language = old('language');
        $country_id = old('country_id');
        $region_id = old('region_id');
        $name = old('name');
        $thumbnail = 'https://place-hold.it/300x300';
        $title = old('title');
        $sub_title = old('sub_title');
        $introduction = old('introduction');
        $body = old('body');

        $filter = old('filters');
        $place = $filter['place'] ?? '';
        $placeLat = $filter['placeLat'] ?? '';
        $placeLng = $filter['placeLng'] ?? '';
        $country = $filter['country'] ?? '';
        $city = $filter['city'] ?? '';
        $region = $filter['region'] ?? '';

        $fish_chart = old('fish_chart');
        $fish_avail_title = old('fish_avail_title');
        $fish_avail_intro = old('fish_avail_intro');

        $fish_size_limit = old('fish_size_limit');
        $size_limit_title = old('size_limit_title');
        $size_limit_intro = old('size_limit_intro');

        $fish_time_limit = old('fish_time_limit');
        $time_limit_title = old('time_limit_title');
        $time_limit_intro = old('time_limit_intro');

        $faq = old('faq');
        $faq_title = old('faq_title');

        $countries = CategoryEntity::countries()->orderBy('name', 'ASC')->get();
        $regions = CategoryEntity::regions()->orderBy('name', 'ASC')->get();

        $data = compact('form', 'route', 'method', 'language', 'country_id', 'region_id', 'name', 'thumbnail', 'title', 'sub_title', 'introduction', 'body', 'place', 'placeLat', 'placeLng', 'country',
            'fish_chart', 'fish_avail_title', 'fish_avail_intro',
            'fish_size_limit', 'size_limit_title', 'size_limit_intro',
            'fish_time_limit', 'time_limit_title', 'time_limit_intro',
            'faq', 'faq_title', 'countries', 'regions', 'city', 'region');

        return view('admin.pages.category.form', $data);
    }

    public function store(Request $request)
    {
        $request->validate([
            'country_id' => ['required'],
            'region_id' => ['nullable'],
            'name' => ['required', 'max:255'],
            'title' => ['required', 'max:255'],
            'sub_title' => ['required', 'max:255'],
            'filters' => ['required'],
            'language' => ['required'],
        ]);

        try {
            DB::beginTransaction();

            $slug = $this->slug_format($request->name);
            $webp_path = null;

            if ($request->has('thumbnailImage')) {
                $webp_path = $this->upload_thumbnail($request->thumbnailImage);
            }

            $city = CategoryEntity::cities()->firstOrCreate([
                'country_id' => $request->country_id,
                'region_id' => $request->region_id,
                'slug' => $slug,
            ], [
                'type' => 'city',
                'parent_id' => $request->region_id ?? $request->country_id,
                'name' => $request->name,
                'filters' => $request->filters,
                'thumbnail_path' => $webp_path,
            ]);

            $this->content->upsertEntity(
                CategoryPageEntityType::GEO_CITY,
                $city->id,
                CategoryPageScope::TOURS,
                $request->language,
                $this->legacyContentFields($request),
                collect($request->input('faq', []))->values()->all(),
            );

            DB::commit();

            return redirect()->back()->with('success', __('admin.flash.created', ['item' => __('admin.flash.items.city')]));
        } catch (Exception $e) {
            DB::rollBack();
            return redirect()->back()->withErrors(['message' => 'Ooops Something went wrong. Please reload the page.']);
        } catch (QueryException $e) {
            DB::rollBack();
            return redirect()->back()->withErrors(['message' => 'Ooops Something went wrong. Please reload the page.']);
        }
    }

    public function edit($id)
    {
        $city = CategoryEntity::cities()->with(['country', 'region'])->find($id);

        if (is_null($city)) {
            return redirect()->back();
        }

        $legacy = $this->content->findForEntity(CategoryPageEntityType::GEO_CITY, $city->id, CategoryPageScope::TOURS, 'de')
            ?? $this->content->findForEntity(CategoryPageEntityType::GEO_CITY, $city->id, CategoryPageScope::TOURS, 'en');

        $form = 'City';
        $route = route('admin.category.city.update', $id);
        $method = 'PUT';
        $language = $legacy->language ?? 'de';
        $country_id = $city->country_id;
        $region_id = $city->region_id;
        $name = $city->name;
        $thumbnail = $city->getThumbnailPath();
        $title = $legacy->title ?? '';
        $sub_title = $legacy->sub_title ?? '';
        $introduction = $legacy->introduction ?? '';
        $body = $legacy->content ?? '';

        $filter = $city->filters ?? [];

        $place = $filter['place'] ?? '';
        $placeLat = $filter['placeLat'] ?? '';
        $placeLng = $filter['placeLng'] ?? '';
        $filterCountry = $filter['country'] ?? '';
        $filterCity = $filter['city'] ?? '';
        $filterRegion = $filter['region'] ?? '';

        $fishDataId = $city->legacyId() ?? $city->id;

        $fish_chart = DestinationFishChart::where('destination_id', $fishDataId)->get();
        $fish_avail_title = $legacy->fish_avail_title ?? '';
        $fish_avail_intro = $legacy->fish_avail_intro ?? '';

        $fish_size_limit = DestinationFishSizeLimit::where('destination_id', $fishDataId)->get();
        $size_limit_title = $legacy->size_limit_title ?? '';
        $size_limit_intro = $legacy->size_limit_intro ?? '';

        $fish_time_limit = DestinationFishTimeLimit::where('destination_id', $fishDataId)->get();
        $time_limit_title = $legacy->time_limit_title ?? '';
        $time_limit_intro = $legacy->time_limit_intro ?? '';

        $faq = $this->content->faqsForEntity(CategoryPageEntityType::GEO_CITY, $city->id, CategoryPageScope::TOURS, $language);
        $faq_title = $legacy->faq_title ?? '';

        $countries = CategoryEntity::countries()->orderBy('name', 'ASC')->get();
        $regions = CategoryEntity::regions()->orderBy('name', 'ASC')->get();

        $country = $city->country;
        $region = $city->region;

        $data = compact('form', 'route', 'method', 'language', 'country_id', 'region_id', 'name', 'thumbnail', 'title', 'sub_title', 'introduction', 'body', 'place', 'placeLat', 'placeLng', 'country',
            'fish_chart', 'fish_avail_title', 'fish_avail_intro',
            'fish_size_limit', 'size_limit_title', 'size_limit_intro',
            'fish_time_limit', 'time_limit_title', 'time_limit_intro',
            'faq', 'faq_title',
            'countries', 'regions', 'city', 'region');

        $scopes = CategoryPageScope::forDimension(CategoryPageDimension::CITY);
        $scoped = $this->scopedEditorPayload(
            $this->content,
            CategoryPageEntityType::GEO_CITY,
            $city->id,
            $scopes,
            CategoryPageScope::TOURS,
        );

        return view('admin.pages.category.form', array_merge($data, $scoped, [
            'scopedEditorEnabled' => true,
            'languageDataUrl' => route('admin.category.city.language-data', $city->id),
            'autosaveUrl' => route('admin.category.city.autosave', $city->id),
        ]));
    }

    public function getLanguageData($id)
    {
        $city = CategoryEntity::cities()->find($id);

        if ($city === null) {
            return response()->json(['error' => 'City not found'], 404);
        }

        $scopes = CategoryPageScope::forDimension(CategoryPageDimension::CITY);
        $scope = request('scope', CategoryPageScope::TOURS);

        return response()->json(
            $this->scopedLanguageDataResponse($this->content, CategoryPageEntityType::GEO_CITY, $city->id, $scope)
        );
    }

    public function autosave(Request $request, $id)
    {
        $city = CategoryEntity::cities()->find($id);

        if ($city === null) {
            return response()->json(['error' => 'City not found'], 404);
        }

        return $this->autosaveScopedContent(
            $request,
            $this->content,
            CategoryPageEntityType::GEO_CITY,
            $city->id,
            CategoryPageScope::forDimension(CategoryPageDimension::CITY),
        );
    }

    public function getTranslation(Request $request, $id)
    {
        $language = $request->input('language');
        $city = CategoryEntity::cities()->with(['country', 'region'])->find($id);

        if (!$city) {
            return response()->json(['error' => 'City not found'], 404);
        }

        $translation = $this->content->findForEntity(CategoryPageEntityType::GEO_CITY, $city->id, CategoryPageScope::TOURS, $language);

        if (!$translation) {
            return response()->json([
                'exists' => false,
                'language' => $language,
                'title' => '',
                'sub_title' => '',
                'introduction' => '',
                'content' => '',
                'fish_avail_title' => '',
                'fish_avail_intro' => '',
                'size_limit_title' => '',
                'size_limit_intro' => '',
                'time_limit_title' => '',
                'time_limit_intro' => '',
                'faq_title' => '',
                'fish_chart' => [],
                'fish_size_limit' => [],
                'fish_time_limit' => [],
                'faq' => []
            ]);
        }

        $fishDataId = $city->legacyId() ?? $city->id;
        $fish_chart = DestinationFishChart::where('destination_id', $fishDataId)->get()->toArray();
        $fish_size_limit = DestinationFishSizeLimit::where('destination_id', $fishDataId)->get()->toArray();
        $fish_time_limit = DestinationFishTimeLimit::where('destination_id', $fishDataId)->get()->toArray();
        $faq = $this->content->faqsForEntity(CategoryPageEntityType::GEO_CITY, $city->id, CategoryPageScope::TOURS, $language)->toArray();

        return response()->json([
            'exists' => true,
            'language' => $language,
            'title' => $translation->title,
            'sub_title' => $translation->sub_title,
            'introduction' => $translation->introduction,
            'content' => $translation->content,
            'fish_avail_title' => $translation->fish_avail_title,
            'fish_avail_intro' => $translation->fish_avail_intro,
            'size_limit_title' => $translation->size_limit_title,
            'size_limit_intro' => $translation->size_limit_intro,
            'time_limit_title' => $translation->time_limit_title,
            'time_limit_intro' => $translation->time_limit_intro,
            'faq_title' => $translation->faq_title,
            'fish_chart' => $fish_chart,
            'fish_size_limit' => $fish_size_limit,
            'fish_time_limit' => $fish_time_limit,
            'faq' => $faq
        ]);
    }

    public function update(Request $request, $id)
    {
        $scopes = CategoryPageScope::forDimension(CategoryPageDimension::CITY);

        $rules = [
            'country_id' => ['required'],
            'region_id' => ['nullable'],
            'name' => ['required', 'max:255'],
            'filters' => ['required'],
            'language' => ['required'],
        ];

        if ($request->filled('content_scope')) {
            $rules['content_scope'] = ['required', Rule::in($scopes)];
            $rules['languageSwitch'] = ['required', Rule::in(config('app.locales'))];
            $rules['title'] = 'required|max:255';
            $rules['sub_title'] = 'required|max:255';
        } else {
            $rules['title'] = ['required', 'max:255'];
            $rules['sub_title'] = ['required', 'max:255'];
        }

        $request->validate($rules);

        try {
            DB::beginTransaction();

            $city = CategoryEntity::cities()->findOrFail($id);

            $city->update([
                'country_id' => $request->country_id,
                'region_id' => $request->region_id,
                'parent_id' => $request->region_id ?? $request->country_id,
                'name' => $request->name,
                'slug' => $this->slug_format($request->name),
                'filters' => $request->filters,
            ]);

            if ($request->has('thumbnailImage')) {
                $webp_path = $this->upload_thumbnail($request->thumbnailImage);
                $city->update(['thumbnail_path' => $webp_path]);
            }

            if (! $request->filled('content_scope')) {
                $this->content->upsertEntity(
                    CategoryPageEntityType::GEO_CITY,
                    $city->id,
                    CategoryPageScope::TOURS,
                    $request->language,
                    $this->legacyContentFields($request),
                    collect($request->input('faq', []))->values()->all(),
                );
            }

            $this->saveScopedContent(
                $request,
                $this->content,
                CategoryPageEntityType::GEO_CITY,
                $city->id,
                $scopes,
            );

            $cityId = $city->legacyId() ?? $city->id;

            if ($request->has('fish_chart')) {
                foreach ($request->fish_chart as $key => $value) {
                    $value['language'] = $request->language;
                    if ($value['id'] == 0) {
                        $value['destination_id'] = $cityId;
                        $value['destination_type'] = 'city';
                        unset($value['id']);
                        DestinationFishChart::create($value);
                    } else {
                        DestinationFishChart::whereId($value['id'])->update($value);
                    }
                }
            }

            if ($request->has('fish_size_limit')) {
                foreach ($request->fish_size_limit as $key => $value) {
                    $value['language'] = $request->language;
                    if ($value['id'] == 0) {
                        $value['destination_id'] = $cityId;
                        $value['destination_type'] = 'city';
                        unset($value['id']);
                        DestinationFishSizeLimit::create($value);
                    } else {
                        DestinationFishSizeLimit::whereId($value['id'])->update($value);
                    }
                }
            }

            if ($request->has('fish_time_limit')) {
                foreach ($request->fish_time_limit as $key => $value) {
                    $value['language'] = $request->language;
                    if ($value['id'] == 0) {
                        $value['destination_id'] = $cityId;
                        $value['destination_type'] = 'city';
                        unset($value['id']);
                        DestinationFishTimeLimit::create($value);
                    } else {
                        DestinationFishTimeLimit::whereId($value['id'])->update($value);
                    }
                }
            }

            DB::commit();

            return redirect()->back()->with('success', __('admin.flash.updated', ['item' => __('admin.flash.items.city')]));
        } catch (Exception $e) {
            DB::rollBack();
            return redirect()->back()->withErrors(['message' => 'Ooops Something went wrong. Please reload the page.']);
        } catch (QueryException $e) {
            DB::rollBack();
            return redirect()->back()->withErrors(['message' => 'Ooops Something went wrong. Please reload the page.']);
        }
    }

    public function show()
    {
        //
    }

    public function destroy($id)
    {
        try {
            DB::beginTransaction();

            $city = CategoryEntity::cities()->findOrFail($id);
            $fishDataId = $city->legacyId() ?? $id;

            $this->purgeContent(CategoryPageEntityType::GEO_CITY, $id);
            DestinationFishChart::where('destination_id', $fishDataId)->delete();
            DestinationFishSizeLimit::where('destination_id', $fishDataId)->delete();
            DestinationFishTimeLimit::where('destination_id', $fishDataId)->delete();

            $city->delete();

            DB::commit();
            return redirect()->back()->with('success', __('admin.flash.deleted', ['item' => __('admin.flash.items.city')]));
        } catch (Exception $e) {
            DB::rollBack();
            return redirect()->back()->withErrors(['message' => 'Error deleting city']);
        }
    }

    public function upload_thumbnail($thumbnailImage)
    {
        $thumbnail_path = $thumbnailImage->store('public');
        $imagePath = Storage::disk()->path($thumbnail_path);

        $image = Image::make($imagePath);
        $image->resize(1600, 1200, function ($constraint) {
            $constraint->aspectRatio();
            $constraint->upsize();
        });
        $webpImageName = pathinfo($thumbnail_path, PATHINFO_FILENAME) . '.webp';
        $webpImage = $image->encode('webp', 75);

        $webp_path = 'blog/city/';

        if (!Storage::disk('public_path')->exists($webp_path)) {
            Storage::disk('public_path')->makeDirectory($webp_path);
        }

        $webp_path .= $webpImageName;

        Storage::disk('public_path')->put($webp_path, $webpImage->encoded);
        $webpImage->save(public_path($webp_path));

        return $webp_path;
    }

    public function slug_format($value)
    {
        return str_replace(' ', '-', strtolower($value));
    }

    /**
     * @return array{title: string, sub_title: string, introduction: string, content: string, faq_title: string, fish_avail_title: string, fish_avail_intro: string, size_limit_title: string, size_limit_intro: string, time_limit_title: string, time_limit_intro: string}
     */
    private function legacyContentFields(Request $request): array
    {
        return [
            'title' => $request->input('title', ''),
            'sub_title' => $request->input('sub_title', ''),
            'introduction' => $request->input('introduction', ''),
            'content' => $request->input('body', ''),
            'faq_title' => $request->input('faq_title', ''),
            'fish_avail_title' => $request->input('fish_avail_title', ''),
            'fish_avail_intro' => $request->input('fish_avail_intro', ''),
            'size_limit_title' => $request->input('size_limit_title', ''),
            'size_limit_intro' => $request->input('size_limit_intro', ''),
            'time_limit_title' => $request->input('time_limit_title', ''),
            'time_limit_intro' => $request->input('time_limit_intro', ''),
        ];
    }

    private function purgeContent(string $entityType, int|string $sourceId): void
    {
        Language::query()
            ->where('source_id', (string) $sourceId)
            ->where('type', $entityType)
            ->delete();

        Faq::query()
            ->where('source_id', $sourceId)
            ->where('page', CategoryPageEntityType::faqPageKey($entityType))
            ->delete();
    }
}
