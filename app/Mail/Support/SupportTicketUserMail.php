<?php

namespace App\Mail\Support;

use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** To the user: "we got your ticket" (opened) or CaG's answer (replied), with a link to the ticket. */
class SupportTicketUserMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public const OPENED = 'opened';

    public const REPLIED = 'replied';

    // Properties for email logging
    public $type;
    public $language;
    public $target;

    public function __construct(
        public SupportTicket $ticket,
        public SupportTicketMessage $entry,
        public string $kind,
    ) {
        $this->type = 'support_ticket_'.$kind;
        $this->language = $ticket->language;
        $this->target = 'support_ticket_'.$ticket->id;
    }

    public function build()
    {
        return $this->view('mails.support.user', [
            'ticket' => $this->ticket,
            'entry' => $this->entry,
            'kind' => $this->kind,
            'url' => route('profile.support.show', $this->ticket),
        ])->subject(__('guide_area.support.mail.'.$this->kind.'_subject', ['number' => $this->ticket->number, 'subject' => $this->ticket->subject]));
    }
}
