<?php

namespace Tests\Unit\Seo;

use App\Services\Seo\ListingMetaDescriptionBuilder;
use Tests\TestCase;

class ListingMetaDescriptionBuilderTest extends TestCase
{
    private ListingMetaDescriptionBuilder $builder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->builder = new ListingMetaDescriptionBuilder();
    }

    public function test_facts_lead_and_prose_fills_the_rest(): void
    {
        $this->assertSame(
            'Fishing camp in Småland: Pike · from €450. Quiet lakeside cabins with boats included.',
            $this->builder->compose('Fishing camp in Småland', ['Pike', null, '', 'from €450'], '<p>Quiet lakeside cabins with boats included.</p>'),
        );
    }

    public function test_long_text_is_cut_at_a_word_boundary_within_the_limit(): void
    {
        $prose = str_repeat('Wunderschöne Seen und kapitale Hechte erwarten dich. ', 10);

        $description = $this->builder->compose('Angelcamp in Schweden', ['Hecht'], $prose);

        $this->assertLessThanOrEqual(ListingMetaDescriptionBuilder::MAX_LENGTH, mb_strlen($description));
        $this->assertStringEndsWith('…', $description);
        $this->assertStringStartsWith('Angelcamp in Schweden: Hecht. Wunderschöne Seen', $description);
        $this->assertDoesNotMatchRegularExpression('/\s…$/u', $description);
        // The word before the ellipsis is whole, not sliced mid-word.
        $lastWord = preg_replace('/^.*\s(\S+)…$/u', '$1', $description);
        $this->assertStringContainsString($lastWord, $prose);
    }

    public function test_markup_and_entities_become_plain_text_without_glued_sentences(): void
    {
        $this->assertSame(
            'Tour: Barsch & Zander. Erster Satz. Zweiter Satz.',
            $this->builder->compose('Tour', ['Barsch &amp; Zander'], '<p>Erster&nbsp;Satz.</p><p>Zweiter   Satz.</p>'),
        );
    }

    public function test_prose_is_dropped_when_only_a_fragment_would_fit(): void
    {
        $facts = [str_repeat('x', 140)];

        $this->assertSame('Lead: ' . str_repeat('x', 140) . '.', $this->builder->compose('Lead', $facts, 'This would be cut to a stub.'));
    }

    public function test_trip_description_in_german(): void
    {
        app()->setLocale('de');

        $description = $this->builder->forTrip([
            'title' => 'Lachsreise',
            'region' => 'Lappland',
            'country' => 'norwegen',
            'target_species' => ['Lachs', 'Meerforelle', 'Äsche', 'Hecht'],
            'duration' => ['days' => 7, 'nights' => 6],
            'group_size' => ['min' => 2, 'max' => 6],
            'price' => ['per_person' => 1890],
            'description' => ['full' => 'Eine Woche am Fluss.'],
        ]);

        $this->assertSame(
            'Angelreise nach Lappland, Norwegen: Lachs, Meerforelle, Äsche · 7 Tage · bis 6 Gäste · ab 1.890 € pro Person. Eine Woche am Fluss.',
            $description,
        );
    }

    public function test_trip_description_in_english_with_singular_counts(): void
    {
        app()->setLocale('en');

        $description = $this->builder->forTrip([
            'title' => 'Day trip',
            'city' => 'Bergen',
            'country' => 'Norway',
            'duration' => ['days' => 1],
            'group_size' => ['max' => 1],
            'price' => ['per_person' => 1250],
        ]);

        $this->assertSame('Fishing trip to Bergen, Norway: 1 day · up to 1 guest · from €1,250 per person.', $description);
    }

    public function test_camp_description_uses_place_species_and_from_price(): void
    {
        app()->setLocale('de');

        $description = $this->builder->forCamp([
            'title' => 'Camp am See',
            'location' => 'Värnamo',
            'target_fish' => [['id' => 1, 'name' => 'Hecht'], ['id' => 2, 'name' => 'Zander']],
            'from_price' => 450,
            'description' => ['camp_description' => 'Hütten direkt am Wasser.'],
        ]);

        $this->assertSame('Angelcamp in Värnamo: Hecht, Zander · ab 450 €. Hütten direkt am Wasser.', $description);
    }

    public function test_without_a_place_the_title_leads(): void
    {
        app()->setLocale('en');

        $this->assertSame(
            'Lake camp: from €90.',
            $this->builder->forCamp(['title' => 'Lake camp', 'from_price' => 90]),
        );
    }
}
