<?php

namespace App\Services\Finance;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * The Catch A Guide service fee (provision) charged to providers.
 *
 * Bookings made on or after `finance.flat_service_fee_from` pay the flat
 * `finance.service_fee_rate` (10 %). Older bookings keep the tiered rates they
 * were made under: 10 % up to €350, 7.5 % up to €1,500, 3 % above.
 */
class ProvisionCalculator
{
    private const LEGACY_TIERS = [
        [350.0, 0.10],
        [1500.0, 0.075],
    ];

    private const LEGACY_TOP_RATE = 0.03;

    /**
     * @param  CarbonInterface|null  $bookedAt  When the booking was made; null means now.
     */
    public function getProvisionRate(float $price, ?CarbonInterface $bookedAt = null): float
    {
        if ($this->usesFlatRate($bookedAt)) {
            return (float) config('finance.service_fee_rate', 0.10);
        }

        foreach (self::LEGACY_TIERS as [$upTo, $rate]) {
            if ($price <= $upTo) {
                return $rate;
            }
        }

        return self::LEGACY_TOP_RATE;
    }

    public function getProvisionAmount(?float $price, ?CarbonInterface $bookedAt = null): ?float
    {
        if ($price === null) {
            return null;
        }

        return $price * $this->getProvisionRate($price, $bookedAt);
    }

    public function getTaxAmount(?float $provisionAmount): ?float
    {
        if ($provisionAmount === null) {
            return null;
        }

        $rate = (float) config('finance.tax_rate', 0.19);
        return $provisionAmount * $rate;
    }

    public function usesFlatRate(?CarbonInterface $bookedAt = null): bool
    {
        $from = config('finance.flat_service_fee_from');
        if (blank($from)) {
            return true;
        }

        return ($bookedAt ?? now())->greaterThanOrEqualTo(Carbon::parse($from)->startOfDay());
    }
}
