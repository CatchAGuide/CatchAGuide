<?php

namespace Tests\Unit\Frontend;

use PHPUnit\Framework\TestCase;

class TourPaymentSectionTest extends TestCase
{
    private function projectPath(string $relative): string
    {
        return dirname(__DIR__, 3).DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
    }

    public function test_tour_page_includes_the_payment_and_cancellation_card(): void
    {
        $blade = (string) file_get_contents($this->projectPath('resources/views/pages/guidings/newIndex.blade.php'));
        $partial = (string) file_get_contents($this->projectPath('resources/views/pages/guidings/partials/tour-payment.blade.php'));

        $this->assertStringContainsString("@include('pages.guidings.partials.tour-payment')", $blade);
        $this->assertStringContainsString('tour-payment__steps', $partial);
        $this->assertStringContainsString('tour-payment__rules', $partial);
        $this->assertStringContainsString('tour-payment__pay', $partial);
        $this->assertStringContainsString("{{ __('booking.payment_card.title') }}", $partial);
        $this->assertStringContainsString("{{ __('booking.how_you_can_pay') }}", $partial);
        $this->assertStringNotContainsString('tour-payment__highlight', $partial);
        $this->assertStringNotContainsString('payment-icon me-2', $blade);
    }

    public function test_tour_payment_scss_styles_the_two_column_card(): void
    {
        $scss = (string) file_get_contents($this->projectPath('resources/sass/page/guiding.scss'));

        $this->assertStringContainsString('.tour-payment', $scss);
        $this->assertStringContainsString('&__steps', $scss);
        $this->assertStringContainsString('&__rules', $scss);
        $this->assertStringContainsString('&__note', $scss);
        $this->assertStringContainsString('&__pay', $scss);
        $this->assertStringNotContainsString('minmax(9.5rem, 1fr)', $scss);
    }
}
