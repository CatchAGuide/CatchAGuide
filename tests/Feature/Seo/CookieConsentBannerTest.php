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
     * GA4 is listed under Necessary (always on); Google Ads (Marketing) is the only opt-in switch.
     * There is no Statistics category, and Clarity is not mentioned in the form (it still runs).
     */
    public function test_settings_page_shows_the_switches(): void
    {
        $html = $this->withSession(['locale' => 'en'])->get('http://catchaguide.com/cookie-settings')->assertOk()->getContent();

        $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $html);
        $this->assertStringContainsString('<div class="cag-cookie-panel" data-cookie-settings-panel>', $html);
        $this->assertStringContainsString('id="cookie-panel-page-necessary" checked disabled', $html);
        $this->assertStringNotContainsString('data-cookie-consent="analytics"', $html);
        $this->assertStringContainsString('data-cookie-consent="marketing"', $html);
        preg_match('/<div class="cag-cookie-panel" data-cookie-settings-panel>.*?<\/div>\s*<p class="cag-cookie-panel__saved"/s', $html, $panel);
        $this->assertNotEmpty($panel, 'Cookie settings panel markup missing.');
        $this->assertStringNotContainsString('Clarity', $panel[0]);
        $this->assertStringNotContainsString('Statistik', $panel[0]);
        $this->assertMatchesRegularExpression('/cookie-panel-page-necessary.*?<li>Google Analytics 4<\/li>.*?<li>Google Ads<\/li>/s', $html);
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
        $this->assertStringNotContainsString("setCookie('default_cookie', 'true');", $html);
        $this->assertStringNotContainsString('fadeIn(2000)', $html);
    }
}
