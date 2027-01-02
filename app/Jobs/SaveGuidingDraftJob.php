<?php

namespace App\Jobs;

use App\Models\Guiding;
use App\Services\CalendarScheduleService;
use App\Services\Guiding\GuidingSeoService;
use App\Services\Media\ListingMediaRelocator;
use App\Services\Media\MediaTrashService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Exception;

class SaveGuidingDraftJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $guidingData;
    public $userId;
    public $isUpdate;
    public $guidingId;

    /**
     * Create a new job instance.
     */
    public function __construct(array $guidingData, int $userId, bool $isUpdate = false, ?int $guidingId = null)
    {
        $this->guidingData = $guidingData;
        $this->userId = $userId;
        $this->isUpdate = $isUpdate;
        $this->guidingId = $guidingId;
    }

    /**
     * Execute the job.
     */
    public function handle(ListingMediaRelocator $mediaRelocator): void
    {
        try {
            DB::beginTransaction();

            // Find or create guiding
            $originalStatus = null;
            if ($this->isUpdate && $this->guidingId) {
                $guiding = Guiding::findOrFail($this->guidingId);
                $originalStatus = $guiding->status;
            } else {
                $guiding = Guiding::where('user_id', $this->userId)
                    ->where('status', 2)
                    ->where('title', $this->guidingData['title'] ?? '')
                    ->where('city', $this->guidingData['city'] ?? '')
                    ->where('country', $this->guidingData['country'] ?? '')
                    ->where('region', $this->guidingData['region'] ?? '')
                    ->first();

                if (!$guiding) {
                    $guiding = new Guiding(['user_id' => $this->userId]);
                }
            }

            // Fill guiding with data
            $this->fillGuidingFromData($guiding);

            $guidingSeo = app(GuidingSeoService::class);
            if (!$this->isUpdate) {
                $guiding->slug = $guidingSeo->generateSlug(
                    (string) ($guiding->title ?: 'temp'),
                    (string) ($guiding->location ?: 'location'),
                    $guiding->id
                );
            } else {
                $guiding->slug = $guidingSeo->ensureUniqueSlug($guiding);
            }

            $guiding->is_newguiding = 1;
            
            // Smart status management - preserve status for published/disabled guidings
            $originalStatus = $this->guidingData['original_status'] ?? null;
            
            if ($this->isUpdate && ((int)$originalStatus === 1 || (int)$originalStatus === 0)) {
                // Preserve original status if it was published (1) or disabled (0)
                $guiding->status = $originalStatus;
            } else {
                // Set to draft for new guidings or guidings that were already drafts
                $guiding->status = 2;
            }

            $guiding->save();

            $gallery = json_decode($guiding->gallery_images ?? '[]', true) ?? [];
            if (! empty($gallery) || ! empty($guiding->thumbnail_path)) {
                $relocated = $mediaRelocator->promoteForListing(
                    'guiding',
                    (int) $guiding->id,
                    [
                        'gallery_images' => $gallery,
                        'thumbnail_path' => $guiding->thumbnail_path,
                    ]
                );

                $guiding->gallery_images = json_encode($relocated['gallery_images']);
                $guiding->thumbnail_path = $relocated['thumbnail_path'] ?: $guiding->thumbnail_path;
                $guiding->saveQuietly();
            }

            // Refresh the model to ensure we have the latest data including ID
            $guiding->refresh();
            
            // Handle seasonal blocking if needed
            $this->handleSeasonalBlocking($guiding);

            DB::commit();

            $pathsToDelete = $this->guidingData['paths_to_delete'] ?? [];
            $committed = json_decode($guiding->gallery_images ?? '[]', true) ?? [];
            if (! empty($guiding->thumbnail_path)) {
                $committed[] = $guiding->thumbnail_path;
            }
            app(MediaTrashService::class)->trashMany($pathsToDelete, $committed);

        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Error saving draft: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Fill guiding model with data
     */
    private function fillGuidingFromData(Guiding $guiding): void
    {
        // Basic fields
        $guiding->location = $this->guidingData['location'] ?? '';
        $guiding->title = $this->guidingData['title'] ?? '';
        $guiding->lat = $this->guidingData['latitude'] ?? '';
        $guiding->lng = $this->guidingData['longitude'] ?? '';
        $guiding->country = $this->guidingData['country'] ?? '';
        $guiding->city = $this->guidingData['city'] ?? '';
        $guiding->region = $this->guidingData['region'] ?? '';

        // Images (processed files paths)
        $guiding->gallery_images = json_encode($this->guidingData['gallery_images'] ?? []);
        $guiding->thumbnail_path = $this->guidingData['thumbnail_path'] ?? '';

        // Boat and fishing info
        $guiding->is_boat = $this->guidingData['is_boat'] ?? 0;
        $guiding->fishing_from_id = $this->guidingData['fishing_from_id'] ?? 2;
        $guiding->additional_information = $this->guidingData['other_boat_info'] ?? '';
        
        if ($guiding->is_boat) {
            $guiding->boat_type = $this->guidingData['boat_type'] ?? '';
            $guiding->boat_information = json_encode($this->guidingData['boat_information'] ?? []);
            $guiding->boat_extras = json_encode($this->guidingData['boat_extras'] ?? []);
        }

        // Target fish, methods, water types
        $guiding->target_fish = json_encode($this->guidingData['target_fish'] ?? []);
        $guiding->fishing_methods = json_encode($this->guidingData['methods'] ?? []);
        $guiding->fishing_type_id = $this->guidingData['style_of_fishing'] ?? 3;
        $guiding->water_types = json_encode($this->guidingData['water_types'] ?? []);

        // Descriptions - Only update if provided, preserve existing data otherwise
        if (isset($this->guidingData['desc_course_of_action'])) {
            $guiding->desc_course_of_action = $this->guidingData['desc_course_of_action'];
        }
        if (isset($this->guidingData['desc_meeting_point'])) {
            $guiding->desc_meeting_point = $this->guidingData['desc_meeting_point'];
        }
        if (isset($this->guidingData['meeting_point'])) {
            $guiding->meeting_point = $this->guidingData['meeting_point'];
        }
        if (isset($this->guidingData['desc_starting_time'])) {
            $guiding->desc_starting_time = $this->guidingData['desc_starting_time'];
        }
        if (isset($this->guidingData['desc_departure_time'])) {
            $guiding->desc_departure_time = json_encode($this->guidingData['desc_departure_time']);
        }
        if (isset($this->guidingData['desc_tour_unique'])) {
            $guiding->desc_tour_unique = $this->guidingData['desc_tour_unique'];
        }
        if (isset($this->guidingData['description'])) {
            $guiding->description = $this->guidingData['description'];
        }

        // Requirements, recommendations, other info
        $guiding->requirements = json_encode($this->guidingData['requirements'] ?? []);
        $guiding->recommendations = json_encode($this->guidingData['recommendations'] ?? []);
        $guiding->other_information = json_encode($this->guidingData['other_information'] ?? []);

        // Tour details
        $guiding->tour_type = $this->guidingData['tour_type'] ?? '';
        $guiding->duration_type = $this->guidingData['duration'] ?? '';
        $guiding->duration = $this->guidingData['duration_value'] ?? 0;
        $guiding->max_guests = $this->guidingData['no_guest'] ?? 0;
        $guiding->min_guests = $this->guidingData['min_guests'] ?? null;

        // Pricing
        $guiding->price_type = $this->guidingData['price_type'] ?? '';
        $guiding->price = $this->guidingData['price'] ?? 0;
        $guiding->prices = json_encode($this->guidingData['prices'] ?? []);
        $guiding->inclusions = json_encode($this->guidingData['inclusions'] ?? []);
        $guiding->pricing_extra = json_encode($this->guidingData['pricing_extra'] ?? []);

        // Booking settings
        $guiding->allowed_booking_advance = $this->guidingData['allowed_booking_advance'] ?? '';
        $guiding->booking_window = $this->guidingData['booking_window'] ?? '';
        $guiding->seasonal_trip = $this->guidingData['seasonal_trip'] ?? '';
        $guiding->months = json_encode($this->guidingData['months'] ?? []);
        
        // Only update weekday availability if provided, preserve existing data otherwise
        if (isset($this->guidingData['weekday_availability'])) {
            $guiding->weekday_availability = $this->guidingData['weekday_availability'];
            $guiding->weekdays = json_encode($this->guidingData['weekdays'] ?? []);
        }
    }

    /**
     * Handle seasonal blocking and calendar schedule generation
     */
    private function handleSeasonalBlocking(Guiding $guiding): void
    {
        if (!isset($this->guidingData['seasonal_trip'])) {
            return;
        }

        $selectedMonths = $this->guidingData['months'] ?? [];
        $selectedWeekdays = $this->guidingData['weekdays'] ?? [];

        // Generate complete calendar schedule
        CalendarScheduleService::generateCompleteSchedule(
            $guiding,
            $selectedMonths,
            $selectedWeekdays,
            $this->isUpdate // shouldCleanup
        );
    }


} 