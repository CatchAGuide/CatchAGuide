<?php

namespace Tests\Feature\Admin;

use App\Models\Camp;
use App\Models\CampVacationBooking;
use App\Models\BookingStatusChange;
use App\Models\Employee;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class CampVacationBookingsAdminTest extends TestCase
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

    private function createBooking(string $status = CampVacationBooking::STATUS_NEW): CampVacationBooking
    {
        return CampVacationBooking::query()->create([
            'source_type' => CampVacationBooking::SOURCE_CAMP,
            'source_id' => 1,
            'preferred_date' => now()->addMonth()->toDateString(),
            'number_of_persons' => 2,
            'name' => 'Status Dropdown Guest',
            'email' => 'status-dropdown-guest@example.com',
            'phone_country_code' => '+49',
            'phone' => '1700000000',
            'message' => 'Please keep my preferred date.',
            'status' => $status,
        ]);
    }

    public function test_guest_is_redirected_from_camp_booking_admin(): void
    {
        $response = $this->get(route('admin.camp-vacation-bookings.index'));

        $response->assertRedirect();
    }

    public function test_status_dropdown_is_not_clipped_by_table_cell_overflow(): void
    {
        $this->actingAsEmployee();
        $booking = $this->createBooking();

        $response = $this->get(route('admin.camp-vacation-bookings.index'));

        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('js-status-dropdown-btn', $html);
        $this->assertStringContainsString('data-bs-boundary="viewport"', $html);
        $this->assertStringContainsString("strategy: 'fixed'", $html);
        $this->assertStringContainsString('td.col-status', $html);
        $this->assertMatchesRegularExpression(
            '/td\.col-status[\s\S]*?overflow:\s*visible/',
            $html
        );
        $this->assertStringContainsString((string) $booking->id, $html);
        $this->assertStringContainsString(__('message.contact_request_status.open'), $html);
        $this->assertStringContainsString(__('message.contact_request_status.in_process'), $html);
        $this->assertStringContainsString(__('message.contact_request_status.done'), $html);
    }

    public function test_admin_can_update_camp_booking_status(): void
    {
        $this->actingAsEmployee();
        $booking = $this->createBooking();

        $response = $this->patchJson(
            route('admin.camp-vacation-bookings.update-status', $booking),
            ['status' => CampVacationBooking::STATUS_CLARIFYING]
        );

        $response->assertOk();
        $response->assertJson([
            'success' => true,
            'status' => CampVacationBooking::STATUS_CLARIFYING,
        ]);

        $this->assertSame(
            CampVacationBooking::STATUS_CLARIFYING,
            $booking->fresh()->status
        );
    }

    public function test_status_change_is_logged_with_the_employee(): void
    {
        $employee = $this->actingAsEmployee();
        $booking = $this->createBooking();

        $response = $this->patchJson(
            route('admin.camp-vacation-bookings.update-status', $booking),
            ['status' => CampVacationBooking::STATUS_BOOKED]
        );

        $response->assertOk();
        $this->assertStringContainsString($employee->name, (string) $response->json('status_summary'));

        $change = BookingStatusChange::query()
            ->where('bookable_type', $booking->getMorphClass())
            ->where('bookable_id', $booking->id)
            ->sole();
        $this->assertSame(CampVacationBooking::STATUS_NEW, $change->from_status);
        $this->assertSame(CampVacationBooking::STATUS_BOOKED, $change->to_status);
        $this->assertSame($employee->id, $change->employee_id);
    }

    public function test_setting_the_same_status_logs_nothing(): void
    {
        $this->actingAsEmployee();
        $booking = $this->createBooking();

        $this->patchJson(route('admin.camp-vacation-bookings.update-status', $booking), ['status' => CampVacationBooking::STATUS_NEW])->assertOk();

        $this->assertSame(0, $booking->statusChanges()->count());
    }

    public function test_status_history_lists_changes_newest_first_then_the_request(): void
    {
        $employee = $this->actingAsEmployee();
        $booking = $this->createBooking();

        $this->patchJson(route('admin.camp-vacation-bookings.update-status', $booking), ['status' => CampVacationBooking::STATUS_CLARIFYING]);
        $this->patchJson(route('admin.camp-vacation-bookings.update-status', $booking), ['status' => CampVacationBooking::STATUS_BOOKED]);

        $items = $this->getJson(route('admin.camp-vacation-bookings.status-history', $booking))
            ->assertOk()
            ->json('items');

        $this->assertCount(3, $items);
        $this->assertSame([CampVacationBooking::STATUS_BOOKED, CampVacationBooking::STATUS_CLARIFYING, 'created'], array_column($items, 'to'));
        $this->assertSame($employee->name, $items[0]['by']);
        $this->assertSame(__('admin.booking_status_history.received'), $items[2]['to_label']);
    }

    public function test_list_shows_who_last_changed_the_status(): void
    {
        $employee = $this->actingAsEmployee();
        $booking = $this->createBooking();
        $this->patchJson(route('admin.camp-vacation-bookings.update-status', $booking), ['status' => CampVacationBooking::STATUS_CLARIFYING]);

        $this->get(route('admin.camp-vacation-bookings.index'))
            ->assertOk()
            ->assertSee(route('admin.camp-vacation-bookings.status-history', $booking), false)
            ->assertSee(__('admin.booking_status_history.last_changed', ['name' => $employee->name, 'date' => '']), false)
            ->assertSee('id="statusHistoryModal"', false);
    }

    public function test_admin_can_save_and_load_a_camp_booking_comment(): void
    {
        $this->actingAsEmployee();
        $booking = $this->createBooking();

        $this->postJson(route('admin.camp-vacation-bookings.comment.update', $booking), ['admin_comment' => 'Called guest, waiting for dates.'])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertSame('Called guest, waiting for dates.', $booking->fresh()->admin_comment);

        $this->getJson(route('admin.camp-vacation-bookings.comment.show', $booking))
            ->assertOk()
            ->assertJson(['id' => $booking->id, 'admin_comment' => 'Called guest, waiting for dates.']);

        $this->get(route('admin.camp-vacation-bookings.index'))
            ->assertOk()
            ->assertSee('showCampBookingCommentModal('.$booking->id.')', false)
            ->assertSee('id="campBookingCommentModal"', false);
    }

    public function test_admin_can_create_a_manual_camp_booking_without_a_message(): void
    {
        $this->actingAsEmployee();
        $camp = Camp::query()->where('status', 'active')->first();
        if (! $camp) {
            $this->markTestSkipped('No active camp available.');
        }

        $this->post(route('admin.camp-vacation-bookings.store'), [
            'source_type' => CampVacationBooking::SOURCE_CAMP,
            'source_id' => $camp->id,
            'name' => 'Manual No Message Guest',
            'email' => 'manual-no-message@example.com',
            'phone_country_code' => '+49',
            'phone' => '1600000000',
            'preferred_date' => now()->addMonths(5)->toDateString(),
            'number_of_persons' => 7,
            'message' => '',
            'status' => CampVacationBooking::STATUS_BOOKED,
        ])->assertRedirect(route('admin.camp-vacation-bookings.index'));

        $booking = CampVacationBooking::query()
            ->where('email', 'manual-no-message@example.com')
            ->sole();
        $this->assertNull($booking->message);
        $this->assertSame(CampVacationBooking::STATUS_BOOKED, $booking->status);
        $this->assertSame($camp->id, (int) $booking->source_id);
    }

    public function test_guest_cannot_save_a_camp_booking_comment(): void
    {
        $booking = $this->createBooking();

        $this->post(route('admin.camp-vacation-bookings.comment.update', $booking), ['admin_comment' => 'x'])
            ->assertRedirect();

        $this->assertNull($booking->fresh()->admin_comment);
    }
}
