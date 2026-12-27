<?php

namespace App\Services\Crm;

use App\Enums\Crm\ActivityType;
use App\Enums\Crm\CaseChannel;
use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProductType;
use App\Models\Crm\CrmCase;
use App\Models\Employee;
use App\Services\Crm\Rules\CaseRulesRegistry;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Add case": a request taken by phone, WhatsApp or email. One case per product ticked (D4),
 * owned by whoever enters it (D15), starting at New with no legacy record yet.
 */
class CaseCreator
{
    private const DETAIL_FIELDS = ['request', 'country', 'region', 'date_flexible', 'days', 'accommodations', 'boats'];

    public function __construct(
        private CaseNumberGenerator $numbers,
        private CaseRulesRegistry $rules,
        private CaseWorkflow $workflow,
    ) {
    }

    /**
     * @param  array{products: list<string>, channel: string, customer_name: string, customer_email?: ?string,
     *     customer_phone?: ?string, language?: ?string, guests?: ?int, travel_from?: ?string, travel_to?: ?string,
     *     call_note?: ?string}  $data  Validated input; request detail fields are optional.
     * @return Collection<int, CrmCase>
     */
    public function create(array $data, Employee $by): Collection
    {
        if (array_key_exists('date_flexible', $data)) {
            $data['date_flexible'] = filter_var($data['date_flexible'], FILTER_VALIDATE_BOOLEAN);
        }
        $details = array_filter(Arr::only($data, self::DETAIL_FIELDS), fn ($value) => $value !== null && $value !== '' && $value !== false);

        return DB::transaction(fn () => collect($data['products'])
            ->unique()
            ->map(fn (string $product) => $this->createOne(ProductType::from($product), $data, $details, $by))
            ->values());
    }

    private function createOne(ProductType $product, array $data, array $details, Employee $by): CrmCase
    {
        $case = new CrmCase([
            'case_number' => $this->numbers->generate(),
            'product_type' => $product,
            'process_type' => $product->manualProcess(),
            'status' => CaseStatus::New,
            'status_changed_at' => Carbon::now(),
            'channel' => CaseChannel::from($data['channel']),
            'customer_name' => $data['customer_name'],
            'customer_email' => $data['customer_email'] ?? null,
            'customer_phone' => $data['customer_phone'] ?? null,
            'language' => $data['language'] ?? null,
            'guests' => $data['guests'] ?? null,
            'travel_from' => $data['travel_from'] ?? null,
            'travel_to' => $data['travel_to'] ?? null,
            'request_details' => $details ?: null,
            'owner_id' => $by->id,
            'created_by_id' => $by->id,
        ]);
        $case->follow_up_date = $this->rules->for($product)->followUpOnEntry($case, CaseStatus::New);
        $case->save();

        $this->workflow->log($case, ActivityType::Status, $by, meta: ['from' => null, 'to' => CaseStatus::New->value]);
        if (filled($data['call_note'] ?? null)) {
            $this->workflow->addNote($case, ActivityType::Call, $data['call_note'], $by);
        }

        return $case;
    }
}
