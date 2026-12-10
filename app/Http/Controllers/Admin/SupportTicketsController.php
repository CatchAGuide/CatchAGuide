<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\SupportTicket;
use App\Models\SupportTicketAttachment;
use App\Services\Support\SupportTicketService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Admin › Support tickets: inbox of guides' and customers' tickets, thread, reply, close/reopen. */
class SupportTicketsController extends Controller
{
    private const FILTERS = ['open', 'answered', 'closed', 'all'];

    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), self::FILTERS, true) ? $request->query('status') : 'open';
        $q = trim((string) $request->query('q', ''));

        $tickets = SupportTicket::query()
            ->with('user:id,firstname,lastname,email,is_guide')
            ->withCount('messages')
            // A follow-up started by "Reopen" shows up once the user has written in it (Trello #1011).
            ->has('messages')
            ->when($status !== 'all', fn (Builder $query) => $query->where('status', $status))
            ->when($q !== '', fn (Builder $query) => $query->where(fn (Builder $w) => $w
                ->where('number', 'like', '%'.$q.'%')
                ->orWhere('subject', 'like', '%'.$q.'%')
                ->orWhereHas('user', fn (Builder $u) => $u->where('email', 'like', '%'.$q.'%')
                    ->orWhere('lastname', 'like', '%'.$q.'%'))))
            ->orderByDesc('last_message_at')
            ->paginate(25)
            ->withQueryString();

        $counts = SupportTicket::query()->has('messages')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('admin.pages.support-tickets.index', compact('tickets', 'status', 'q', 'counts'));
    }

    public function show(SupportTicket $ticket): View
    {
        $ticket->load(['user', 'messages.attachments', 'messages.employee', 'reopenedFrom:id,number', 'followUp:id,reopened_from_id,number']);

        return view('admin.pages.support-tickets.show', compact('ticket'));
    }

    public function reply(Request $request, SupportTicket $ticket, SupportTicketService $tickets): RedirectResponse
    {
        // A closed ticket stays closed; "Reopen" starts a follow-up to write in (Trello #1011).
        abort_if($ticket->isClosed(), 409);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:10000'],
            'close' => ['nullable', 'boolean'],
        ] + SupportTicketService::attachmentRules('files'));

        $tickets->replyAsStaff($ticket, $this->employee(), $data['body'], $request->file('files', []), (bool) ($data['close'] ?? false));

        return redirect()->route('admin.support-tickets.show', $ticket)->with('message', __('guide_area.support.admin.reply_sent'));
    }

    public function close(SupportTicket $ticket, SupportTicketService $tickets): RedirectResponse
    {
        $tickets->close($ticket);

        return back()->with('message', __('guide_area.support.admin.closed'));
    }

    public function reopen(SupportTicket $ticket, SupportTicketService $tickets): RedirectResponse
    {
        $followUp = $tickets->reopen($ticket);

        return redirect()->route('admin.support-tickets.show', $followUp)
            ->with('message', __('guide_area.support.admin.reopened', ['number' => $ticket->number]));
    }

    public function file(SupportTicketAttachment $attachment, SupportTicketService $tickets): StreamedResponse
    {
        return $tickets->download($attachment);
    }

    private function employee(): Employee
    {
        /** @var Employee $employee */
        $employee = auth('employees')->user();

        return $employee;
    }
}
