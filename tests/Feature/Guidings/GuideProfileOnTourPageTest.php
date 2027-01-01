<?php

namespace Tests\Feature\Guidings;

use App\Enums\GuideStatus;
use App\Enums\GuideType;
use App\Models\FishingType;
use App\Models\GuideTag;
use App\Models\Guiding;
use App\Models\User;
use App\Support\CountryList;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use App\Http\Middleware\DDoSProtectionMiddleware;

class GuideProfileOnTourPageTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'http://localhost']);
        URL::forceRootUrl('http://localhost');

        $this->withoutMiddleware([
            ThrottleRequests::class,
            DDoSProtectionMiddleware::class,
        ]);
    }

    public function test_tour_page_shows_guide_details_and_only_filled_legal_fields(): void
    {
        $about = 'Hans-Peter has been fishing since 1999 and knows the Veluwemeer and the waters around it like few others. His favourite target is pike, and he takes time to explain why a spot works.';
        $guiding = $this->createPublishedTour([
            'guide_type' => GuideType::COMPANY,
        ], [
            'display_name' => 'Hans-Peter',
            'about_me' => $about,
            'favorite_fish' => 'Pike',
            'languages' => 'German, English, Dutch',
            'fishing_start_year' => 1999,
            'company_name' => 'Elbe Guiding GmbH',
            'address' => 'Harbour Street',
            'address_number' => '4',
            'postal' => '46446',
            'city' => 'Emmerich',
            'country' => 'DE',
        ]);
        GuideTag::create(['user_id' => $guiding->user_id, 'kind' => GuideTag::KIND_GOOD_FOR, 'value' => 'Kids welcome', 'is_custom' => true, 'position' => 0]);
        GuideTag::create(['user_id' => $guiding->user_id, 'kind' => GuideTag::KIND_SPECIALTY, 'value' => 'Drop shot', 'is_custom' => true, 'position' => 0]);

        $html = $this->get($guiding->publicShowUrl())->assertOk()->getContent();

        $this->assertStringContainsString(__('guidings.guide_your_guide'), $html);
        $this->assertStringContainsString('Hans-Peter', $html);
        $this->assertStringContainsString('Veluwemeer', $html);
        $this->assertStringContainsString('js-btn-more-text', $html);
        $this->assertStringContainsString('data-fact="fishing_since"', $html);
        $this->assertStringContainsString('1999', $html);
        $this->assertStringContainsString('data-fact="provider_type"', $html);
        $this->assertStringContainsString(__('guidings.guide_provider_company'), $html);
        $this->assertStringContainsString('Pike', $html);
        $this->assertStringContainsString('Kids welcome', $html);
        $this->assertStringContainsString('Drop shot', $html);
        $this->assertStringContainsString('tour-guide__legal', $html);
        $this->assertStringContainsString(__('guidings.guide_legal_title'), $html);
        $this->assertStringContainsString('data-legal-field="provider_type"', $html);
        $this->assertStringContainsString(__('guidings.guide_provider_company_trader'), $html);
        $this->assertStringContainsString('data-legal-field="company"', $html);
        $this->assertStringContainsString('Elbe Guiding GmbH', $html);
        $this->assertStringContainsString('data-legal-field="address"', $html);
        $this->assertStringContainsString('Harbour Street 4, 46446 Emmerich, '.CountryList::name('DE'), $html);
    }

    public function test_tour_page_hides_the_legal_accordion_and_empty_facts(): void
    {
        $guiding = $this->createPublishedTour([], [
            'about_me' => 'Short bio.',
            'favorite_fish' => null,
            'languages' => null,
            'fishing_start_year' => null,
            'company_name' => null,
            'address' => null,
        ]);

        $html = $this->get($guiding->publicShowUrl())->assertOk()->getContent();

        $this->assertStringContainsString('tour-guide', $html);
        $this->assertStringContainsString('Short bio.', $html);
        $this->assertStringNotContainsString('js-btn-more-text', $html);
        $this->assertStringNotContainsString('tour-guide__legal', $html);
        $this->assertStringNotContainsString('data-legal-field=', $html);
        $this->assertStringNotContainsString('data-fact="fishing_since"', $html);
        $this->assertStringNotContainsString('data-fact="provider_type"', $html);
        $this->assertStringNotContainsString('data-fact="favorite_fish"', $html);
        $this->assertStringNotContainsString('data-fact="languages"', $html);
        $this->assertStringNotContainsString(__('guidings.guide_legal_title'), $html);
    }

    public function test_tour_page_omits_an_empty_address_when_the_company_is_known(): void
    {
        $guiding = $this->createPublishedTour([
            'guide_type' => GuideType::COMPANY,
        ], [
            'company_name' => 'Harbour Guides',
            'address' => null,
            'address_number' => null,
            'postal' => null,
            'city' => null,
            'country' => null,
            'billing_address' => null,
        ]);

        $html = $this->get($guiding->publicShowUrl())->assertOk()->getContent();

        $this->assertStringContainsString('data-legal-field="company"', $html);
        $this->assertStringContainsString('Harbour Guides', $html);
        $this->assertStringNotContainsString('data-legal-field="address"', $html);
    }

    /**
     * @param  array<string, mixed>  $userOverrides
     * @param  array<string, mixed>  $information
     */
    private function createPublishedTour(array $userOverrides = [], array $information = []): Guiding
    {
        $user = User::factory()->create(array_merge([
            'firstname' => 'Hans',
            'is_guide' => 1,
            'guide_status' => GuideStatus::VERIFIED,
            'profil_image' => null,
        ], $userOverrides));
        $user->information->update($information);

        $guiding = new Guiding();
        $guiding->forceFill([
            'title' => 'Guide Profile Tour '.uniqid(),
            'slug' => 'guide-profile-tour-'.uniqid(),
            'location' => 'Emmerich',
            'status' => 1,
            'max_guests' => 4,
            'duration' => 8,
            'price_type' => 'per_person',
            'price' => 150,
            'prices' => json_encode([
                ['person' => 1, 'amount' => 150],
            ]),
            'fishing_type_id' => FishingType::query()->value('id'),
            'user_id' => $user->id,
        ])->save();

        return $guiding->fresh(['user.information']);
    }
}
