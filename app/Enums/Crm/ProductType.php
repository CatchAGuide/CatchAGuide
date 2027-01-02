<?php

namespace App\Enums\Crm;

use App\Models\Camp;
use App\Models\Guiding;
use App\Models\Trip;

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
     * The listing model a case's `listing_type` points to. Vouchers and contact messages have no listing.
     *
     * @return class-string|null
     */
    public function listingModel(): ?string
    {
        return match ($this) {
            self::Tour => Guiding::class,
            self::Camp => Camp::class,
            self::Trip => Trip::class,
            default => null,
        };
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
     * The steps a case of this product can be set to. Contact cases skip Offer sent, Booked and
     * Completed: they are handed over to a product case or lost (plan v2, Phase 7).
     *
     * @return list<CaseStatus>
     */
    public function steps(): array
    {
        return $this === self::Contact
            ? [CaseStatus::New, CaseStatus::Clarifying, CaseStatus::Closed, CaseStatus::Lost]
            : CaseStatus::cases();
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
