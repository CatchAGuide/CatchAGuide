<?php

namespace App\Services\Crm\Contact;

use App\Enums\Crm\ActivityType;
use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProductType;
use App\Models\ContactSubmission;
use App\Models\Crm\CrmCase;
use App\Models\Employee;
use App\Services\Crm\CaseNumberGenerator;
use App\Services\Crm\CaseSources;
use App\Services\Crm\CaseWorkflow;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Hand-over of a contact case (plan v2, Phase 7, D7, D29): approving the assigned product, or
 * assigning one, creates a case of that product with its own number, starting at Clarifying, and
 * closes the contact case. Both point to each other (linked_case_id) and log it ("Continued as
 * CAG-…" / "Created from contact request CAG-…"). The product case has no legacy record yet: a
 * camp or trip gets its request with the first offer, a voucher its order when converted.
 */
class ContactHandover
{
    public function __construct(
        private CaseNumberGenerator $numbers,
        private CaseWorkflow $workflow,
        private CaseSources $sources,
    ) {
    }

    /**
     * @param  array{guests?: ?int, travel_from?: ?string, travel_to?: ?string}  $details
     */
    public function handOver(CrmCase $contact, ProductType $product, ?int $listingId, array $details, Employee $by): CrmCase
    {
        if ($contact->product_type !== ProductType::Contact || ! $contact->status->isOpen()) {
            throw new InvalidArgumentException('Only an open contact case can be handed over.');
        }
        if ($product === ProductType::Contact) {
            throw new InvalidArgumentException('A contact case is handed over to a product.');
        }

        $message = $this->message($contact);

        return DB::transaction(function () use ($contact, $product, $listingId, $details, $by, $message) {
            $case = new CrmCase([
                'case_number' => $this->numbers->generate(),
                'product_type' => $product,
                'process_type' => $product->manualProcess(),
                'channel' => $contact->channel,
                'customer_name' => $contact->customer_name,
                'customer_email' => $contact->customer_email,
                'customer_phone' => $contact->customer_phone,
                'language' => $contact->language,
                'listing_type' => $listingId ? $product->value : null,
                'listing_id' => $listingId,
                'guests' => $details['guests'] ?? null,
                'travel_from' => $details['travel_from'] ?? null,
                'travel_to' => $details['travel_to'] ?? null,
                'request_details' => $message !== null ? ['request' => $message] : null,
                'linked_case_id' => $contact->id,
                'owner_id' => $contact->owner_id ?? $by->id,
                'created_by_id' => $by->id,
                'opened_at' => Carbon::now(),
            ]);
            $this->workflow->enterStatus($case, CaseStatus::Clarifying, null, $by);
            $this->workflow->log($case, ActivityType::Link, $by, __('crm.handover.created_from', ['number' => $contact->case_number]), meta: [
                'case_id' => $contact->id,
                'case_number' => $contact->case_number,
            ]);

            $contact->linked_case_id = $case->id;
            $contact->save();
            $this->workflow->log($contact, ActivityType::Link, $by, __('crm.handover.continued_as', ['number' => $case->case_number]), meta: [
                'case_id' => $case->id,
                'case_number' => $case->case_number,
            ]);
            $this->workflow->changeStatus($contact, CaseStatus::Closed, $by);

            return $case;
        });
    }

    private function message(CrmCase $contact): ?string
    {
        $record = $this->sources->recordOf($contact);

        return $record instanceof ContactSubmission && filled($record->description) ? (string) $record->description : null;
    }
}
