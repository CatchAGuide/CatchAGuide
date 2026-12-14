<?php

namespace Tests\Unit\Guidings;

use Tests\TestCase;

/**
 * Trello #1021: step 6 (Price) of the tour editor shows the flat 10 % service fee,
 * not the old tiered commission (10 % / 7.5 % / 3 %).
 */
class TourEditorServiceFeeTextTest extends TestCase
{
    public function test_german_text_states_the_flat_service_fee(): void
    {
        $text = trans('newguidings.pricing_info_text', [], 'de');

        $this->assertStringContainsString('Service-Gebühr:', $text);
        $this->assertStringContainsString('10 % vom Gesamtpreis zzgl. USt., Rechnung nach der Tour', $text);
        $this->assertStringNotContainsString('7,5%', $text);
        $this->assertStringNotContainsString('3%', $text);
    }

    public function test_english_text_states_the_flat_service_fee(): void
    {
        $text = trans('newguidings.pricing_info_text', [], 'en');

        $this->assertStringContainsString('Service fee:', $text);
        $this->assertStringContainsString('10% of the total price plus VAT, invoiced after the tour', $text);
        $this->assertStringNotContainsString('7.5%', $text);
        $this->assertStringNotContainsString('3%', $text);
    }

    public function test_legacy_editor_fee_text_is_the_flat_service_fee(): void
    {
        $this->assertSame(
            'Service-Gebühr: 10 % vom Gesamtpreis zzgl. USt., Rechnung nach der Tour.',
            trans('profile.feeMsg', [], 'de')
        );
        $this->assertSame(
            'Service fee: 10% of the total price plus VAT, invoiced after the tour.',
            trans('profile.feeMsg', [], 'en')
        );

        foreach (['feeMsg1', 'feeMsg2', 'feeMsg3'] as $key) {
            $this->assertSame('profile.'.$key, trans('profile.'.$key, [], 'de'));
            $this->assertSame('profile.'.$key, trans('profile.'.$key, [], 'en'));
        }
    }
}
