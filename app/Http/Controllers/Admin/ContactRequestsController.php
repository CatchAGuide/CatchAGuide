<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactSubmission;
use App\Services\Booking\BookingStatusHistory;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ContactRequestsController extends Controller
{
    public function index(BookingStatusHistory $history)
    {
        $contactRequests = ContactSubmission::query()
            ->with('latestStatusChange.employee')
            ->latest()
            ->get();

        $statusSummaries = $contactRequests->mapWithKeys(fn (ContactSubmission $item) => [$item->id => $history->summary($item)]);

        return view('admin.pages.contact-requests.index', compact('contactRequests', 'statusSummaries'));
    }

    public function showComment(ContactSubmission $contactSubmission)
    {
        return response()->json([
            'id' => $contactSubmission->id,
            'admin_comment' => $contactSubmission->admin_comment,
        ]);
    }

    public function updateComment(Request $request, ContactSubmission $contactSubmission)
    {
        $validated = $request->validate([
            'admin_comment' => ['nullable', 'string'],
        ]);

        $contactSubmission->update([
            'admin_comment' => $validated['admin_comment'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Comment saved.',
        ]);
    }

    public function sendReply(Request $request)
    {
        $validated = $request->validate([
            'contact_submission_id' => ['required', 'integer', 'exists:contact_submissions,id'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string'],
        ]);

        $contactSubmission = ContactSubmission::findOrFail($validated['contact_submission_id']);

        if (empty($contactSubmission->email)) {
            return redirect()
                ->route('admin.contact-requests.index')
                ->with('error', __('admin.flash.no_recipient'));
        }

        try {
            Mail::send('emails.admin.contact-request-reply', ['body' => $validated['body']], function ($message) use ($contactSubmission, $validated) {
                $message->to($contactSubmission->email, $contactSubmission->name ?? null)
                    ->subject($validated['subject']);
            });
        } catch (Throwable $exception) {
            return redirect()
                ->route('admin.contact-requests.index')
                ->with('error', __('admin.flash.reply_failed'));
        }

        return redirect()
            ->route('admin.contact-requests.index')
            ->with('success', __('admin.flash.reply_sent', ['email' => e($contactSubmission->email)]));
    }

    public function updateStatus(Request $request, ContactSubmission $contactSubmission, BookingStatusHistory $history)
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(array_keys(ContactSubmission::statusOptions()))],
        ]);

        $history->change(
            $contactSubmission,
            $validated['status'],
            $request->user('employees'),
        );

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'status' => $contactSubmission->status,
                'status_label' => $contactSubmission->statusLabel(),
                'done_reason' => null,
                'status_summary' => $history->summary($contactSubmission),
            ]);
        }

        return redirect()
            ->route('admin.contact-requests.index')
            ->with('success', __('admin.flash.status_updated'));
    }

    public function statusHistory(ContactSubmission $contactSubmission, BookingStatusHistory $history)
    {
        return response()->json([
            'success' => true,
            'items' => $history->timeline($contactSubmission),
        ]);
    }
}
