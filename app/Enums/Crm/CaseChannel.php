<?php

namespace App\Enums\Crm;

enum CaseChannel: string
{
    case Website = 'website';
    case ContactForm = 'contact_form';
    case LandingPage = 'landing_page';
    case Phone = 'phone';
    case Whatsapp = 'whatsapp';
    case Email = 'email';
    case Other = 'other';

    public function label(): string
    {
        return __('crm.channel.'.$this->value);
    }

    /**
     * Channels for a case entered by hand.
     *
     * @return list<self>
     */
    public static function manual(): array
    {
        return [self::Phone, self::Whatsapp, self::Email, self::Other];
    }
}
