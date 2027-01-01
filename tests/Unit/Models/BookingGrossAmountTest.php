<?php

namespace Tests\Unit\Models;

use App\Models\Booking;
use PHPUnit\Framework\TestCase;

class BookingGrossAmountTest extends TestCase
{
    private function booking(float $price, float $extras = 0.0, float $cag = 0.0): Booking
    {
        $booking = new Booking();
        $booking->setRawAttributes([
            'price' => $price,
            'total_extra_price' => $extras,
            'cag_percent' => $cag,
        ]);

        return $booking;
    }

    public function test_gross_is_price_and_does_not_double_count_extras(): void
    {
        // Checkout stores price = base + extras (e.g. 300 boat + 50 equipment).
        $booking = $this->booking(350.0, 50.0, 30.0);

        $this->assertSame(350.0, $booking->getGrossAmount());
        $this->assertSame(300.0, $booking->getBaseAmount());
        $this->assertSame(320.0, $booking->getGuideShareAmount());
    }

    public function test_gross_with_no_extras(): void
    {
        $booking = $this->booking(300.0, 0.0, 30.0);

        $this->assertSame(300.0, $booking->getGrossAmount());
        $this->assertSame(300.0, $booking->getBaseAmount());
        $this->assertSame(270.0, $booking->getGuideShareAmount());
    }
}
