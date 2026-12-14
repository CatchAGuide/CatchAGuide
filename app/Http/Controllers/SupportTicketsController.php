<?php

namespace App\Http\Controllers;

use App\Models\SupportTicket;
use App\Models\SupportTicketAttachment;
use App\Services\Support\SupportTicketService;
use Illuminate\Contracts\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Support (Guide Area / customer area): the signed-in user's tickets and one ticket's thread,
 * both Livewire pages in the Guide Area design, plus downloads of the ticket's files.
 */
class SupportTicketsController extends Controller
{
    public function index(): View
    {
        return view('customer-area.page', [
            'component' => 'customer.support',
            'params' => [],
            'title' => __('guide_area.support.title'),
        ]);
    }

    public function show(SupportTicket $ticket): View
    {
        abort_unless((int) $ticket->user_id === (int) auth()->id(), 404);

        return view('customer-area.page', [
            'component' => 'customer.support-ticket',
            'params' => ['ticketId' => $ticket->id],
            'title' => $ticket->number.' · '.$ticket->subject,
        ]);
    }

    public function file(SupportTicketAttachment $attachment, SupportTicketService $tickets): StreamedResponse
    {
        abort_unless((int) $attachment->message?->ticket?->user_id === (int) auth()->id(), 404);

        return $tickets->download($attachment);
    }
}
