<?php

namespace App\Enums\Crm;

/**
 * The 7 process steps every CRM case shares (plan v2, "Shared logic"). A product may skip steps.
 * Every case ends as Closed or Lost (D7); Lost can be reopened (D32).
 */
enum CaseStatus: string
{
    case New = 'new';
    case Clarifying = 'clarifying';
    case OfferSent = 'offer_sent';
    case Booked = 'booked';
    case Completed = 'completed';
    case Closed = 'closed';
    case Lost = 'lost';

    /**
     * "Offer sent" reads "Requested" for tours and "Suggestions sent" for vouchers.
     */
    public function label(?ProductType $product = null): string
    {
        if ($this === self::OfferSent && $product !== null) {
            return __('crm.status.offer_sent_'.$product->value);
        }

        return __('crm.status.'.$this->value);
    }

    public function badge(): string
    {
        return match ($this) {
            self::New => 'primary',
            self::Clarifying => 'info',
            self::OfferSent => 'warning',
            self::Booked => 'success',
            self::Completed => 'teal',
            self::Closed => 'dark',
            self::Lost => 'secondary',
        };
    }

    public function isOpen(): bool
    {
        return $this !== self::Closed && $this !== self::Lost;
    }

    /**
     * @return list<string>
     */
    public static function openValues(): array
    {
        return array_values(array_map(
            fn (self $status) => $status->value,
            array_filter(self::cases(), fn (self $status) => $status->isOpen()),
        ));
    }
}
