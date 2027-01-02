<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use App\Http\Middleware\DDoSProtectionMiddleware;

class FooterAccordionTest extends TestCase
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

    public function test_footer_renders_accordion_groups_and_contact(): void
    {
        $response = $this->get(route('additional.about_us'));

        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('cag-footer__accordion', $html);
        $this->assertStringContainsString('cag-footer__group', $html);
        $this->assertStringContainsString('cag-footer__group-title', $html);
        $this->assertStringContainsString('cag-footer__group-panel', $html);
        $this->assertStringContainsString('cag-footer__top-link', $html);
        $this->assertStringContainsString(__('homepage.footer_all_experiences'), $html);
        $this->assertStringContainsString(route('offers.index', [], false), $html);
        $this->assertStringContainsString(__('homepage.footer_group_tours'), $html);
        $this->assertStringContainsString(__('homepage.footer_group_vacations'), $html);
        $this->assertStringContainsString(__('homepage.footer_group_providers'), $html);
        $this->assertStringContainsString(__('homepage.footer_group_about'), $html);
        $this->assertStringContainsString(__('message.legal'), $html);
        $this->assertStringContainsString(__('message.miscellaneous'), $html);
        $this->assertStringContainsString(__('homepage.footer_by_country'), $html);
        $this->assertStringContainsString(__('homepage.offers_camps_title'), $html);
        $this->assertStringContainsString(__('homepage.offers_trips_title'), $html);
        $this->assertStringContainsString(route('targets.index', [], false), $html);
        $this->assertStringContainsString(route('guidings.methods', [], false), $html);
        $this->assertStringContainsString(route('vacations.camps.index', [], false), $html);
        $this->assertStringContainsString(route('vacations.trips.index', [], false), $html);
        $this->assertStringContainsString('data-cag-footer-accordion', $html);
        $this->assertStringContainsString('cag-footer__contact--brand', $html);
        $this->assertStringContainsString('cag-footer__contact--mobile', $html);
        $this->assertSame(1, substr_count($html, 'cag-footer__contact--mobile'));
        $this->assertStringContainsString("classList.contains('is-open')", $html);
        $this->assertStringContainsString('facebook.com/CatchAGuide', $html);
        $this->assertStringContainsString('instagram.com/catchaguide_official', $html);
        $this->assertStringContainsString('wa.me/', $html);
        $this->assertStringContainsString('footer-widget__social', $html);
        $this->assertStringContainsString('contact@catchaguide.com', $html);
        $this->assertStringContainsString('cag-footer__langs', $html);
        $this->assertStringContainsString('cag-footer__lang is-active', $html);
        $this->assertStringContainsString('name="language"', $html);
        $this->assertStringContainsString('value="de"', $html);
        $this->assertStringContainsString('value="en"', $html);
        $this->assertStringContainsString('© '.now()->year.' Catch A Guide', $html);
        $this->assertStringNotContainsString('<details', $html);
    }

    /**
     * /destination and /targets (the global cross-type hubs) and /vacations/countries had no
     * footer/nav link at all — sitemap presence alone doesn't give Google or users a discovery
     * path (see CLAUDE.md's "SEO / catalog page conventions"). Uses exact <a href="..."> markers
     * rather than plain substring checks, since e.g. targets.index's URL (/targets) is itself a
     * substring of guidings.targets.index's URL (/guidings/targets).
     */
    public function test_footer_links_to_cross_type_hubs_and_vacations_countries(): void
    {
        $response = $this->get(route('additional.about_us'));

        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString(__('homepage.footer_group_discover'), $html);
        $this->assertStringContainsString(__('homepage.footer_destinations'), $html);
        $this->assertStringContainsString(__('homepage.footer_target_species'), $html);
        $this->assertStringContainsString('href="'.route('destination').'"', $html);
        $this->assertStringContainsString('href="'.route('targets.index').'"', $html);
        $this->assertStringContainsString('href="'.route('vacations.countries').'"', $html);
    }

    public function test_bottom_nav_keeps_gray_inactive_and_coral_active_styles(): void
    {
        $home = (string) file_get_contents(resource_path('sass/page/home.scss'));
        $mobile = (string) file_get_contents(resource_path('sass/page/_home-mobile.scss'));

        $this->assertMatchesRegularExpression(
            '/\.cag-home-bottom-nav__item\s*\{[\s\S]*color:\s*var\(--cag-gray\)[\s\S]*&\.is-active\s*\{[\s\S]*color:\s*var\(--cag-coral\)/',
            $home
        );
        $this->assertStringNotContainsString('.cag-home-bottom-nav__item', $mobile);
        $this->assertStringContainsString('box-shadow: 0 80px 0 80px #fff', $home);
        $this->assertStringContainsString('&.is-vv-pinned', $home);
        $this->assertStringContainsString('--cag-bottom-nav-top', $home);
        $this->assertStringContainsString('z-index: 400', $home);
        $this->assertStringContainsString('&.is-label-nowrap span', $home);
        $this->assertStringContainsString('white-space: nowrap', $home);
    }

    public function test_footer_mobile_styles_hide_duplicate_contact_and_scroll_top(): void
    {
        $scss = (string) file_get_contents(resource_path('sass/layout/_footer.scss'));

        $this->assertStringContainsString('.cag-footer__contact--brand', $scss);
        $this->assertStringContainsString('display: none !important', $scss);
        $this->assertStringContainsString('a.scroll-to-top', $scss);
        $this->assertMatchesRegularExpression(
            '/\.cag-footer__contact--mobile,\s*\.cag-footer__langs\s*\{\s*display:\s*none/',
            $scss
        );
        $this->assertStringContainsString('grid-template-rows: 0fr', $scss);
        $this->assertStringContainsString('.cag-footer__group.is-open .cag-footer__group-panel', $scss);
        $this->assertStringContainsString('display: flex !important', $scss);
        $this->assertMatchesRegularExpression(
            '/@include media\(">=tablet"\)\s*\{\s*\.cag-footer__accordion\s*\{\s*display:\s*grid/',
            $scss
        );
    }

    public function test_destination_tiles_keep_flag_styles_on_mobile(): void
    {
        $mobile = (string) file_get_contents(resource_path('sass/page/_home-mobile.scss'));

        $this->assertDoesNotMatchRegularExpression(
            '/\.cag-home-destinations__flag\s*\{\s*display:\s*none/',
            $mobile
        );
        $this->assertStringNotContainsString('.cag-home-destinations__code', $mobile);
    }

    public function test_my_account_link_is_only_shown_to_signed_in_visitors(): void
    {
        // For guests and crawlers /profile/settings redirects to login: linking it on
        // every page sent Google through a 2-hop redirect.
        $settingsLink = 'href="'.route('profile.settings').'"';

        $guestHtml = $this->get(route('additional.about_us'))->assertOk()->getContent();
        $this->assertStringNotContainsString($settingsLink, $guestHtml);

        $memberHtml = $this->actingAs(User::factory()->create())
            ->get(route('additional.about_us'))->assertOk()->getContent();
        $this->assertStringContainsString($settingsLink, $memberHtml);
    }
}
