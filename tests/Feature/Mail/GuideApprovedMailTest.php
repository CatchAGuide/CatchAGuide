<?php

namespace Tests\Feature\Mail;

use App\Mail\Guide\GuideApprovedMail;
use App\Models\User;
use Tests\TestCase;

class GuideApprovedMailTest extends TestCase
{
    private function render(string $locale): string
    {
        config(['cag.security_contact' => 'security@example.com']);
        app()->setLocale($locale);

        $user = new User(['firstname' => 'Ana', 'email' => 'ana@example.com']);

        return (new GuideApprovedMail($user))->render();
    }

    public function test_approved_mail_warns_guides_about_phishing_in_english(): void
    {
        $html = $this->render('en');

        $this->assertStringContainsString(e(__('emails.guide_security_notice_title')), $html);
        $this->assertStringContainsString('never ask you to run a command', $html);
        $this->assertStringContainsString('security@example.com', $html);
    }

    public function test_approved_mail_warns_guides_about_phishing_in_german(): void
    {
        $html = $this->render('de');

        $this->assertStringContainsString('niemals bitten, einen Befehl', $html);
        $this->assertStringContainsString('security@example.com', $html);
    }
}
