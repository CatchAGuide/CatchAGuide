<?php

namespace Tests\Feature\Crm;

use App\Contracts\Crm\CaseSourceAdapter;
use App\Enums\Crm\ActivityType;
use App\Enums\Crm\CaseChannel;
use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProcessType;
use App\Enums\Crm\ProductType;
use App\Models\ContactSubmission;
use App\Models\Crm\CrmCase;
use App\Models\Employee;
use App\Services\Crm\CaseSync;
use App\Services\Crm\CaseWorkflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The sync mechanism of Phase 2, driven by a test-only adapter. The real adapters come with the
 * product phases.
 */
class CaseSyncTest extends CrmTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['crm.sources' => [FakeContactAdapter::class]]);
    }

    public function test_creates_a_case_once_and_follows_legacy_status_changes(): void
    {
        $record = $this->contact('open');
        $sync = app(CaseSync::class);

        $case = $sync->sync($record);
        $this->assertNotNull($case);
        $this->assertSame(CaseStatus::New, $case->status);
        $this->assertSame('fake_contact', $case->source_type);
        $this->assertSame('CAG', substr($case->case_number, 0, 3));
        $this->assertTrue(FakeContactAdapter::$createdFor === $record->id);

        $this->assertSame($case->id, $sync->sync($record)->id, 'second sync finds the same case');
        $this->assertSame(1, CrmCase::query()->where('source_type', 'fake_contact')->where('source_id', $record->id)->count());

        $record->forceFill(['status' => 'done'])->save();
        $sync->sync($record);
        $case->refresh();
        $this->assertSame(CaseStatus::Closed, $case->status);
        $this->assertSame(2, $case->activities()->where('type', ActivityType::Status->value)->count());
    }

    public function test_status_change_in_the_crm_writes_to_the_legacy_record_and_is_logged_once(): void
    {
        $record = $this->contact('open');
        $case = app(CaseSync::class)->sync($record);

        app(CaseWorkflow::class)->changeStatus($case, CaseStatus::Closed, Employee::factory()->create());
        $this->assertSame('done', $record->refresh()->status);

        app(CaseSync::class)->sync($record);
        $this->assertSame(2, $case->activities()->where('type', ActivityType::Status->value)->count());
    }

    public function test_import_command_dry_run_writes_nothing(): void
    {
        $record = $this->contact('in_process');

        $this->artisan('crm:import', ['source' => 'fake_contact', '--dry-run' => true])->assertSuccessful();
        $this->assertFalse(CrmCase::query()->where('source_type', 'fake_contact')->where('source_id', $record->id)->exists());

        $this->artisan('crm:import', ['source' => 'nope'])->assertFailed();
    }

    private function contact(string $status): ContactSubmission
    {
        $record = new ContactSubmission(['name' => 'Sync Test', 'email' => 'sync@example.test', 'description' => 'Question']);
        $record->forceFill(['status' => $status])->save();

        return $record;
    }
}

class FakeContactAdapter implements CaseSourceAdapter
{
    public static ?int $createdFor = null;

    public function sourceType(): string
    {
        return 'fake_contact';
    }

    public function modelClass(): string
    {
        return ContactSubmission::class;
    }

    public function caseAttributes(Model $record): array
    {
        return [
            'product_type' => ProductType::Contact,
            'process_type' => ProcessType::General,
            'channel' => CaseChannel::ContactForm,
            'customer_name' => $record->name,
            'customer_email' => $record->email,
        ];
    }

    public function statusFor(Model $record, ?CrmCase $case): CaseStatus
    {
        return match ($record->status) {
            'in_process' => CaseStatus::Clarifying,
            'done' => CaseStatus::Closed,
            default => CaseStatus::New,
        };
    }

    public function writeStatus(Model $record, CaseStatus $status, ?Employee $by, ?string $reason): void
    {
        $record->forceFill(['status' => match ($status) {
            CaseStatus::Clarifying => 'in_process',
            CaseStatus::Closed, CaseStatus::Lost => 'done',
            default => 'open',
        }])->save();
    }

    public function afterCaseCreated(Model $record, CrmCase $case): void
    {
        self::$createdFor = $record->id;
    }

    public function importQuery(): Builder
    {
        return ContactSubmission::query()->where('email', 'sync@example.test');
    }

    public function emailTargets(Model $record): array
    {
        return [];
    }
}
