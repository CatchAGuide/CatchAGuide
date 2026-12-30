<?php

namespace Tests\Feature\Crm;

use App\Enums\Crm\ActivityType;
use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProcessType;
use App\Enums\Crm\ProductType;
use App\Models\CampVacationBooking;
use App\Models\ContactSubmission;
use App\Models\Crm\CrmCase;
use App\Models\Employee;
use App\Services\Crm\CaseSync;
use App\Services\Crm\CaseWorkflow;
use App\Services\Crm\Sources\CampRequestCaseSource;
use App\Services\Crm\Sources\ContactCaseSource;
use Illuminate\Support\Carbon;

/**
 * The sync mechanism (Phase 2) with the real contact and camp adapters: legacy save → case, CRM
 * step → legacy status, and the import command's options (D2).
 */
class CaseSyncTest extends CrmTestCase
{
    public function test_saving_a_record_creates_its_case_when_the_crm_is_on(): void
    {
        $record = $this->contact(ContactSubmission::STATUS_NEW);

        $case = $this->caseOf($record);
        $this->assertNotNull($case);
        $this->assertSame(CaseStatus::New, $case->status);
        $this->assertSame(ProductType::Contact, $case->product_type);
        $this->assertSame(ProcessType::General, $case->process_type);
        $this->assertSame('CAG', substr($case->case_number, 0, 3));
    }

    public function test_nothing_is_synced_while_the_crm_is_off(): void
    {
        config(['crm.enabled' => false]);
        $record = $this->contact(ContactSubmission::STATUS_NEW);

        $this->assertNull($this->caseOf($record));
    }

    public function test_follows_legacy_status_changes_and_logs_each_once(): void
    {
        $record = $this->contact(ContactSubmission::STATUS_NEW);
        $case = $this->caseOf($record);
        $sync = app(CaseSync::class);

        $this->assertSame($case->id, $sync->sync($record)->id, 'second sync finds the same case');
        $this->assertSame(1, CrmCase::query()->where('source_type', ContactCaseSource::SOURCE_TYPE)->where('source_id', $record->id)->count());

        $record->forceFill(['status' => ContactSubmission::STATUS_CLOSED])->save();
        $case->refresh();
        $this->assertSame(CaseStatus::Closed, $case->status);
        $this->assertSame(2, $case->activities()->where('type', ActivityType::Status->value)->count());
    }

    public function test_status_change_in_the_crm_writes_to_the_legacy_record_and_is_logged_once(): void
    {
        $record = $this->contact(ContactSubmission::STATUS_NEW);
        $case = $this->caseOf($record);

        app(CaseWorkflow::class)->changeStatus($case, CaseStatus::Lost, Employee::factory()->create(), 'Not reachable');
        $this->assertSame(ContactSubmission::STATUS_LOST, $record->refresh()->status);
        $this->assertSame('Not reachable', $case->refresh()->lost_reason);

        app(CaseSync::class)->sync($record);
        $this->assertSame(2, $case->activities()->where('type', ActivityType::Status->value)->count());
    }

    public function test_import_creates_missing_cases_and_dry_run_writes_nothing(): void
    {
        config(['crm.enabled' => false]);
        $record = $this->contact(ContactSubmission::STATUS_CLARIFYING);
        config(['crm.enabled' => true]);

        $this->artisan('crm:import', ['source' => ContactCaseSource::SOURCE_TYPE, '--dry-run' => true, '--limit' => 5])->assertSuccessful();
        $this->assertNull($this->caseOf($record));

        $this->artisan('crm:import', ['source' => ContactCaseSource::SOURCE_TYPE, '--limit' => 5])->assertSuccessful();
        $case = $this->caseOf($record);
        $this->assertSame(CaseStatus::Clarifying, $case->status);
        $this->assertSame($record->updated_at->timestamp, $case->status_changed_at->timestamp, 'imported step counts from the record');

        $this->artisan('crm:import', ['source' => 'nope'])->assertFailed();
    }

    public function test_closed_before_starts_old_booked_records_as_closed(): void
    {
        config(['crm.enabled' => false]);
        $old = $this->campRequest(CampVacationBooking::STATUS_BOOKED, Carbon::parse('2025-03-01'));
        $recent = $this->campRequest(CampVacationBooking::STATUS_BOOKED, Carbon::now());
        config(['crm.enabled' => true]);

        $sync = app(CaseSync::class);
        $closedBefore = Carbon::parse('2026-01-01');
        $closed = $sync->sync($old, true, $closedBefore);
        $this->assertSame(CaseStatus::Closed, $closed->status);
        $this->assertSame('2025-03-01', $closed->created_at->toDateString(), 'received = when the request came in');
        $this->assertSame(CaseStatus::Booked, $sync->sync($recent, true, $closedBefore)->status);
        $this->assertSame(CampVacationBooking::STATUS_BOOKED, $old->refresh()->status, 'the import does not write back');
    }

    public function test_camp_request_case_carries_listing_travel_and_guests(): void
    {
        $request = $this->campRequest(CampVacationBooking::STATUS_NEW, Carbon::now(), ['preferred_date' => '2027-06-10', 'nights' => 7, 'language' => 'en']);

        $case = CrmCase::query()->where('source_type', CampRequestCaseSource::SOURCE_TYPE)->where('source_id', $request->id)->first();
        $this->assertSame(ProductType::Camp, $case->product_type);
        $this->assertSame('2027-06-10', $case->travel_from->toDateString());
        $this->assertSame('2027-06-17', $case->travel_to->toDateString());
        $this->assertSame(3, $case->guests);
        $this->assertSame('en', $case->language);
        $this->assertSame(9999, $case->listing_id);
        $this->assertNotNull($case->follow_up_date, 'New: follow-up today');
    }

    private function contact(string $status): ContactSubmission
    {
        $record = new ContactSubmission(['name' => 'Sync Test', 'email' => 'sync@example.test', 'description' => 'Question', 'language' => 'de']);
        $record->forceFill(['status' => $status])->save();

        return $record;
    }

    private function campRequest(string $status, Carbon $createdAt, array $attributes = []): CampVacationBooking
    {
        $request = new CampVacationBooking($attributes + [
            'source_type' => CampVacationBooking::SOURCE_CAMP,
            'source_id' => 9999,
            'number_of_persons' => 3,
            'name' => 'Camp Guest',
            'email' => 'camp-sync@example.test',
        ]);
        $request->forceFill(['status' => $status, 'created_at' => $createdAt, 'updated_at' => $createdAt])->save();

        return $request;
    }

    private function caseOf(ContactSubmission $record): ?CrmCase
    {
        return CrmCase::query()->where('source_type', ContactCaseSource::SOURCE_TYPE)->where('source_id', $record->id)->first();
    }
}
