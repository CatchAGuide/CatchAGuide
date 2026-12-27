<?php

namespace Tests\Unit\Crm;

use App\Services\Crm\CaseNumberGenerator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CaseNumberGeneratorTest extends TestCase
{
    use DatabaseTransactions;

    public function test_number_has_the_cag_year_month_format_without_look_alikes(): void
    {
        $generator = new CaseNumberGenerator;

        for ($i = 0; $i < 50; $i++) {
            $number = $generator->generate(Carbon::create(2026, 12, 27));

            $this->assertMatchesRegularExpression('/^CAG-2612-[A-Z2-9]{4}$/', $number);
            $this->assertDoesNotMatchRegularExpression('/[01OIL]/', substr($number, 9));
            $this->assertTrue(CaseNumberGenerator::isValid($number));
        }
    }

    public function test_alphabet_has_31_characters_and_no_look_alikes(): void
    {
        $this->assertSame(31, strlen(CaseNumberGenerator::ALPHABET));
        foreach (['0', 'O', '1', 'I', 'L'] as $lookAlike) {
            $this->assertStringNotContainsString($lookAlike, CaseNumberGenerator::ALPHABET);
        }
    }

    public function test_invalid_numbers_are_rejected(): void
    {
        $this->assertFalse(CaseNumberGenerator::isValid('CAG-2612-0OIL'));
        $this->assertFalse(CaseNumberGenerator::isValid('CAG-26-ABCD'));
        $this->assertFalse(CaseNumberGenerator::isValid('#123'));
    }
}
