<?php

namespace App\Http\Livewire\Customer;

use App\Models\SupportTicket;
use App\Services\Support\SupportTicketService;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * Support (/profile/support): the user's tickets (open first) and the form for a new one
 * (topic, subject, message, up to 3 files). Guides and customers use the same page.
 */
class Support extends Component
{
    use WithFileUploads;
    use WithPagination;

    public bool $composing = false;

    public string $topic = '';

    public string $subject = '';

    public string $body = '';

    /** @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile> */
    public array $files = [];

    public function mount(): void
    {
        // Straight to the form when there is nothing to list, or ?new=1 (e.g. from a "contact" link).
        $this->composing = request()->boolean('new')
            || ! SupportTicket::query()->where('user_id', auth()->id())->exists();
    }

    public function compose(): void
    {
        $this->composing = true;
    }

    public function cancel(): void
    {
        $this->reset(['composing', 'topic', 'subject', 'body', 'files']);
        $this->resetValidation();
    }

    public function removeFile(int $index): void
    {
        unset($this->files[$index]);
        $this->files = array_values($this->files);
    }

    public function submit(SupportTicketService $tickets)
    {
        $this->validate([
            'topic' => ['required', Rule::in(SupportTicket::TOPICS)],
            'subject' => ['required', 'string', 'min:3', 'max:150'],
            'body' => ['required', 'string', 'min:10', 'max:5000'],
        ] + SupportTicketService::attachmentRules('files'), [], [
            'topic' => __('guide_area.support.fields.topic'),
            'subject' => __('guide_area.support.fields.subject'),
            'body' => __('guide_area.support.fields.message'),
            'files' => __('guide_area.support.fields.files'),
            'files.*' => __('guide_area.support.fields.files'),
        ]);

        $ticket = $tickets->open(auth()->user(), $this->topic, $this->subject, $this->body, $this->files);
        session()->flash('support_created', $ticket->number);

        return $this->redirectRoute('profile.support.show', ['ticket' => $ticket->id]);
    }

    public function render(SupportTicketService $tickets)
    {
        return view('livewire.customer.support', [
            'tickets' => $tickets->paginateFor(auth()->user()),
            'topics' => SupportTicket::TOPICS,
        ]);
    }
}
