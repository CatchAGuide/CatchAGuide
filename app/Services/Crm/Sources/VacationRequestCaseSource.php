<?php

namespace App\Services\Crm\Sources;

use App\Contracts\Crm\CaseSourceAdapter;
use App\Enums\Crm\CaseChannel;
use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProcessType;
use App\Enums\Crm\ProductType;
use App\Enums\GuestBookingType;
use App\Enums\Sales\SalesDocumentStatus;
use App\Exceptions\Crm\CaseStatusNotWritable;
use App\Models\BookingStatusChange;
use App\Models\CampVacationBooking;
use App\Models\Crm\CrmCase;
use App\Models\Employee;
use App\Models\SalesDocument;
use App\Models\TripBooking;
use App\Services\Booking\BookingStatusHistory;
use Illuminate\Database\Eloquent\Model;

/**
 * Camp and trip requests → cases (Phases 4 and 5). Their status is the CRM step since step 1.6,
 * so the mapping is 1:1 both ways (D30). The travel period comes from the confirmed offer once
 * there is one (start + nights, D36), before that from the request.
 */
abstract class VacationRequestCaseSource implements CaseSourceAdapter
{
    public function __construct(protected BookingStatusHistory $history)
    {
    }

    abstract protected function product(): ProductType;

    abstract protected function guestType(): GuestBookingType;

    /** sales_documents.source_type of this request's offers. */
    abstract public function offerSourceType(): string;

    public function syncs(Model $record): bool
    {
        return true;
    }

    /**
     * @param  CampVacationBooking|TripBooking  $record
     */
    public function caseAttributes(Model $record): array
    {
        $confirmed = $this->confirmedOffer($record);
        $from = $confirmed?->travel_from ?? $record->preferred_date;
        $to = $confirmed?->travel_to ?? $this->guestType()->lastDay($record);
        $name = trim((string) ($record->name ?: trim($record->first_name.' '.$record->last_name)));
        $language = $record->language;

        return [
            'product_type' => $this->product(),
            'process_type' => ProcessType::Standard,
            'channel' => CaseChannel::Website,
            'customer_name' => $name !== '' ? $name : null,
            'customer_email' => $record->email ?: null,
            'customer_phone' => trim($record->phone_country_code.' '.$record->phone) ?: null,
            'language' => in_array($language, ['de', 'en'], true) ? $language : null,
            'listing_type' => $this->product()->value,
            'listing_id' => $record->source_id ?: null,
            'travel_from' => $from?->toDateString(),
            'travel_to' => $to?->toDateString(),
            'guests' => $record->number_of_persons ? (int) $record->number_of_persons : null,
        ];
    }

    /**
     * @param  CampVacationBooking|TripBooking  $record
     */
    public function statusFor(Model $record, ?CrmCase $case): CaseStatus
    {
        return CaseStatus::tryFrom((string) $record->status) ?? CaseStatus::New;
    }

    /**
     * @param  CampVacationBooking|TripBooking  $record
     */
    public function writeStatus(Model $record, CaseStatus $status, ?Employee $by, ?string $reason): void
    {
        // Booked comes from sending the confirmation (SyncOfferToCase), never from the Status field (D35).
        if ($status === CaseStatus::Booked && $this->confirmedOffer($record) === null) {
            throw CaseStatusNotWritable::because('crm.offers.errors.confirm_first');
        }

        // The daily check (no employee) completes a request whose travel has ended.
        $historyReason = $status === CaseStatus::Completed && $by === null ? BookingStatusChange::REASON_TRAVEL_ENDED : null;

        $this->history->change($record, $status->value, $by, $historyReason);
    }

    public function afterCaseCreated(Model $record, CrmCase $case): void
    {
    }

    /**
     * The request's checkout, review and booking-link mails, plus the mails of its offers.
     */
    public function emailTargets(Model $record): array
    {
        $targets = [$this->mailTargetPrefix().$record->getKey(), $this->guestType()->value.'_'.$record->getKey()];
        foreach ($this->offers($record) as $offer) {
            $targets[] = 'sales_document_'.$offer->id;
        }

        return $targets;
    }

    /** email_logs.target prefix of the checkout mails, e.g. camp_vacation_booking_. */
    abstract protected function mailTargetPrefix(): string;

    /**
     * The request's offers, newest first (one request can have several, D31: all from its case).
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, SalesDocument>
     */
    public function offers(Model $record)
    {
        return SalesDocument::query()
            ->where('source_type', $this->offerSourceType())
            ->where('source_id', $record->getKey())
            ->orderByDesc('id')
            ->get();
    }

    public function confirmedOffer(Model $record): ?SalesDocument
    {
        return SalesDocument::query()
            ->where('source_type', $this->offerSourceType())
            ->where('source_id', $record->getKey())
            ->where('status', SalesDocumentStatus::Confirmed->value)
            ->orderByDesc('confirmation_sent_at')
            ->first();
    }
}
