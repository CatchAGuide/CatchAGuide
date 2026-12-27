<?php

namespace App\Traits;

use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProductType;
use Illuminate\Database\Eloquent\Builder;

/**
 * Camp and trip requests, voucher orders and contact messages store the CRM step as their status
 * (step 1.6, D30), so the CRM and the legacy record sync 1:1. Before 27 Dec 2026 they stored
 * open / in_process / done with a done_reason; old status-history rows still carry those values.
 *
 * The using model defines crmProduct(): ProductType.
 */
trait HasCrmStatus
{
    /** Values written before the CRM; only found in old status-history rows. */
    private static array $legacyStatusKeys = ['open', 'in_process', 'done'];

    abstract public static function crmProduct(): ProductType;

    /**
     * The steps this kind of record goes through, value => label.
     *
     * @return array<string, string>
     */
    public static function statusOptions(): array
    {
        $options = [];
        foreach (static::crmSteps() as $step) {
            $options[$step->value] = $step->label(static::crmProduct());
        }

        return $options;
    }

    /**
     * statusOptions() plus the old values, for labelling status-history rows from before the CRM.
     *
     * @return array<string, string>
     */
    public static function historyStatusOptions(): array
    {
        $legacy = [];
        foreach (self::$legacyStatusKeys as $key) {
            $legacy[$key] = __('message.contact_request_status.'.$key);
        }

        return static::statusOptions() + $legacy;
    }

    /**
     * @return list<CaseStatus>
     */
    public static function crmSteps(): array
    {
        return CaseStatus::cases();
    }

    public function crmStatus(): CaseStatus
    {
        return CaseStatus::tryFrom((string) $this->status) ?? CaseStatus::New;
    }

    public function isWon(): bool
    {
        return in_array($this->crmStatus(), [CaseStatus::Booked, CaseStatus::Completed, CaseStatus::Closed], true);
    }

    public function statusLabel(): string
    {
        return $this->crmStatus()->label(static::crmProduct());
    }

    /** Booked, completed or closed: the guest booked. Used for revenue and review requests. */
    public function scopeWon(Builder $query): Builder
    {
        return $query->whereIn($query->qualifyColumn('status'), [
            CaseStatus::Booked->value,
            CaseStatus::Completed->value,
            CaseStatus::Closed->value,
        ]);
    }

    public function scopeStillOpen(Builder $query): Builder
    {
        return $query->whereIn($query->qualifyColumn('status'), CaseStatus::openValues());
    }
}
