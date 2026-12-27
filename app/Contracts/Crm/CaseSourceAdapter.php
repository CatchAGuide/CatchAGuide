<?php

namespace App\Contracts\Crm;

use App\Enums\Crm\CaseStatus;
use App\Models\Crm\CrmCase;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Connects one legacy table (bookings, camp_vacation_bookings, …) to the CRM. The legacy record
 * stays the source (D1); a status change in the CRM writes to it (D30). One adapter per product
 * phase, listed in config('crm.sources').
 */
interface CaseSourceAdapter
{
    /**
     * Value stored in crm_cases.source_type, e.g. "booking".
     */
    public function sourceType(): string;

    /**
     * @return class-string<Model>
     */
    public function modelClass(): string;

    /**
     * False for records that get no case (for example tour bookings without a status).
     */
    public function syncs(Model $record): bool;

    /**
     * Case columns copied from the record: product_type, process_type, channel, customer_*,
     * language, listing_*, travel_*, guests. Two optional keys are not copied on every sync:
     * case_number (an existing number of the record, used once when the case is created) and
     * lost_reason (why the record ended, used when the record moves the case to Lost).
     *
     * @return array<string, mixed>
     */
    public function caseAttributes(Model $record): array;

    /**
     * The step the record's legacy status maps to. $case is null when the case is new.
     */
    public function statusFor(Model $record, ?CrmCase $case): CaseStatus;

    /**
     * Writes a status set in the CRM to the record, through the existing services.
     */
    public function writeStatus(Model $record, CaseStatus $status, ?Employee $by, ?string $reason): void;

    /**
     * Runs once after a case was created for the record (tours copy the case number to
     * bookings.booking_number).
     */
    public function afterCaseCreated(Model $record, CrmCase $case): void;

    /**
     * Records the import command takes over (D2).
     */
    public function importQuery(): Builder;

    /**
     * email_logs.target values of the record's system emails, shown in the case.
     *
     * @return list<string>
     */
    public function emailTargets(Model $record): array;
}
