<?php

namespace App\Services\Crm\Rules;

use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProductType;
use App\Enums\Sales\SalesDocumentStatus;
use App\Models\Crm\CrmCase;
use App\Models\SalesDocument;
use App\Services\Crm\CaseSources;
use App\Services\Crm\Sources\VacationRequestCaseSource;
use App\Services\Sales\SalesFormat;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;

/**
 * Camp and trip rules (plan v2, Phases 4 and 5). Offer sent: follow-up +3 days, never later than
 * 1 day before the offer's "Valid until". Its tasks in order: an accepted offer without
 * confirmation → "Send the booking confirmation" (Immediate); an expired or declined offer →
 * "Call the customer or set to Lost" (Immediate, nothing changes by itself, D34); then the first
 * reminder and the calls (+3 days each). Booked has no follow-up. Completed: the commission
 * invoice is 10 % of the confirmed offer's total (D37).
 */
class VacationRequestCaseRules extends SharedCaseRules
{
    public const TASK_SEND_CONFIRMATION = 'send_confirmation';

    public const TASK_OFFER_ENDED = 'offer_ended';

    /** Commission on camps and trips: share of the confirmed offer's total (D37). */
    public const COMMISSION_RATE = 0.10;

    private const ENDED_OFFER = [SalesDocumentStatus::Declined, SalesDocumentStatus::Expired];

    public function __construct(private CaseSources $sources)
    {
    }

    public function followUpOnEntry(CrmCase $case, CaseStatus $status): ?CarbonInterface
    {
        return match ($status) {
            CaseStatus::OfferSent => Carbon::today()->addDays($this->cappedDays(self::REMINDER_DAYS, $this->latestFollowUp($case))),
            CaseStatus::Booked => null,
            default => parent::followUpOnEntry($case, $status),
        };
    }

    /**
     * Camp and trip cases at Offer sent whose offer was accepted, declined or has expired.
     */
    public function immediateCandidates(): ?Builder
    {
        $statuses = [SalesDocumentStatus::Accepted->value, ...array_map(fn (SalesDocumentStatus $s) => $s->value, self::ENDED_OFFER)];

        return CrmCase::query()
            ->whereIn('product_type', [ProductType::Camp->value, ProductType::Trip->value])
            ->where('status', CaseStatus::OfferSent->value)
            ->whereExists(fn (QueryBuilder $q) => $q->selectRaw('1')
                ->from('sales_documents')
                ->whereColumn('sales_documents.source_type', 'crm_cases.source_type')
                ->whereColumn('sales_documents.source_id', 'crm_cases.source_id')
                ->whereIn('sales_documents.status', $statuses));
    }

    protected function tasksFor(CrmCase $case, array $doneTaskKeys): array
    {
        return match ($case->status) {
            CaseStatus::OfferSent => $this->offerTasks($case),
            default => parent::tasksFor($case, $doneTaskKeys),
        };
    }

    public function commissionLabel(CrmCase $case): ?string
    {
        $offer = $this->confirmedOffer($case);
        if ($offer === null || (float) $offer->total_amount <= 0) {
            return null;
        }

        return SalesFormat::money(round((float) $offer->total_amount * self::COMMISSION_RATE, 2), App::getLocale());
    }

    /**
     * @return list<CaseTask>
     */
    private function offerTasks(CrmCase $case): array
    {
        $offers = $this->offers($case);

        if ($offers->contains(fn (SalesDocument $o) => $o->status === SalesDocumentStatus::Accepted)) {
            return [$this->task(self::TASK_SEND_CONFIRMATION, immediate: true)];
        }

        // Ended only when no other offer is still waiting for the customer.
        $waiting = $offers->contains(fn (SalesDocument $o) => $o->status->isAwaitingCustomer());
        if (! $waiting && $offers->contains(fn (SalesDocument $o) => in_array($o->status, self::ENDED_OFFER, true))) {
            return [$this->task(self::TASK_OFFER_ENDED, immediate: true)];
        }

        return $this->reminderTasks($case, $this->latestFollowUp($case));
    }

    /**
     * One day before the newest sent offer's "Valid until".
     */
    private function latestFollowUp(CrmCase $case): ?CarbonInterface
    {
        $validUntil = $this->offers($case)
            ->filter(fn (SalesDocument $o) => $o->status->isAwaitingCustomer() && $o->valid_until !== null)
            ->max(fn (SalesDocument $o) => $o->valid_until);

        return $validUntil !== null ? Carbon::parse($validUntil)->subDay() : null;
    }

    private function offers(CrmCase $case)
    {
        $adapter = $this->sources->forType($case->source_type);
        $record = $this->sources->recordOf($case);

        return $adapter instanceof VacationRequestCaseSource && $record !== null ? $adapter->offers($record) : collect();
    }

    private function confirmedOffer(CrmCase $case): ?SalesDocument
    {
        $adapter = $this->sources->forType($case->source_type);
        $record = $this->sources->recordOf($case);

        return $adapter instanceof VacationRequestCaseSource && $record !== null ? $adapter->confirmedOffer($record) : null;
    }
}
