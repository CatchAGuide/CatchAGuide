<?php

namespace Tests\Feature\Crm;

use App\Enums\Crm\CaseChannel;
use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProcessType;
use App\Enums\Crm\ProductType;
use App\Models\Crm\CrmCase;
use App\Models\Employee;
use App\Services\Crm\CaseNumberGenerator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

abstract class CrmTestCase extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config(['crm.enabled' => true, 'backoffice.enabled' => true, 'app.url' => 'http://cag.local']);
        URL::forceRootUrl('http://cag.local');
    }

    protected function employee(string $name = 'CRM tester'): Employee
    {
        return Employee::factory()->create(['name' => $name.' '.Str::random(6)]);
    }

    protected function makeCase(array $attributes = []): CrmCase
    {
        return CrmCase::query()->create($attributes + [
            'case_number' => app(CaseNumberGenerator::class)->generate(),
            'product_type' => ProductType::Camp,
            'process_type' => ProcessType::Standard,
            'status' => CaseStatus::New,
            'status_changed_at' => Carbon::now()->subMinute(),
            'channel' => CaseChannel::Phone,
            'customer_name' => 'Test Customer '.Str::random(6),
            'customer_email' => Str::random(8).'@example.test',
            'follow_up_date' => Carbon::today(),
        ]);
    }
}
