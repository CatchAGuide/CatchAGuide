<?php

namespace Tests\Unit\Services\Finance;

use App\Services\Finance\ProvisionCalculator;
use App\Services\HelperService;
use Carbon\Carbon;
use Tests\TestCase;

/**
 * Trello #1021: flat 10 % service fee for bookings made from the cutoff date;
 * older bookings keep the tiered 10 / 7.5 / 3 % they were made under.
 */
class ProvisionCalculatorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'finance.service_fee_rate' => 0.10,
            'finance.flat_service_fee_from' => '2026-12-15',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_bookings_from_the_cutoff_pay_a_flat_ten_percent(): void
    {
        $calculator = new ProvisionCalculator();
        $bookedAt = Carbon::parse('2026-12-15 00:00:00');

        $this->assertEqualsWithDelta(20.0, $calculator->getProvisionAmount(200.0, $bookedAt), 0.001);
        $this->assertEqualsWithDelta(100.0, $calculator->getProvisionAmount(1000.0, $bookedAt), 0.001);
        $this->assertEqualsWithDelta(300.0, $calculator->getProvisionAmount(3000.0, $bookedAt), 0.001);
    }

    public function test_bookings_before_the_cutoff_keep_the_tiered_rates(): void
    {
        $calculator = new ProvisionCalculator();
        $bookedAt = Carbon::parse('2026-12-14 23:59:59');

        $this->assertSame(0.10, $calculator->getProvisionRate(350.0, $bookedAt));
        $this->assertSame(0.075, $calculator->getProvisionRate(1000.0, $bookedAt));
        $this->assertSame(0.075, $calculator->getProvisionRate(1500.0, $bookedAt));
        $this->assertSame(0.03, $calculator->getProvisionRate(3000.0, $bookedAt));
    }

    public function test_without_a_date_the_current_time_decides(): void
    {
        $calculator = new ProvisionCalculator();

        Carbon::setTestNow('2026-12-01 12:00:00');
        $this->assertSame(0.075, $calculator->getProvisionRate(1000.0));

        Carbon::setTestNow('2026-12-20 12:00:00');
        $this->assertSame(0.10, $calculator->getProvisionRate(1000.0));
    }

    public function test_an_empty_cutoff_applies_the_flat_rate_to_every_booking(): void
    {
        config(['finance.flat_service_fee_from' => null]);

        $this->assertSame(0.10, (new ProvisionCalculator())->getProvisionRate(3000.0, Carbon::parse('2024-01-01')));
    }

    public function test_new_booking_fee_uses_the_same_rule(): void
    {
        Carbon::setTestNow('2026-12-20 12:00:00');

        $this->assertEqualsWithDelta(89.8, app(HelperService::class)->calculateRates(898), 0.001);
    }

    public function test_tax_is_charged_on_the_service_fee(): void
    {
        config(['finance.tax_rate' => 0.19]);

        $this->assertEqualsWithDelta(19.0, (new ProvisionCalculator())->getTaxAmount(100.0), 0.001);
    }
}
