<?php

namespace App\Mail\Support;

use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** To CaG (mail.admin_email): a new ticket or a user's reply, with a link to the admin inbox. */
class SupportTicketAdminMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    // Properties for email logging
    public $type;
    public $language;
    public $target;

    public function __construct(
        public SupportTicket $ticket,
        public SupportTicketMessage $entry,
        public bool $isNew,
    ) {
        $this->type = $isNew ? 'admin_support_ticket_new' : 'admin_support_ticket_reply';
        $this->language = 'de';
        $this->target = 'support_ticket_'.$ticket->id;
    }

    public function build()
    {
        $user = $this->ticket->user;

        $mail = $this->view('mails.support.admin', [
            'ticket' => $this->ticket,
            'entry' => $this->entry,
            'isNew' => $this->isNew,
            'user' => $user,
            'url' => route('admin.support-tickets.show', $this->ticket),
        ])->subject(__($this->isNew ? 'guide_area.support.mail.admin_new_subject' : 'guide_area.support.mail.admin_reply_subject', [
            'number' => $this->ticket->number,
            'subject' => $this->ticket->subject,
        ]));

        return $user?->email ? $mail->replyTo($user->email, trim($user->firstname.' '.$user->lastname)) : $mail;
    }
}
