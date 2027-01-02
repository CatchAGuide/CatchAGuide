<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SpecialOfferRequest;
use App\Models\SpecialOffer;
use App\Support\AdminListingStats;
use App\Services\SpecialOffer\SpecialOfferDataProcessor;
use App\Services\SpecialOffer\SpecialOfferSeoService;
use App\Services\SpecialOffer\SpecialOfferCacheService;
use App\Services\Media\ListingGalleryImageProcessor;
use App\Services\Media\ListingMediaRelocator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Exception;

class SpecialOffersController extends Controller
{
    public function __construct(
        private SpecialOfferDataProcessor $dataProcessor,
        private ListingGalleryImageProcessor $galleryProcessor,
        private ListingMediaRelocator $mediaRelocator,
        private SpecialOfferSeoService $seoService,
        private SpecialOfferCacheService $cacheService
    ) {}

    /**
     * Display a listing of the resource with caching
     */
    public function index()
    {
        $specialOffers = SpecialOffer::with(['user.information', 'employee'])
            ->orderByDesc('id')
            ->get();
        $listingStats = AdminListingStats::cardsForStatusListings($specialOffers, 'Total offers');

        return view('admin.pages.special-offers.index', compact('specialOffers', 'listingStats'));
    }

    /**
     * Show the form for creating a new resource with cached form data
     */
    public function create()
    {
        $formData = [
            'is_update' => 0,
            'status' => 'active'
        ];
        
        $cachedFormData = $this->cacheService->getFormData();
        
        return view('admin.pages.special-offers.create', array_merge([
            'formData' => $formData,
            'targetRedirect' => route('admin.special-offers.index'),
        ], $cachedFormData));
    }

    /**
     * Store a newly created resource in storage using services
     */
    public function store(SpecialOfferRequest $request)
    {
        $isDraft = $request->input('is_draft') == '1';

        try {

            // Process form data using service
            $specialOfferData = $this->dataProcessor->processRequestData($request);
            $specialOfferData['status'] = $isDraft ? 'draft' : 'active';
            $specialOfferData['slug'] = $this->seoService->generateSlug($request->title ?? 'Untitled');

            // Process images
            $imageData = $this->galleryProcessor->process($request, 'special_offer', $specialOfferData['slug'], null);
            
            if ($imageData) {
                $specialOfferData['thumbnail_path'] = $imageData['thumbnail_path'];
                $specialOfferData['gallery_images'] = $imageData['gallery_images'];
            } elseif ($request->has('thumbnail_path') && !empty($request->input('thumbnail_path'))) {
                // Handle case where no new images uploaded but thumbnail_path was updated
                $specialOfferData['thumbnail_path'] = $request->input('thumbnail_path');
            }

            // Create special offer
            $specialOffer = SpecialOffer::create($specialOfferData);

            // Move images from temp directory to final directory if they were created
            if ($imageData && $specialOffer->id) {
                $updatedImageData = $this->mediaRelocator->promoteForListing('special_offer', $specialOffer->id, $imageData);
                $specialOffer->update([
                    'gallery_images' => $updatedImageData['gallery_images'],
                    'thumbnail_path' => $updatedImageData['thumbnail_path']
                ]);
                $specialOffer->refresh();
            }

            $this->galleryProcessor->trashPendingDeletesForGallery($specialOffer->gallery_images, $specialOffer->thumbnail_path);

            $this->syncSpecialOfferRelationships($specialOffer, $request);

            // Clear caches
            $this->cacheService->clearAllCaches();

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $isDraft ? 'Draft saved successfully!' : 'Special offer created successfully!',
                    'special_offer_id' => $specialOffer->id,
                    'redirect_url' => $request->input('target_redirect') ?? route('admin.special-offers.index'),
                ]);
            }

            return redirect()->route('admin.special-offers.index')
                ->with('success', __('admin.flash.created', ['item' => __('admin.flash.items.special_offer')]));
        } catch (Exception $e) {
            Log::error('SpecialOffersController::store - Error creating special offer', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Error creating special offer: ' . $e->getMessage()
                ], 500);
            }

            return redirect()->back()
                ->withInput()
                ->with('error', __('admin.flash.create_failed', ['item' => __('admin.flash.items.special_offer'), 'error' => $e->getMessage()]));
        }
    }

    /**
     * Display the specified resource with caching
     */
    public function show(SpecialOffer $specialOffer)
    {
        $specialOffer = $this->cacheService->getSpecialOffer($specialOffer->id);
        if (!$specialOffer) {
            abort(404);
        }

        return view('admin.pages.special-offers.show', compact('specialOffer'));
    }

    /**
     * Show the form for editing the specified resource with cached data
     */
    public function edit(SpecialOffer $specialOffer)
    {
        $formData = $this->dataProcessor->prepareEditFormData($specialOffer);
        $cachedFormData = $this->cacheService->getFormData();
        
        return view('admin.pages.special-offers.edit', array_merge([
            'specialOffer' => $specialOffer,
            'formData' => $formData,
            'targetRedirect' => route('admin.special-offers.index'),
        ], $cachedFormData));
    }

    /**
     * Update the specified resource in storage using services
     */
    public function update(SpecialOfferRequest $request, SpecialOffer $specialOffer)
    {
        $isDraft = $request->input('is_draft') == '1';

        try {

            // Process form data using service
            $specialOfferData = $this->dataProcessor->processRequestData($request, $specialOffer);
            $specialOfferData['status'] = $isDraft ? 'draft' : 'active';
            
            // Slug is set once at creation and must stay stable afterward for SEO —
            // only backfill it here if a legacy record is missing one.
            if (blank($specialOffer->slug)) {
                $specialOfferData['slug'] = $this->seoService->generateSlug($request->title ?: $specialOffer->title, $specialOffer->id);
            }

            // Process images
            $imageData = $this->galleryProcessor->process($request, 'special_offer', $specialOffer->slug, $specialOffer->id);
            
            if ($imageData) {
                $specialOfferData['thumbnail_path'] = $imageData['thumbnail_path'];
                $specialOfferData['gallery_images'] = $imageData['gallery_images'];
            } elseif ($request->has('thumbnail_path') && !empty($request->input('thumbnail_path'))) {
                // Handle case where no new images uploaded but thumbnail_path was updated
                $requestedThumbnail = $request->input('thumbnail_path');
                
                // Extract relative path from full URL if needed
                if (filter_var($requestedThumbnail, FILTER_VALIDATE_URL)) {
                    $parsedUrl = parse_url($requestedThumbnail);
                    $requestedThumbnail = ltrim($parsedUrl['path'] ?? '', '/');
                }
                $requestedThumbnail = ltrim($requestedThumbnail, '/');
                
                // Verify the thumbnail exists in existing gallery images
                $existingImages = json_decode($request->input('existing_images', '[]'), true) ?? [];
                $normalizedExisting = array_map(function($img) {
                    return ltrim($img, '/');
                }, $existingImages);
                
                $foundThumbnail = null;
                foreach ($existingImages as $existingImage) {
                    $normalizedExistingImage = ltrim($existingImage, '/');
                    $normalizedRequested = ltrim($requestedThumbnail, '/');
                    
                    if ($normalizedExistingImage === $normalizedRequested || 
                        basename($normalizedExistingImage) === basename($normalizedRequested)) {
                        $foundThumbnail = $existingImage;
                        break;
                    }
                }
                
                if ($foundThumbnail) {
                    $specialOfferData['thumbnail_path'] = $foundThumbnail;
                } else {
                    Log::warning('Requested thumbnail not found in existing images', [
                        'requested' => $requestedThumbnail,
                        'existing_images' => $existingImages
                    ]);
                }
            }

            // Update special offer
            $specialOffer->update($specialOfferData);

            // Move images from temp directory to final directory if they were created
            if ($imageData) {
                $updatedImageData = $this->mediaRelocator->promoteForListing('special_offer', $specialOffer->id, $imageData);
                $specialOffer->update([
                    'gallery_images' => $updatedImageData['gallery_images'],
                    'thumbnail_path' => $updatedImageData['thumbnail_path']
                ]);
            }

            $this->galleryProcessor->trashPendingDeletesForGallery($specialOffer->gallery_images, $specialOffer->thumbnail_path);

            $this->syncSpecialOfferRelationships($specialOffer, $request);

            // Clear caches - clear both the specific special offer and the list
            $this->cacheService->clearSpecialOfferCache($specialOffer->id);
            $this->cacheService->clearSpecialOffersListCache();

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $isDraft ? 'Draft updated successfully!' : 'Special offer updated successfully!',
                    'special_offer_id' => $specialOffer->id,
                    'redirect_url' => $request->input('target_redirect') ?? route('admin.special-offers.index'),
                ]);
            }

            return redirect()->route('admin.special-offers.index')
                ->with('success', __('admin.flash.updated', ['item' => __('admin.flash.items.special_offer')]));
        } catch (Exception $e) {
            Log::error('SpecialOffersController::update - Error updating special offer', [
                'special_offer_id' => $specialOffer->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Error updating special offer: ' . $e->getMessage()
                ], 500);
            }

            return redirect()->back()
                ->withInput()
                ->with('error', __('admin.flash.update_failed', ['item' => __('admin.flash.items.special_offer'), 'error' => $e->getMessage()]));
        }
    }

    /**
     * Remove the specified resource from storage with cache clearing
     */
    public function destroy(SpecialOffer $specialOffer)
    {
        $specialOffer->delete();

        // Clear caches - clear both the specific special offer and the list
        $this->cacheService->clearSpecialOfferCache($specialOffer->id);
        $this->cacheService->clearSpecialOffersListCache();

        return redirect()->route('admin.special-offers.index')
            ->with('success', __('admin.flash.deleted', ['item' => __('admin.flash.items.special_offer')]));
    }

    /**
     * Change special offer status
     */
    public function changeStatus(Request $request, $id)
    {
        $specialOffer = SpecialOffer::findOrFail($id);
        $requested = $request->input('status');
        $specialOffer->status = in_array($requested, ['active', 'draft'], true)
            ? $requested
            : ($specialOffer->status === 'active' ? 'draft' : 'active');
        $specialOffer->save();

        // Clear caches - clear both the specific special offer and the list
        $this->cacheService->clearSpecialOfferCache($specialOffer->id);
        $this->cacheService->clearSpecialOffersListCache();

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Status updated successfully.',
                'status' => $specialOffer->status,
            ]);
        }

        return redirect()->back()->with(
            'success',
            $specialOffer->status === 'active'
                ? 'Special offer activated successfully.'
                : 'Special offer set to draft successfully.'
        );
    }

    /**
     * Sync special offer relationships with related entities
     */
    private function syncSpecialOfferRelationships(SpecialOffer $specialOffer, $request): void
    {
        // Sync accommodations - prioritize accommodations_ids, fallback to accommodations array
        $accommodationIds = $request->input('accommodations_ids');
        
        if ($accommodationIds !== null && $accommodationIds !== '') {
            // Process comma-separated string or array
            $ids = is_array($accommodationIds) ? $accommodationIds : explode(',', $accommodationIds);
            $ids = array_filter(array_map('intval', $ids));
            $specialOffer->accommodations()->sync($ids);
        } elseif ($request->has('accommodations') && is_array($request->input('accommodations'))) {
            // Fallback to old format
            $specialOffer->accommodations()->sync($request->input('accommodations', []));
        } else {
            // Clear if neither format is present
            $specialOffer->accommodations()->sync([]);
        }

        // Sync rental boats - prioritize rental_boats_ids, fallback to rental_boats array
        $rentalBoatIds = $request->input('rental_boats_ids');
        
        if ($rentalBoatIds !== null && $rentalBoatIds !== '') {
            // Process comma-separated string or array
            $ids = is_array($rentalBoatIds) ? $rentalBoatIds : explode(',', $rentalBoatIds);
            $ids = array_filter(array_map('intval', $ids));
            $specialOffer->rentalBoats()->sync($ids);
        } elseif ($request->has('rental_boats') && is_array($request->input('rental_boats'))) {
            // Fallback to old format
            $specialOffer->rentalBoats()->sync($request->input('rental_boats', []));
        } else {
            // Clear if neither format is present
            $specialOffer->rentalBoats()->sync([]);
        }

        // Sync guidings - prioritize guidings_ids, fallback to guidings array
        $guidingIds = $request->input('guidings_ids');
        
        if ($guidingIds !== null && $guidingIds !== '') {
            // Process comma-separated string or array
            $ids = is_array($guidingIds) ? $guidingIds : explode(',', $guidingIds);
            $ids = array_filter(array_map('intval', $ids));
            $specialOffer->guidings()->sync($ids);
        } elseif ($request->has('guidings') && is_array($request->input('guidings'))) {
            // Fallback to old format
            $specialOffer->guidings()->sync($request->input('guidings', []));
        } else {
            // Clear if neither format is present
            $specialOffer->guidings()->sync([]);
        }
    }
}
