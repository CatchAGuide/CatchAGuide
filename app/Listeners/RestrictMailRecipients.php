<?php

namespace App\Listeners;

use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mime\Address;

/**
 * Outside production, removes every recipient not on config('mail.recipient_allowlist') and
 * cancels the email when nobody is left. Staging uses a copy of production data, and without this
 * accepting a booking there would mail the real guide. Never active in production.
 */
class RestrictMailRecipients
{
    public function handle(MessageSending $event): ?bool
    {
        if (app()->environment('production') || ! config('mail.restrict_recipients')) {
            return null;
        }

        $allowlist = config('mail.recipient_allowlist', []);
        $message = $event->message;
        $dropped = 0;

        $kept = [];
        foreach (['To', 'Cc', 'Bcc'] as $field) {
            $addresses = $message->{'get'.$field}();
            $allowed = array_values(array_filter($addresses, fn (Address $address) => $this->allowed($address, $allowlist)));
            $dropped += count($addresses) - count($allowed);
            if ($allowed === []) {
                $message->getHeaders()->remove($field);
            } else {
                $message->{strtolower($field)}(...$allowed);
            }
            $kept[$field] = count($allowed);
        }

        if ($dropped > 0) {
            Log::info('Mail recipients removed outside production', [
                'subject' => $message->getSubject(),
                'removed' => $dropped,
                'kept' => array_sum($kept),
            ]);
        }

        if (array_sum($kept) === 0) {
            return false;
        }

        return null;
    }

    /**
     * @param  list<string>  $allowlist
     */
    private function allowed(Address $address, array $allowlist): bool
    {
        $email = strtolower($address->getAddress());
        foreach ($allowlist as $entry) {
            if ($entry === $email || (str_starts_with($entry, '@') && str_ends_with($email, $entry))) {
                return true;
            }
        }

        return false;
    }
}
