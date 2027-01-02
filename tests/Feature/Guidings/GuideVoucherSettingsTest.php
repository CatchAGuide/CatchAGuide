<?php

namespace Tests\Feature\Guidings;

use App\Enums\GuideStatus;
use App\Enums\VoucherDesign;
use App\Http\Livewire\Guide\VoucherSettings;
use App\Models\Employee;
use App\Models\FishingType;
use App\Models\Guiding;
use App\Models\User;
use App\Presenters\Voucher\VoucherOrderPresenter;
use App\Services\Guide\GuideVoucherSettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\TestCase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;

class GuideVoucherSettingsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'http://localhost']);
        URL::forceRootUrl('http://localhost');
        $this->withoutMiddleware([
            ThrottleRequests::class,
            ThrottleRequestsWithRedis::class,
        ]);
    }

    private function guide(): User
    {
        return User::factory()->create([
            'firstname' => 'Thomas',
            'lastname' => 'Berger',
            'is_guide' => 1,
            'guide_status' => GuideStatus::VERIFIED,
        ])->fresh();
    }

    private function actingAsEmployee(): void
    {
        $employee = Employee::query()->first();
        if (! $employee) {
            $this->markTestSkipped('No employee available for admin auth.');
        }

        $this->actingAs($employee, 'employees');
    }

    private function tour(User $guide, array $overrides = []): Guiding
    {
        $guiding = new Guiding();
        $guiding->forceFill(array_merge([
            'title' => 'Settings Tour '.uniqid(),
            'slug' => 'settings-tour-'.uniqid(),
            'location' => 'Speyer',
            'status' => 1,
            'max_guests' => 2,
            'duration' => 4,
            'duration_type' => 'hours',
            'price' => 0,
            'price_type' => 'per_person',
            'prices' => json_encode([['person' => 1, 'amount' => 100], ['person' => 2, 'amount' => 200]]),
            'pricing_extra' => json_encode([]),
            'fishing_type_id' => FishingType::query()->value('id'),
            'user_id' => $guide->id,
        ], $overrides))->save();

        return $guiding->fresh();
    }

    public function test_new_tours_and_guides_default_to_vouchers_on_with_the_standard_design(): void
    {
        $guide = $this->guide();

        $this->assertTrue($this->tour($guide)->acceptsVouchers());
        $this->assertSame(VoucherDesign::CagStandard, $guide->voucherDesign());
    }

    public function test_guide_sees_their_tours_and_design_options(): void
    {
        $guide = $this->guide();
        $tour = $this->tour($guide);
        $draft = $this->tour($guide, ['status' => 2]);
        $other = $this->tour($this->guide());
        // Old page: guides get the Guide Area version unless its kill switch is off.
        config(['guide_area.enabled' => false]);

        $this->actingAs($guide)
            ->get(route('profile.vouchers'))
            ->assertOk()
            ->assertSee(__('profile.vouchers.design_title'))
            ->assertSee('id="voucher_enabled_'.$tour->id.'"', false)
            ->assertSee('id="voucher_enabled_'.$draft->id.'"', false)
            ->assertSee(__('profile.vouchers.tour_inactive'))
            ->assertSeeInOrder(['id="voucher_enabled_'.$tour->id.'"', __('profile.vouchers.unpublished_group', ['count' => 1]), 'id="voucher_enabled_'.$draft->id.'"'], false)
            ->assertDontSee('id="voucher_enabled_'.$other->id.'"', false)
            ->assertSee(route('profile.vouchers.sample'), false);
    }

    public function test_non_guides_are_sent_to_the_guide_application(): void
    {
        $user = User::factory()->create(['is_guide' => 0, 'guide_status' => null])->fresh();
        $this->assertFalse($user->canViewGuideTools());

        $this->actingAs($user)->get(route('profile.vouchers'))->assertRedirect(route('profile.becomeguide'));
        $this->actingAs($user)->put(route('profile.vouchers.update'), ['voucher_design' => 'guide_own'])->assertForbidden();
        $this->actingAs($user)->get(route('profile.vouchers.sample'))->assertForbidden();
    }

    public function test_update_saves_the_design_and_only_touches_the_guides_own_tours(): void
    {
        $guide = $this->guide();
        $keep = $this->tour($guide);
        $switchOff = $this->tour($guide);
        $switchOn = $this->tour($guide, ['voucher_enabled' => false]);
        $foreign = $this->tour($this->guide());

        $this->actingAs($guide)
            ->put(route('profile.vouchers.update'), [
                'voucher_design' => VoucherDesign::GuideOwn->value,
                'voucher_enabled' => [$keep->id, $switchOn->id, $foreign->id],
            ])
            ->assertRedirect(route('profile.vouchers'))
            ->assertSessionHas('message', __('profile.vouchers.saved'));

        $this->assertSame(VoucherDesign::GuideOwn, $guide->fresh()->voucherDesign());
        $this->assertTrue($keep->fresh()->acceptsVouchers());
        $this->assertFalse($switchOff->fresh()->acceptsVouchers());
        $this->assertTrue($switchOn->fresh()->acceptsVouchers());
        $this->assertTrue($foreign->fresh()->acceptsVouchers());
    }

    public function test_unticking_every_tour_switches_vouchers_off_everywhere(): void
    {
        $guide = $this->guide();
        $tour = $this->tour($guide);

        $this->actingAs($guide)
            ->put(route('profile.vouchers.update'), ['voucher_design' => VoucherDesign::CagStandard->value])
            ->assertRedirect(route('profile.vouchers'));

        $this->assertFalse($tour->fresh()->acceptsVouchers());
    }

    public function test_update_rejects_an_unknown_design(): void
    {
        $guide = $this->guide();

        $this->actingAs($guide)
            ->put(route('profile.vouchers.update'), ['voucher_design' => 'gold'])
            ->assertSessionHasErrors('voucher_design');

        $this->assertSame(VoucherDesign::CagStandard, $guide->fresh()->voucherDesign());
    }

    public function test_sample_voucher_is_a_pdf(): void
    {
        $guide = $this->guide();

        $response = $this->actingAs($guide)->get(route('profile.vouchers.sample'));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    /**
     * Production's open_basedir blocks the system temp dir. Dompdf subsets fonts
     * there; when tempnam() fails the voucher preview is a 500. The renderer has
     * to switch to a project directory before it builds the PDF.
     */
    public function test_sample_voucher_renders_for_a_german_guide_without_the_system_temp_dir(): void
    {
        $guide = $this->guide();
        $guide->forceFill(['language' => 'Deutsch'])->save();
        $workDir = storage_path('framework/dompdf');
        config([
            'dompdf.options.temp_dir' => sys_get_temp_dir(),
            'dompdf.options.font_dir' => storage_path('fonts'),
            'dompdf.options.font_cache' => storage_path('fonts'),
        ]);

        $response = $this->actingAs($guide)->get(route('profile.vouchers.sample'));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertSame($workDir, config('dompdf.options.temp_dir'));
        $this->assertSame($workDir, config('dompdf.options.font_dir'));
        $this->assertSame($workDir, config('dompdf.options.font_cache'));
        $this->assertFileExists($workDir.DIRECTORY_SEPARATOR.'installed-fonts.json');
    }

    public function test_sample_voucher_uses_placeholder_names_and_guide_contact(): void
    {
        $order = app(GuideVoucherSettingsService::class)->sampleOrder($this->guide());
        $details = app(VoucherOrderPresenter::class)->details($order);

        $this->assertSame('Max Mustermann', $order->recipient_names);
        $this->assertSame('Martina Mustermann', $order->sender_name);
        $this->assertSame('Martin Mustermann', $details['guideName']);
        $this->assertSame('+49 1234567890', $details['guidePhone']);
        $this->assertSame('beispiel@beispiel.com', $details['guideEmail']);
    }

    public function test_guide_area_lists_only_active_tours_and_keeps_hidden_switches(): void
    {
        $guide = $this->guide();
        $live = $this->tour($guide, ['title' => 'Live pike tour', 'voucher_enabled' => true]);
        $off = $this->tour($guide, ['title' => 'Old deactivated tour', 'status' => 0, 'voucher_enabled' => true]);

        // Trello #1007: deactivated tours aren't listed, and switching all off leaves them alone.
        Livewire::actingAs($guide)->test(VoucherSettings::class)
            ->assertSee('Live pike tour')
            ->assertDontSee('Old deactivated tour')
            ->call('setAll', false)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertFalse((bool) $live->fresh()->voucher_enabled);
        $this->assertTrue((bool) $off->fresh()->voucher_enabled);
    }

    public function test_voucher_preview_follows_the_page_language_not_the_guides(): void
    {
        $guide = $this->guide();
        $guide->forceFill(['language' => 'de'])->save();
        $tour = $this->tour($guide);

        // Trello #1008: an English preview on catchaguide.com even for a German-speaking guide.
        app()->setLocale('en');
        $this->assertSame('en', app(GuideVoucherSettingsService::class)->sampleOrder($guide, $tour, 'en')->voucherLocale());
        $this->assertSame('de', app(GuideVoucherSettingsService::class)->sampleOrder($guide, $tour)->voucherLocale());
    }

    public function test_create_tour_form_offers_vouchers_switched_on_by_default(): void
    {
        $this->actingAs($this->guide())
            ->get(route('profile.newguiding'))
            ->assertOk()
            ->assertSee(__('newguidings.voucher_enabled'))
            ->assertSee('id="voucher_enabled_yes" checked', false)
            ->assertDontSee('id="voucher_enabled_no" checked', false);
    }

    public function test_voucher_switch_sits_on_the_pricing_step(): void
    {
        $html = $this->actingAs($this->guide())->get(route('profile.newguiding'))->assertOk()->getContent();

        $switch = strpos($html, 'id="voucher_enabled_yes"');
        $this->assertNotFalse($switch);
        $this->assertGreaterThan(strpos($html, 'id="step6"'), $switch);
        $this->assertLessThan(strpos($html, 'id="step7"'), $switch);
    }

    public function test_edit_tour_form_shows_the_tours_voucher_setting(): void
    {
        $guide = $this->guide();
        $tour = $this->tour($guide, ['voucher_enabled' => false]);

        $this->actingAs($guide)
            ->get(route('guidings.edit_newguiding', $tour))
            ->assertOk()
            ->assertSee('id="voucher_enabled_no" checked', false)
            ->assertDontSee('id="voucher_enabled_yes" checked', false);
    }

    public function test_admin_create_tour_form_offers_vouchers_switched_on_by_default(): void
    {
        $this->actingAsEmployee();

        $this->get(route('admin.guidings.create'))
            ->assertOk()
            ->assertSee(__('newguidings.voucher_enabled'))
            ->assertSee('id="voucher_enabled_yes" checked', false)
            ->assertDontSee('id="voucher_enabled_no" checked', false);
    }

    public function test_admin_edit_tour_form_shows_the_tours_voucher_setting(): void
    {
        $tour = $this->tour($this->guide(), ['voucher_enabled' => false]);
        $this->actingAsEmployee();

        $this->get(route('admin.guidings.edit', $tour))
            ->assertOk()
            ->assertSee('id="voucher_enabled_no" checked', false)
            ->assertDontSee('id="voucher_enabled_yes" checked', false);
    }

    public function test_saving_the_tour_form_updates_the_voucher_setting(): void
    {
        $guide = $this->guide();
        $tour = $this->tour($guide);

        $this->actingAs($guide)
            ->postJson(route('profile.newguiding.save-draft-sync'), $this->draftPayload($tour, ['voucher_enabled' => '0']))
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertFalse($tour->fresh()->acceptsVouchers());

        $this->actingAs($guide)
            ->postJson(route('profile.newguiding.save-draft-sync'), $this->draftPayload($tour, ['voucher_enabled' => '1']))
            ->assertOk();

        $this->assertTrue($tour->fresh()->acceptsVouchers());
    }

    public function test_saving_the_tour_form_without_the_field_keeps_the_voucher_setting(): void
    {
        $guide = $this->guide();
        $tour = $this->tour($guide, ['voucher_enabled' => false]);

        $this->actingAs($guide)
            ->postJson(route('profile.newguiding.save-draft-sync'), $this->draftPayload($tour))
            ->assertOk();

        $this->assertFalse($tour->fresh()->acceptsVouchers());
    }

    public function test_saving_the_tour_form_rejects_an_invalid_voucher_value(): void
    {
        $guide = $this->guide();
        $tour = $this->tour($guide);

        $this->actingAs($guide)
            ->postJson(route('profile.newguiding.save-draft-sync'), $this->draftPayload($tour, ['voucher_enabled' => 'maybe']))
            ->assertJsonValidationErrors('voucher_enabled');

        $this->assertTrue($tour->fresh()->acceptsVouchers());
    }

    private function draftPayload(Guiding $tour, array $overrides = []): array
    {
        return array_merge([
            'is_draft' => 1,
            'is_update' => 1,
            'guiding_id' => $tour->id,
            'title' => $tour->title,
            'location' => $tour->location,
            'latitude' => '49.3172',
            'longitude' => '8.4412',
        ], $overrides);
    }
}
