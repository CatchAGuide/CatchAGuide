<?php

namespace App\Mail\Crm;

use App\Models\Crm\CrmCase;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * "Write email" in a case (D19, D38): a plain email the team writes, with booking@catchaguide.com
 * as reply-to. Logged in email_logs under the case (target crm_case_{id}), so it shows in the
 * case's activity log.
 */
class CaseMail extends Mailable
{
    use SerializesModels;

    public string $type = 'crm_case_email';

    public string $target;

    public string $language;

    public function __construct(public CrmCase $case, public string $mailSubject, public string $body)
    {
        $this->target = $case->emailTarget();
        $this->language = in_array($case->language, ['de', 'en'], true) ? $case->language : app()->getLocale();
    }

    public function build(): self
    {
        $replyTo = (string) config('crm.reply_to');

        return $this->subject($this->mailSubject)
            ->when($replyTo !== '', fn (self $mail) => $mail->replyTo($replyTo))
            ->view('mails.crm.case', ['title' => null, 'body' => $this->body])
            ->text('mails.crm.case-text', ['body' => $this->body]);
    }
}
