<?php

namespace App\Enums\Crm;

enum ProductType: string
{
    case Tour = 'tour';
    case Camp = 'camp';
    case Trip = 'trip';
    case Voucher = 'voucher';
    case Contact = 'contact';

    public function label(): string
    {
        return __('crm.product.'.$this->value);
    }

    /**
     * Products the team can pick in "Add case". Contact cases only come from the contact form.
     *
     * @return list<self>
     */
    public static function manual(): array
    {
        return [self::Tour, self::Camp, self::Trip, self::Voucher];
    }

    /**
     * Process type of a case entered by hand.
     */
    public function manualProcess(): ProcessType
    {
        return match ($this) {
            self::Tour => ProcessType::Manual,
            self::Voucher => ProcessType::Request,
            self::Contact => ProcessType::General,
            default => ProcessType::Standard,
        };
    }
}
