<?php

namespace App\Services\Support;

use App\Mail\Support\SupportTicketAdminMail;
use App\Mail\Support\SupportTicketUserMail;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Support ticket emails: confirmation to the user and a note to CaG (mail.admin_email) for a new
 * ticket, CaG for each user reply, the user for each CaG reply. A failed mail is logged and never
 * undoes the ticket or message.
 */
class SupportTicketMailer
{
    public function opened(SupportTicket $ticket): void
    {
        $message = $ticket->messages()->first();
        $this->toUser($ticket, new SupportTicketUserMail($ticket, $message, SupportTicketUserMail::OPENED));
        $this->toAdmin($ticket, new SupportTicketAdminMail($ticket, $message, true));
    }

    public function userReplied(SupportTicket $ticket, SupportTicketMessage $message): void
    {
        $this->toAdmin($ticket, new SupportTicketAdminMail($ticket, $message, false));
    }

    public function staffReplied(SupportTicket $ticket, SupportTicketMessage $message): void
    {
        $this->toUser($ticket, new SupportTicketUserMail($ticket, $message, SupportTicketUserMail::REPLIED));
    }

    private function toUser(SupportTicket $ticket, Mailable $mail): void
    {
        $email = $ticket->user?->email;
        if (! $email) {
            return;
        }

        $this->queue($ticket, $email, $mail->locale($ticket->language ?: app()->getLocale()));
    }

    private function toAdmin(SupportTicket $ticket, Mailable $mail): void
    {
        if ($admin = (string) config('mail.admin_email')) {
            $this->queue($ticket, $admin, $mail->locale('de'));
        }
    }

    private function queue(SupportTicket $ticket, string $recipient, Mailable $mail): void
    {
        try {
            Mail::to($recipient)->queue($mail);
        } catch (Throwable $e) {
            Log::error('Support ticket mail failed', ['ticket' => $ticket->id, 'mail' => $mail::class, 'error' => $e->getMessage()]);
        }
    }
}
