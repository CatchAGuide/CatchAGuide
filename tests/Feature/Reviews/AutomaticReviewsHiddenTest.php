<?php

namespace Tests\Feature\Reviews;

use App\Enums\GuideStatus;
use App\Models\Booking;
use App\Models\Employee;
use App\Models\FishingType;
use App\Models\Guiding;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AutomaticReviewsHiddenTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'http://cag.local']);
        URL::forceRootUrl('http://cag.local');
    }

    public function test_automatic_reviews_are_excluded_from_review_queries(): void
    {
        [$guide, $real, $automatic] = $this->guideWithRealAndAutomaticReview();

        $ids = Review::query()->where('guide_id', $guide->id)->pluck('id')->all();

        $this->assertSame([$real->id], $ids);
        $this->assertNotContains($automatic->id, $guide->reviews()->pluck('id')->all());
        $this->assertNull(Booking::find($automatic->booking_id)->review);
    }

    public function test_guide_average_rating_ignores_automatic_reviews(): void
    {
        [$guide] = $this->guideWithRealAndAutomaticReview();

        $this->assertEqualsWithDelta(6.0, (float) $guide->fresh()->average_rating(), 0.001);
        $this->assertSame(1, $guide->fresh()->reviews->count());
    }

    public function test_with_automatic_includes_them_for_admin(): void
    {
        [$guide, $real, $automatic] = $this->guideWithRealAndAutomaticReview();

        $ids = Review::withAutomatic()->where('guide_id', $guide->id)->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$real->id, $automatic->id], $ids);
    }

    public function test_admin_can_still_open_an_automatic_review(): void
    {
        $employee = Employee::query()->first();
        if (! $employee) {
            $this->markTestSkipped('No employee available for admin auth.');
        }
        $this->actingAs($employee, 'employees');

        [, , $automatic] = $this->guideWithRealAndAutomaticReview();

        $this->getJson('/admin/reviews/'.$automatic->id)
            ->assertOk()
            ->assertJsonPath('id', $automatic->id)
            ->assertJsonPath('is_automatic', true);

        $this->get('/admin/reviews?is_automatic=1')
            ->assertOk()
            ->assertViewHas('reviews', fn ($reviews) => $reviews->contains('id', $automatic->id));
    }

    public function test_create_automatic_reviews_command_does_nothing_without_force(): void
    {
        $before = Review::withAutomatic()->where('is_automatic', true)->count();

        $this->artisan('bookings:create-automatic-reviews')
            ->expectsOutputToContain('disabled')
            ->assertSuccessful();

        $this->assertSame($before, Review::withAutomatic()->where('is_automatic', true)->count());
    }

    public function test_create_automatic_reviews_is_not_scheduled(): void
    {
        $this->artisan('schedule:list')
            ->doesntExpectOutputToContain('create-automatic-reviews')
            ->assertSuccessful();
    }

    /**
     * @return array{0: User, 1: Review, 2: Review}
     */
    private function guideWithRealAndAutomaticReview(): array
    {
        $guide = User::factory()->create([
            'is_guide' => 1,
            'guide_status' => GuideStatus::VERIFIED,
        ]);
        $guest = User::factory()->create(['is_guide' => 0]);

        $guiding = new Guiding();
        $guiding->forceFill([
            'title' => 'Auto Review Tour '.uniqid(),
            'slug' => 'auto-review-tour-'.uniqid(),
            'location' => 'Düsseldorf',
            'status' => 1,
            'max_guests' => 4,
            'duration' => 8,
            'price_type' => 'per_person',
            'price' => 150,
            'fishing_type_id' => FishingType::query()->value('id') ?? FishingType::create(['name' => 'Test', 'name_en' => 'Test'])->id,
            'equipment_status_id' => 1,
            'user_id' => $guide->id,
        ])->save();

        $real = $this->review($guiding, $guest, 6, false);
        $automatic = $this->review($guiding, $guest, 10, true);

        return [$guide, $real, $automatic];
    }

    private function review(Guiding $guiding, User $guest, int $score, bool $automatic): Review
    {
        $booking = new Booking();
        $booking->forceFill([
            'guiding_id' => $guiding->id,
            'user_id' => $guest->id,
            'status' => 'accepted',
            'token' => 'auto-review-'.uniqid(),
            'is_guest' => false,
            'count_of_users' => 1,
            'price' => 150,
            'book_date' => now()->subMonth()->toDateString(),
        ])->save();

        return Review::create([
            'comment' => $automatic ? 'Successfully completed fishing tour' : 'Great day',
            'overall_score' => $score,
            'guide_score' => $score,
            'region_water_score' => $score,
            'user_id' => $guest->id,
            'guide_id' => $guiding->user_id,
            'booking_id' => $booking->id,
            'guiding_id' => $guiding->id,
            'is_automatic' => $automatic,
        ]);
    }
}
