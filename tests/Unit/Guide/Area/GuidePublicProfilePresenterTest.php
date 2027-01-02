<?php

namespace Tests\Unit\Guide\Area;

use App\Enums\CertificateStatus;
use App\Enums\GuideStatus;
use App\Enums\GuideType;
use App\Models\GuideCertificate;
use App\Models\GuideTag;
use App\Models\User;
use App\Presenters\Guiding\GuidePublicProfilePresenter;
use App\Services\Guide\Area\GuideLanguageCatalog;
use App\Support\CountryList;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class GuidePublicProfilePresenterTest extends TestCase
{
    use DatabaseTransactions;

    private function guide(): User
    {
        return User::factory()->create([
            'firstname' => 'Lars',
            'is_guide' => 1,
            'guide_status' => GuideStatus::VERIFIED,
        ])->fresh(['information']);
    }

    private function certificate(User $guide, string $type, CertificateStatus $status, ?string $validUntil = null): void
    {
        GuideCertificate::create([
            'user_id' => $guide->id,
            'type' => $type,
            'file_disk' => 'local',
            'file_path' => 'guide-certificates/'.$guide->id.'/'.$type.'.pdf',
            'original_name' => $type.'.pdf',
            'mime' => 'application/pdf',
            'size' => 100,
            'valid_until' => $validUntil,
            'status' => $status->value,
        ]);
    }

    public function test_guide_without_guide_area_data_falls_back_to_first_name(): void
    {
        $profile = app(GuidePublicProfilePresenter::class)->present($this->guide());

        $this->assertSame('Lars', $profile['name']);
        $this->assertNull($profile['about']);
        $this->assertNull($profile['fishing_since']);
        $this->assertNull($profile['favorite_fish']);
        $this->assertSame([], $profile['languages']);
        $this->assertNull($profile['provider_type']);
        $this->assertSame([], $profile['specialties']);
        $this->assertSame([], $profile['good_for']);
        $this->assertSame([], $profile['verified_documents']);
        $this->assertSame([], $profile['legal_rows']);
    }

    public function test_display_name_and_tags_are_shown(): void
    {
        $guide = $this->guide();
        $guide->information->update(['display_name' => 'Lars from Elbe Guiding']);
        GuideTag::create(['user_id' => $guide->id, 'kind' => GuideTag::KIND_SPECIALTY, 'value' => 'Zander jigging', 'is_custom' => true, 'position' => 0]);
        GuideTag::create(['user_id' => $guide->id, 'kind' => GuideTag::KIND_GOOD_FOR, 'value' => 'Wheelchair friendly', 'is_custom' => true, 'position' => 0]);

        $profile = app(GuidePublicProfilePresenter::class)->present($guide->fresh(['information']));

        $this->assertSame('Lars from Elbe Guiding', $profile['name']);
        $this->assertSame(['Zander jigging'], $profile['specialties']);
        $this->assertSame(['Wheelchair friendly'], $profile['good_for']);
    }

    public function test_only_verified_unexpired_documents_are_listed(): void
    {
        $guide = $this->guide();
        $this->certificate($guide, 'boat_licence', CertificateStatus::Verified);
        $this->certificate($guide, 'first_aid', CertificateStatus::Verified, now()->subDay()->toDateString());
        $this->certificate($guide, 'liability_insurance', CertificateStatus::InReview);

        $profile = app(GuidePublicProfilePresenter::class)->present($guide);

        $this->assertSame([__('guide_area.certificates.types.boat_licence')], $profile['verified_documents']);
    }

    public function test_public_details_and_legal_rows_omit_empty_fields(): void
    {
        $guide = $this->guide();
        $guide->forceFill(['guide_type' => GuideType::COMPANY])->save();
        $guide->information->update([
            'display_name' => 'Hans-Peter',
            'about_me' => 'Pike on the Veluwemeer.',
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
        GuideTag::create(['user_id' => $guide->id, 'kind' => GuideTag::KIND_SPECIALTY, 'value' => 'Drop shot', 'is_custom' => true, 'position' => 0]);
        GuideTag::create(['user_id' => $guide->id, 'kind' => GuideTag::KIND_GOOD_FOR, 'value' => 'Kids welcome', 'is_custom' => true, 'position' => 0]);

        $profile = app(GuidePublicProfilePresenter::class)->present($guide->fresh(['information']));

        $this->assertSame('Hans-Peter', $profile['name']);
        $this->assertSame('Pike on the Veluwemeer.', $profile['about']);
        $this->assertSame(1999, $profile['fishing_since']);
        $this->assertSame('Pike', $profile['favorite_fish']);
        $catalog = app(GuideLanguageCatalog::class);
        $this->assertSame([
            $catalog->label('de'),
            $catalog->label('en'),
            $catalog->label('nl'),
        ], $profile['languages']);
        $this->assertSame(__('guidings.guide_provider_company'), $profile['provider_type']);
        $this->assertSame(['Drop shot'], $profile['specialties']);
        $this->assertSame(['Kids welcome'], $profile['good_for']);
        $this->assertSame([
            ['key' => 'provider_type', 'label' => __('guidings.guide_provider_type'), 'value' => __('guidings.guide_provider_company_trader')],
            ['key' => 'company', 'label' => __('guidings.guide_legal_company'), 'value' => 'Elbe Guiding GmbH'],
            ['key' => 'address', 'label' => __('guidings.guide_legal_address'), 'value' => 'Harbour Street 4, 46446 Emmerich, '.CountryList::name('DE')],
        ], $profile['legal_rows']);
    }

    public function test_legal_rows_skip_a_missing_company_and_fall_back_to_the_billing_address(): void
    {
        $guide = $this->guide();
        $guide->forceFill(['guide_type' => GuideType::PRIVATE])->save();
        $guide->information->update([
            'company_name' => '   ',
            'address' => null,
            'billing_address' => 'Kai',
            'billing_address_number' => '2',
            'billing_postal' => '20095',
            'billing_city' => 'Hamburg',
            'billing_country' => 'DE',
            'fishing_start_year' => 1800,
        ]);

        $profile = app(GuidePublicProfilePresenter::class)->present($guide->fresh(['information']));

        $this->assertNull($profile['fishing_since']);
        $this->assertSame(__('guidings.guide_provider_private'), $profile['provider_type']);
        $this->assertSame(['provider_type', 'address'], array_column($profile['legal_rows'], 'key'));
        $this->assertSame('Kai 2, 20095 Hamburg, '.CountryList::name('DE'), $profile['legal_rows'][1]['value']);
    }

    public function test_company_provider_uses_the_german_trader_label(): void
    {
        app()->setLocale('de');
        $guide = $this->guide();
        $guide->forceFill(['guide_type' => GuideType::COMPANY])->save();

        $profile = app(GuidePublicProfilePresenter::class)->present($guide->fresh(['information']));

        $this->assertSame('Unternehmen', $profile['provider_type']);
        $this->assertSame('Unternehmen (Unternehmer)', $profile['legal_rows'][0]['value']);
    }
}
