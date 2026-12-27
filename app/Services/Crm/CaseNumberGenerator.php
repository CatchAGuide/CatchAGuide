<?php

namespace App\Services\Crm;

use App\Models\Booking;
use App\Models\Crm\CrmCase;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Case numbers CAG-YYMM-XXXX (D3): YYMM = month of creation, XXXX = 4 random characters without
 * look-alikes (no 0/O, 1/I/L). 31 characters give about 923,000 numbers per month. Tour cases
 * share the number with bookings.booking_number, so it must be free in both tables.
 */
class CaseNumberGenerator
{
    public const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private const ATTEMPTS = 25;

    public function generate(?CarbonInterface $createdAt = null): string
    {
        $prefix = 'CAG-'.($createdAt ?? Carbon::now())->format('ym').'-';

        for ($i = 0; $i < self::ATTEMPTS; $i++) {
            $number = $prefix.$this->randomPart();
            if (! $this->taken($number)) {
                return $number;
            }
        }

        throw new RuntimeException('No free case number found for '.$prefix);
    }

    public static function isValid(string $number): bool
    {
        return (bool) preg_match('/^CAG-\d{4}-['.self::ALPHABET.']{4}$/', $number);
    }

    private function randomPart(): string
    {
        $part = '';
        $max = strlen(self::ALPHABET) - 1;
        for ($i = 0; $i < 4; $i++) {
            $part .= self::ALPHABET[random_int(0, $max)];
        }

        return $part;
    }

    private function taken(string $number): bool
    {
        return CrmCase::query()->where('case_number', $number)->exists()
            || Booking::query()->where('booking_number', $number)->exists();
    }
}
