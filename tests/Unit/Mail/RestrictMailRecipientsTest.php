<?php

namespace Tests\Unit\Mail;

use App\Listeners\RestrictMailRecipients;
use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class RestrictMailRecipientsTest extends TestCase
{
    private function send(Email $email): ?bool
    {
        return (new RestrictMailRecipients)->handle(new MessageSending($email));
    }

    private function email(): Email
    {
        return (new Email)->from('booking@catchaguide.com')->subject('Booking accepted')->text('Hi')
            ->to('guide@example.com', 'lester@example.org')
            ->cc('guest@example.com')
            ->bcc('info@catchaguide.com');
    }

    public function test_keeps_only_allowed_recipients_outside_production(): void
    {
        $this->app['env'] = 'staging';
        config(['mail.restrict_recipients' => true, 'mail.recipient_allowlist' => ['lester@example.org', '@catchaguide.com']]);

        $email = $this->email();
        $this->assertNull($this->send($email));

        $this->assertSame(['lester@example.org'], array_map(fn ($a) => $a->getAddress(), $email->getTo()));
        $this->assertSame([], $email->getCc());
        $this->assertSame(['info@catchaguide.com'], array_map(fn ($a) => $a->getAddress(), $email->getBcc()));
    }

    public function test_cancels_the_email_when_nobody_is_left(): void
    {
        $this->app['env'] = 'staging';
        config(['mail.restrict_recipients' => true, 'mail.recipient_allowlist' => []]);

        $this->assertFalse($this->send($this->email()));
    }

    public function test_does_nothing_in_production_or_when_off(): void
    {
        config(['mail.restrict_recipients' => true, 'mail.recipient_allowlist' => []]);

        $this->app['env'] = 'production';
        $email = $this->email();
        $this->assertNull($this->send($email));
        $this->assertCount(2, $email->getTo());

        $this->app['env'] = 'staging';
        config(['mail.restrict_recipients' => false]);
        $email = $this->email();
        $this->assertNull($this->send($email));
        $this->assertCount(2, $email->getTo());
    }
}
