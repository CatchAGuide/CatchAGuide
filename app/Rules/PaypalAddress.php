<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A PayPal e-mail address, or a paypal.me / paypal.com link (Trello #1024, spec 4.2). */
class PaypalAddress implements ValidationRule
{
    public static function isValid(?string $value): bool
    {
        $value = trim((string) $value);
        if ($value === '') {
            return false;
        }

        if (filter_var($value, FILTER_VALIDATE_EMAIL) !== false) {
            return true;
        }

        return (bool) preg_match('~^(https?://)?(www\.)?(paypal\.me|paypal\.com)/\S+$~i', $value);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::isValid(is_string($value) ? $value : null)) {
            $fail(__('guide_area.validation.paypal'));
        }
    }
}
