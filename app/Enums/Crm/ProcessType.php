<?php

namespace App\Enums\Crm;

/**
 * Tour: system booking or manual. Voucher: order or request. Contact: general or from a
 * product page. Camps and trips: standard.
 */
enum ProcessType: string
{
    case Standard = 'standard';
    case System = 'system';
    case Manual = 'manual';
    case Order = 'order';
    case Request = 'request';
    case General = 'general';
    case ProductPage = 'product_page';

    public function label(): string
    {
        return __('crm.process.'.$this->value);
    }
}
