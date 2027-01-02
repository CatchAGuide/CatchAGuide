<?php

namespace Tests\Feature\Admin;

use App\Enums\Crm\CaseStatus;
use App\Models\CampVacationBooking;
use App\Models\ContactSubmission;
use App\Models\Employee;
use App\Models\TripBooking;
use App\Models\VoucherOrder;
use App\Services\Vacation\VacationReviewService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Camp/trip requests, voucher orders and contact messages store the CRM step as their status
 * (CRM step 1.6, D30). Old status-history rows keep open / in process / done.
 */
class RequestCrmStatusAdminTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'http://cag.local']);
        URL::forceRootUrl('http://cag.local');
    }

    private function actingAsEmployee(): Employee
    {
        $employee = Employee::query()->first();
        if (! $employee) {
            $this->markTestSkipped('No employee available for admin auth.');
        }

        $this->actingAs($employee, 'employees');

        return $employee;
    }

    private function createCampBooking(string $status = CampVacationBooking::STATUS_NEW): CampVacationBooking
    {
        return CampVacationBooking::query()->create([
            'source_type' => CampVacationBooking::SOURCE_CAMP,
            'source_id' => 1,
            'preferred_date' => now()->addMonth()->toDateString(),
            'number_of_persons' => 2,
            'name' => 'Step Guest',
            'email' => 'crm-step-guest@example.com',
            'phone_country_code' => '+49',
            'phone' => '1700000000',
            'message' => 'Step test.',
            'status' => $status,
        ]);
    }

    public function test_the_status_options_are_the_crm_steps_with_product_labels(): void
    {
        $steps = array_map(fn (CaseStatus $s) => $s->value, CaseStatus::cases());

        $this->assertSame($steps, array_keys(CampVacationBooking::statusOptions()));
        $this->assertSame($steps, array_keys(TripBooking::statusOptions()));
        $this->assertSame(__('crm.status.offer_sent_voucher'), VoucherOrder::statusOptions()['offer_sent']);
        $this->assertSame(['new', 'clarifying', 'closed', 'lost'], array_keys(ContactSubmission::statusOptions()));
    }

    public function test_admin_sets_a_step_and_the_old_values_are_refused(): void
    {
        $this->actingAsEmployee();
        $booking = $this->createCampBooking();

        $this->patchJson(route('admin.camp-vacation-bookings.update-status', $booking), ['status' => 'offer_sent'])
            ->assertOk()
            ->assertJson(['status' => 'offer_sent', 'status_label' => __('crm.status.offer_sent_camp')]);

        $this->patchJson(route('admin.camp-vacation-bookings.update-status', $booking), ['status' => 'done'])->assertUnprocessable();
        $this->patchJson(route('admin.camp-vacation-bookings.update-status', $booking), ['status' => 'in_process'])->assertUnprocessable();
        $this->assertSame('offer_sent', $booking->fresh()->status);

        $contact = ContactSubmission::query()->create([
            'name' => 'Step Contact',
            'email' => 'crm-step-contact@example.com',
            'description' => 'Question.',
            'status' => ContactSubmission::STATUS_NEW,
        ]);
        $this->patchJson(route('admin.contact-requests.update-status', $contact), ['status' => 'booked'])->assertUnprocessable();
        $this->patchJson(route('admin.contact-requests.update-status', $contact), ['status' => 'lost'])->assertOk();
        $this->assertSame('lost', $contact->fresh()->status);
    }

    public function test_only_booked_completed_or_closed_requests_can_be_reviewed_and_count_as_won(): void
    {
        $booked = $this->createCampBooking(CampVacationBooking::STATUS_BOOKED);
        $closed = $this->createCampBooking(CampVacationBooking::STATUS_CLOSED);
        $lost = $this->createCampBooking(CampVacationBooking::STATUS_LOST);
        $open = $this->createCampBooking(CampVacationBooking::STATUS_OFFER_SENT);

        $this->assertTrue($booked->canRequestReview());
        $this->assertTrue($closed->canRequestReview());
        $this->assertFalse($lost->canRequestReview());
        $this->assertFalse($open->canRequestReview());

        $ids = CampVacationBooking::query()->won()->whereKey([$booked->id, $closed->id, $lost->id, $open->id])->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$booked->id, $closed->id], $ids);

        $awaiting = app(VacationReviewService::class)->awaitingReview('camp', 100000)
            ->map(fn (array $row) => $row['booking']->id)->all();
        $this->assertContains($booked->id, $awaiting);
        $this->assertNotContains($lost->id, $awaiting);
    }

    public function test_history_rows_from_before_the_crm_keep_their_old_labels(): void
    {
        $this->actingAsEmployee();
        $booking = $this->createCampBooking(CampVacationBooking::STATUS_CLOSED);
        $booking->statusChanges()->create(['from_status' => 'in_process', 'to_status' => 'done', 'reason' => 'booked']);

        $items = $this->getJson(route('admin.camp-vacation-bookings.status-history', $booking))->assertOk()->json('items');

        $this->assertSame(__('message.contact_request_status.in_process'), $items[0]['from_label']);
        $this->assertStringStartsWith(__('message.contact_request_status.done'), $items[0]['to_label']);
    }

    public function test_the_list_counts_booked_against_lost(): void
    {
        $this->actingAsEmployee();
        $this->createCampBooking(CampVacationBooking::STATUS_BOOKED);
        $this->createCampBooking(CampVacationBooking::STATUS_LOST);

        $this->get(route('admin.camp-vacation-bookings.index'))
            ->assertOk()
            ->assertSee('class="done-split"', false)
            ->assertSee('request-status-dot--offer_sent', false);
    }
}
