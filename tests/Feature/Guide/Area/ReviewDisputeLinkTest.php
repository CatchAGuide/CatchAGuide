<?php

namespace Tests\Feature\Guide\Area;

use App\Enums\GuideStatus;
use App\Events\BookingStatusChanged;
use App\Http\Livewire\Guide\Overview;
use App\Http\Livewire\Guide\Reviews;
use App\Models\Booking;
use App\Models\CalendarSchedule;
use App\Models\FishingType;
use App\Models\Guiding;
use App\Models\ProductReport;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Trello #1027: every review in the Guide Area links to "Bewertung beanstanden", the
 * Notice & Takedown form prefilled for that review.
 */
class ReviewDisputeLinkTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'http://localhost', 'guide_area.enabled' => true]);
        URL::forceRootUrl('http://localhost');
        Event::fake([BookingStatusChanged::class]);
    }

    private function guide(): User
    {
        $guide = User::factory()->create(['firstname' => 'Lars', 'lastname' => 'Petersen', 'is_guide' => 1, 'guide_status' => GuideStatus::VERIFIED, 'language' => 'en']);
        $guide->forceFill(['guide_area_beta' => true])->save();

        return $guide->fresh(['information']);
    }

    private function review(User $guide): Review
    {
        $tour = new Guiding;
        $tour->forceFill([
            'title' => 'Pike by boat '.uniqid(), 'slug' => 'pike-'.uniqid(), 'location' => 'Wedel', 'status' => 1,
            'max_guests' => 4, 'duration' => 6, 'price' => 520, 'price_type' => 'per_tour',
            'fishing_type_id' => FishingType::query()->value('id'), 'user_id' => $guide->id,
        ])->save();

        $date = now()->subDays(20)->toDateString();
        $schedule = CalendarSchedule::create(['type' => 'tour_request', 'date' => $date, 'guiding_id' => $tour->id, 'user_id' => $guide->id]);
        $booking = new Booking;
        $booking->forceFill([
            'guiding_id' => $tour->id, 'blocked_event_id' => $schedule->id, 'status' => 'accepted', 'token' => 'dispute-'.uniqid(),
            'is_guest' => true, 'user_id' => 999999, 'email' => 'guest@example.com', 'count_of_users' => 2,
            'price' => 520, 'cag_percent' => 52, 'book_date' => $date, 'expires_at' => now()->addDays(2),
        ])->save();

        return Review::query()->create([
            'guide_id' => $guide->id, 'guiding_id' => $tour->id, 'booking_id' => $booking->id, 'user_id' => 999999,
            'overall_score' => 3, 'guide_score' => 3, 'region_water_score' => 3, 'comment' => 'Not fair at all', 'is_automatic' => false,
        ]);
    }

    public function test_every_review_links_to_the_prefilled_notice_form(): void
    {
        $guide = $this->guide();
        $review = $this->review($guide);
        $url = route('law.notice-and-takedown', ['review' => $review->id]);

        Livewire::actingAs($guide)->test(Reviews::class)
            ->assertSee(__('guide_area.reviews.dispute'))
            ->assertSeeHtml('href="'.e($url).'"');

        Livewire::actingAs($guide)->test(Overview::class)
            ->assertSeeHtml('href="'.e($url).'"');
    }

    public function test_notice_form_is_prefilled_for_the_guides_own_review(): void
    {
        $guide = $this->guide();
        $review = $this->review($guide);

        $response = $this->actingAs($guide)->get(route('law.notice-and-takedown', ['review' => $review->id]));

        $response->assertOk()
            ->assertSee(__('notice-takedown.review_dispute_intro'))
            ->assertSee('value="'.e($review->guiding->publicShowUrl()).'"', false)
            ->assertSee('#'.$review->id.')', false)
            ->assertSee('name="source_type" value="'.ProductReport::SOURCE_GUIDING.'"', false)
            ->assertSee('name="source_id" value="'.$review->guiding_id.'"', false)
            ->assertSee('value="Lars Petersen"', false);
    }

    public function test_another_guides_review_is_not_prefilled(): void
    {
        $owner = $this->guide();
        $review = $this->review($owner);
        $stranger = $this->guide();

        $this->actingAs($stranger)->get(route('law.notice-and-takedown', ['review' => $review->id]))
            ->assertOk()
            ->assertDontSee(__('notice-takedown.review_dispute_intro'))
            ->assertDontSee('#'.$review->id.')', false)
            ->assertDontSee('name="source_type"', false);
    }

    public function test_logged_out_visitors_get_the_empty_form(): void
    {
        $review = $this->review($this->guide());

        $this->get(route('law.notice-and-takedown', ['review' => $review->id]))
            ->assertOk()
            ->assertDontSee(__('notice-takedown.review_dispute_intro'))
            ->assertDontSee('name="source_type"', false);
    }
}
