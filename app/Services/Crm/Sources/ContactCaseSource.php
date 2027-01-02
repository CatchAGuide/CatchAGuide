<?php

namespace App\Services\Crm\Sources;

use App\Contracts\Crm\CaseSourceAdapter;
use App\Enums\Crm\CaseChannel;
use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProcessType;
use App\Enums\Crm\ProductType;
use App\Models\ContactSubmission;
use App\Models\Crm\CrmCase;
use App\Models\Employee;
use App\Services\Booking\BookingStatusHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Contact messages (contact_submissions) → contact cases (Phase 7). From a tour, camp or trip page
 * the product is already assigned (D29). Their status is the CRM step since step 1.6: New,
 * Clarifying, Closed (after the hand-over) or Lost, mapped 1:1.
 */
class ContactCaseSource implements CaseSourceAdapter
{
    public const SOURCE_TYPE = 'contact';

    /** contact_submissions.source_type → the product its page belongs to. */
    private const PRODUCT_OF_SOURCE = [
        ContactSubmission::SOURCE_GUIDING => ProductType::Tour,
        ContactSubmission::SOURCE_CAMP => ProductType::Camp,
        ContactSubmission::SOURCE_VACATION => ProductType::Camp,
        ContactSubmission::SOURCE_TRIP => ProductType::Trip,
    ];

    public function __construct(private BookingStatusHistory $history)
    {
    }

    public function sourceType(): string
    {
        return self::SOURCE_TYPE;
    }

    public function modelClass(): string
    {
        return ContactSubmission::class;
    }

    public function syncs(Model $record): bool
    {
        return true;
    }

    /**
     * The product of the page the message was sent from, or null for the general contact form.
     */
    public static function productOf(ContactSubmission $record): ?ProductType
    {
        return $record->source_id ? (self::PRODUCT_OF_SOURCE[strtolower((string) $record->source_type)] ?? null) : null;
    }

    /**
     * @param  ContactSubmission  $record
     */
    public function caseAttributes(Model $record): array
    {
        $product = self::productOf($record);

        return [
            'product_type' => ProductType::Contact,
            'process_type' => $product !== null ? ProcessType::ProductPage : ProcessType::General,
            'channel' => CaseChannel::ContactForm,
            'customer_name' => $record->name ?: null,
            'customer_email' => $record->email ?: null,
            'customer_phone' => trim((string) $record->phone) ?: null,
            'language' => in_array($record->language, ['de', 'en'], true) ? $record->language : null,
            'listing_type' => $product?->value,
            'listing_id' => $product !== null ? (int) $record->source_id : null,
        ];
    }

    /**
     * @param  ContactSubmission  $record
     */
    public function statusFor(Model $record, ?CrmCase $case): CaseStatus
    {
        $status = CaseStatus::tryFrom((string) $record->status);

        return $status !== null && in_array($status, ContactSubmission::crmSteps(), true) ? $status : CaseStatus::New;
    }

    /**
     * @param  ContactSubmission  $record
     */
    public function writeStatus(Model $record, CaseStatus $status, ?Employee $by, ?string $reason): void
    {
        if (in_array($status, ContactSubmission::crmSteps(), true)) {
            $this->history->change($record, $status->value, $by);
        }
    }

    public function afterCaseCreated(Model $record, CrmCase $case): void
    {
    }

    public function importQuery(): Builder
    {
        return ContactSubmission::query();
    }

    public function emailTargets(Model $record): array
    {
        return [];
    }
}
