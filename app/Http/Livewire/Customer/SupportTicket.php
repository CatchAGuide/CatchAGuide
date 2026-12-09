<?php

namespace App\Http\Livewire\Customer;

use App\Models\SupportTicket as Ticket;
use App\Services\Support\SupportTicketService;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * One support ticket (/profile/support/{id}): the thread with CaG, a reply box and "Close
 * ticket". A closed ticket shows no reply box, only "Reopen ticket" (Trello #1011). Only the
 * ticket's own user gets here (controller).
 */
class SupportTicket extends Component
{
    use WithFileUploads;

    public int $ticketId;

    public string $body = '';

    /** @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile> */
    public array $files = [];

    public function mount(int $ticketId): void
    {
        $this->ticketId = $ticketId;
        $this->ticket(); // 404 for someone else's ticket
    }

    public function removeFile(int $index): void
    {
        unset($this->files[$index]);
        $this->files = array_values($this->files);
    }

    public function reply(SupportTicketService $tickets): void
    {
        $this->validate([
            'body' => ['required', 'string', 'min:2', 'max:5000'],
        ] + SupportTicketService::attachmentRules('files'), [], [
            'body' => __('guide_area.support.fields.message'),
            'files' => __('guide_area.support.fields.files'),
            'files.*' => __('guide_area.support.fields.files'),
        ]);

        $ticket = $this->ticket();
        if ($ticket->isClosed()) {
            $this->addError('body', __('guide_area.support.closed_no_reply'));

            return;
        }

        $tickets->replyAsUser($ticket, auth()->user(), $this->body, $this->files);
        $this->reset(['body', 'files']);
        $this->dispatch('guide-area-toast', message: __('guide_area.support.reply_sent'));
    }

    public function close(SupportTicketService $tickets): void
    {
        $tickets->close($this->ticket());
        $this->dispatch('guide-area-toast', message: __('guide_area.support.closed_flash'));
    }

    public function reopen(SupportTicketService $tickets): void
    {
        $ticket = $this->ticket();
        if ($ticket->isClosed()) {
            $tickets->reopen($ticket);
            $this->dispatch('guide-area-toast', message: __('guide_area.support.reopened_flash'));
        }
    }

    public function render()
    {
        return view('livewire.customer.support-ticket', [
            'ticket' => $this->ticket()->load(['messages.attachments', 'messages.employee']),
        ]);
    }

    private function ticket(): Ticket
    {
        return Ticket::query()->where('user_id', auth()->id())->find($this->ticketId ?? 0) ?? abort(404);
    }
}
