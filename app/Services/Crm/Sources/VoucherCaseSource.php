<?php

namespace App\Services\Crm\Sources;

use App\Contracts\Crm\CaseSourceAdapter;
use App\Enums\Crm\CaseChannel;
use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProcessType;
use App\Enums\Crm\ProductType;
use App\Enums\VoucherOrderKind;
use App\Models\Crm\CrmCase;
use App\Models\Employee;
use App\Models\VoucherOrder;
use App\Services\Booking\BookingStatusHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Voucher orders and voucher requests (voucher_orders) → voucher cases (Phase 6). Their status is
 * the CRM step since step 1.6, mapped 1:1 (D30). Orders start at Booked; the guide's paid and sent
 * ticks move them to Completed (GuideVoucherService); requests go through every step and become
 * an order in the same case (VoucherRequestConverter).
 */
class VoucherCaseSource implements CaseSourceAdapter
{
    public const SOURCE_TYPE = 'voucher_order';

    public function __construct(private BookingStatusHistory $history)
    {
    }

    public function sourceType(): string
    {
        return self::SOURCE_TYPE;
    }

    public function modelClass(): string
    {
        return VoucherOrder::class;
    }

    public function syncs(Model $record): bool
    {
        return true;
    }

    /**
     * @param  VoucherOrder  $record
     */
    public function caseAttributes(Model $record): array
    {
        $isRequest = $record->kind === VoucherOrderKind::Request;
        $name = trim($record->buyer_first_name.' '.$record->buyer_last_name);
        $phone = trim($record->buyer_phone_country_code.' '.$record->buyer_phone);

        return [
            'product_type' => ProductType::Voucher,
            'process_type' => $isRequest ? ProcessType::Request : ProcessType::Order,
            'channel' => $isRequest ? CaseChannel::LandingPage : CaseChannel::Website,
            'customer_name' => $name !== '' ? $name : null,
            'customer_email' => $record->buyer_email ?: null,
            'customer_phone' => $phone !== '' ? $phone : null,
            'language' => in_array($record->language, ['de', 'en'], true) ? $record->language : null,
            'listing_type' => $record->guiding_id ? 'tour' : null,
            'listing_id' => $record->guiding_id ?: null,
            'guests' => $record->number_of_guests ? (int) $record->number_of_guests : null,
        ];
    }

    /**
     * @param  VoucherOrder  $record
     */
    public function statusFor(Model $record, ?CrmCase $case): CaseStatus
    {
        return CaseStatus::tryFrom((string) $record->status)
            ?? ($record->kind === VoucherOrderKind::Request ? CaseStatus::New : CaseStatus::Booked);
    }

    /**
     * @param  VoucherOrder  $record
     */
    public function writeStatus(Model $record, CaseStatus $status, ?Employee $by, ?string $reason): void
    {
        $this->history->change($record, $status->value, $by);
    }

    public function afterCaseCreated(Model $record, CrmCase $case): void
    {
    }

    public function importQuery(): Builder
    {
        return VoucherOrder::query();
    }

    public function emailTargets(Model $record): array
    {
        return ['voucher_order_'.$record->getKey(), 'voucher_'.$record->getKey()];
    }
}
