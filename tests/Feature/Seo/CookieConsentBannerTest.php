<?php

namespace Tests\Feature\Seo;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class CookieConsentBannerTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * The popup only offers Accept all, Accept necessary only and a link to the settings page, in the page's
     * language; the switches live on /cookie-settings and in the profile.
     */
    public function test_popup_offers_the_three_choices_in_the_page_language(): void
    {
        $cases = [
            'en' => ['Accept all', 'Accept necessary only', 'Go to settings', 'Cookie settings'],
            'de' => ['Alle akzeptieren', 'Nur notwendige akzeptieren', 'Zu den Einstellungen', 'Cookie-Einstellungen'],
        ];

        // The domain picks the locale only in production; locally the session override does.
        foreach ($cases as $locale => [$acceptAll, $necessary, $settings, $footerLink]) {
            $html = $this->withSession(['locale' => $locale])->get('http://catchaguide.com/about-us')->assertOk()->getContent();
            $settingsUrl = 'http://catchaguide.com/cookie-settings';

            $this->assertSame(1, substr_count($html, 'id="cookie-consent-banner"'), $locale);
            $this->assertMatchesRegularExpression('/id="cookie-accept"[^>]*>'.preg_quote($acceptAll, '/').'</', $html);
            $this->assertMatchesRegularExpression('/id="cookie-decline"[^>]*>'.preg_quote($necessary, '/').'</', $html);
            $this->assertMatchesRegularExpression('/id="cookie-adjust-preferences"[^>]*href="'.preg_quote($settingsUrl, '/').'">'.preg_quote($settings, '/').'</', $html);
            $this->assertMatchesRegularExpression('/href="'.preg_quote($settingsUrl, '/').'"\s*>'.preg_quote($footerLink, '/').'<\/a>/', $html);
            $this->assertStringNotContainsString('<div class="cag-cookie-panel" data-cookie-settings-panel>', $html, 'The popup must not carry the switches.');
        }
    }

    /**
     * Necessary is always on; Statistics (GA4 + Clarity) and Marketing (Google Ads) are opt-in switches.
     */
    public function test_settings_page_shows_the_switches(): void
    {
        $html = $this->withSession(['locale' => 'en'])->get('http://catchaguide.com/cookie-settings')->assertOk()->getContent();

        $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $html);
        $this->assertStringContainsString('<div class="cag-cookie-panel" data-cookie-settings-panel>', $html);
        $this->assertStringContainsString('id="cookie-panel-page-necessary" checked disabled', $html);
        $this->assertStringContainsString('data-cookie-consent="analytics"', $html);
        $this->assertStringContainsString('data-cookie-consent="marketing"', $html);
        // The Statistics switch is not pre-checked or disabled: GA4 and Clarity need an active opt-in.
        $this->assertDoesNotMatchRegularExpression('/data-cookie-consent="analytics"[^>]*(checked|disabled)/', $html);
        preg_match('/<div class="cag-cookie-panel" data-cookie-settings-panel>.*?<\/div>\s*<p class="cag-cookie-panel__saved"/s', $html, $panel);
        $this->assertNotEmpty($panel, 'Cookie settings panel markup missing.');
        // GA4 and Clarity are listed under Statistics, not Necessary.
        $this->assertStringContainsString('>Statistics</label>', $panel[0]);
        $this->assertMatchesRegularExpression('/cookie-panel-page-necessary.*?cookie-panel-page-statistics.*?<li>Google Analytics 4<\/li>.*?<li>Microsoft Clarity<\/li>.*?<li>Google Ads<\/li>/s', $panel[0]);
        preg_match('/cookie-panel-page-necessary.*?cookie-panel-page-statistics/s', $panel[0], $necessary);
        $this->assertStringNotContainsString('Google Analytics', $necessary[0]);
        $this->assertStringNotContainsString('Clarity', $necessary[0]);
    }

    /**
     * German page: the category is called „Statistik“, and the popup names GA4 and Clarity visibly.
     */
    public function test_german_statistik_category_and_popup_list_clarity(): void
    {
        $html = $this->withSession(['locale' => 'de'])->get('http://catchaguide.de/cookie-settings')->assertOk()->getContent();

        $this->assertStringContainsString('>Statistik</label>', $html);
        $this->assertMatchesRegularExpression('/cookie-panel-page-statistics.*?<li>Google Analytics 4<\/li>.*?<li>Microsoft Clarity<\/li>/s', $html);

        $popup = $this->withSession(['locale' => 'de'])->get('http://catchaguide.de/about-us')->assertOk()->getContent();
        preg_match('/<p class="cag-cookie__text">(.*?)<\/p>/s', $popup, $intro);
        $this->assertNotEmpty($intro, 'Cookie popup text missing.');
        $this->assertStringContainsString('Statistik-Cookies (Google Analytics 4, Microsoft Clarity)', $intro[1]);
    }

    public function test_profile_settings_show_the_switches(): void
    {
        // Customers find the switches under Password & security (privacy tab), guides on their
        // Account & security page. The factory picks is_guide at random, so pin both.
        $customer = User::factory()->create(['is_guide' => false]);
        $html = $this->actingAs($customer)->get('http://catchaguide.com/profile/password?tab=privacy')->assertOk()->getContent();
        $this->assertStringContainsString('<div class="cag-cookie-panel" data-cookie-settings-panel>', $html);
        $this->assertStringContainsString('id="cookie-panel-profile-necessary" checked disabled', $html);
        $this->assertStringNotContainsString('data-cookie-accept-all', $html, 'Switches save on change (Trello #1010).');

        $guide = User::factory()->create(['is_guide' => true, 'guide_status' => 'verified']);
        $html = $this->actingAs($guide)->get('http://catchaguide.com/profile/settings')->assertOk()->getContent();
        $this->assertStringContainsString('<div class="cag-cookie-panel" data-cookie-settings-panel>', $html);
    }

    public function test_choices_are_remembered_for_a_year(): void
    {
        $html = $this->get('http://catchaguide.com/about-us')->assertOk()->getContent();

        $this->assertStringContainsString("setCookie('default_cookie', ONE_YEAR)", $html);
        $this->assertStringContainsString("setCookie(CHOICE_COOKIE, ONE_YEAR)", $html);
        $this->assertStringContainsString("choice.analytics ? setCookie('accept_analytics', ONE_YEAR) : deleteCookie('accept_analytics')", $html);
        // "Accept necessary only" turns Analytics off as well as Marketing.
        $this->assertStringContainsString('save({ analytics: false, marketing: false })', $html);
        $this->assertStringNotContainsString("setCookie('default_cookie', 'true');", $html);
        $this->assertStringNotContainsString('fadeIn(2000)', $html);
    }
}
