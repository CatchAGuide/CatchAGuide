<?php

namespace App\Services;

use App\Services\Finance\ProvisionCalculator;
use Carbon\Carbon;
use Exception;

class HelperService {

    public function __construct(private readonly ProvisionCalculator $provisionCalculator)
    {
    }

    /**
     * Service fee for a booking made now (see ProvisionCalculator).
     */
    public function calculateRates($price)
    {
        return $this->provisionCalculator->getProvisionAmount((float) $price);
    }

    public function convertAmountToString($amount)
    {
        $string = twoString($amount);
        $return = str_replace('.', '', $string);
        return $return;
    }
}
