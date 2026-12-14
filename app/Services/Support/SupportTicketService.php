<?php

namespace App\Services\Support;

use App\Enums\SupportTicketStatus;
use App\Models\Employee;
use App\Models\SupportTicket;
use App\Models\SupportTicketAttachment;
use App\Models\SupportTicketMessage;
use App\Models\User;
use App\Services\AdminNotificationService;
use App\Services\Media\PrivateDocumentStorage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Support tickets of guides and customers: open one, reply from either side, close, reopen
 * (reopening, by the user or by staff, starts a follow-up ticket; the closed one stays closed).
 * Status follows who wrote last (user → open, CaG → answered). Files go to the private disk and
 * are handed out only through download() after an ownership check in the controller.
 */
class SupportTicketService
{
    public const PER_PAGE = 15;

    public function __construct(
        private readonly PrivateDocumentStorage $storage,
        private readonly SupportTicketMailer $mailer,
        private readonly AdminNotificationService $adminNotifications,
    ) {}

    /** Validation rules for a message's files (Livewire and admin form). */
    public static function attachmentRules(string $field): array
    {
        return [
            $field => ['array', 'max:'.(int) config('guide_area.support.max_files', 3)],
            $field.'.*' => ['file', 'max:'.(int) config('guide_area.support.max_kb', 10240), 'mimes:'.implode(',', config('guide_area.support.mimes', ['jpg', 'jpeg', 'png', 'webp', 'pdf']))],
        ];
    }

    public function paginateFor(User $user, int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        return SupportTicket::query()
            ->where('user_id', $user->id)
            ->orderByRaw("status = 'closed'")
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /** Tickets with a CaG reply the user hasn't answered yet (sidebar hint). */
    public function answeredCount(User $user): int
    {
        return SupportTicket::query()->where('user_id', $user->id)->where('status', SupportTicketStatus::Answered)->count();
    }

    /** @param list<UploadedFile> $files */
    public function open(User $user, string $topic, string $subject, string $body, array $files = []): SupportTicket
    {
        $ticket = DB::transaction(function () use ($user, $topic, $subject, $body, $files) {
            $ticket = SupportTicket::create([
                'user_id' => $user->id,
                'topic' => in_array($topic, SupportTicket::TOPICS, true) ? $topic : 'other',
                'subject' => trim($subject),
                'status' => SupportTicketStatus::Open,
                'language' => $this->language($user),
                'last_message_at' => now(),
            ]);
            $this->addMessage($ticket, $body, $files, user: $user);

            return $ticket->refresh();
        });

        $this->notifyAdmin($ticket, true);
        $this->mailer->opened($ticket);

        return $ticket;
    }

    /**
     * The user writes again. The first message on a follow-up ticket (reopenAsFollowUp) counts as
     * opening it: CaG is told about a new ticket only once there is something to read.
     *
     * @param  list<UploadedFile>  $files
     */
    public function replyAsUser(SupportTicket $ticket, User $user, string $body, array $files = []): SupportTicketMessage
    {
        abort_unless((int) $ticket->user_id === (int) $user->id, 404);

        $first = ! $ticket->messages()->exists();

        $message = DB::transaction(function () use ($ticket, $user, $body, $files) {
            $message = $this->addMessage($ticket, $body, $files, user: $user);
            $ticket->update(['status' => SupportTicketStatus::Open, 'last_message_at' => now(), 'closed_at' => null]);

            return $message;
        });

        $this->notifyAdmin($ticket, $first);
        $first ? $this->mailer->opened($ticket) : $this->mailer->userReplied($ticket, $message);

        return $message;
    }

    /**
     * The user reopens a closed ticket (Trello #1011): it stays closed, and a new ticket with its
     * own number starts that points back to it. Reopening twice returns the same follow-up.
     */
    public function reopenAsFollowUp(SupportTicket $closed, User $user): SupportTicket
    {
        abort_unless((int) $closed->user_id === (int) $user->id && $closed->isClosed(), 404);

        return $this->startFollowUp($closed);
    }

    /** Staff reopens a closed ticket in Admin: same as the user's reopen, a follow-up ticket. */
    public function reopen(SupportTicket $closed): SupportTicket
    {
        abort_unless($closed->isClosed(), 409);

        return $this->startFollowUp($closed);
    }

    private function startFollowUp(SupportTicket $closed): SupportTicket
    {
        return DB::transaction(function () use ($closed) {
            $existing = SupportTicket::query()->where('reopened_from_id', $closed->id)->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }

            return SupportTicket::create([
                'user_id' => $closed->user_id,
                'reopened_from_id' => $closed->id,
                'topic' => $closed->topic,
                'subject' => $closed->subject,
                'status' => SupportTicketStatus::Open,
                'language' => $closed->language ?: $this->language($closed->user),
                'last_message_at' => now(),
            ])->refresh();
        });
    }

    /** CaG answers; the user gets an email. @param list<UploadedFile> $files */
    public function replyAsStaff(SupportTicket $ticket, Employee $employee, string $body, array $files = [], bool $close = false): SupportTicketMessage
    {
        $message = DB::transaction(function () use ($ticket, $employee, $body, $files, $close) {
            $message = $this->addMessage($ticket, $body, $files, employee: $employee);
            $ticket->update([
                'status' => $close ? SupportTicketStatus::Closed : SupportTicketStatus::Answered,
                'last_message_at' => now(),
                'closed_at' => $close ? now() : null,
            ]);

            return $message;
        });

        $this->mailer->staffReplied($ticket, $message);

        return $message;
    }

    public function close(SupportTicket $ticket): void
    {
        $ticket->update(['status' => SupportTicketStatus::Closed, 'closed_at' => now()]);
    }

    public function download(SupportTicketAttachment $attachment): StreamedResponse
    {
        return $this->storage->download($attachment->disk, $attachment->path, $attachment->original_name, $attachment->mime);
    }

    /** @param list<UploadedFile> $files */
    private function addMessage(SupportTicket $ticket, string $body, array $files, ?User $user = null, ?Employee $employee = null): SupportTicketMessage
    {
        $message = $ticket->messages()->create([
            'user_id' => $user?->id,
            'employee_id' => $employee?->id,
            'body' => trim($body),
        ]);

        $folder = config('guide_area.support.folder', 'support-tickets').'/'.$ticket->id;
        foreach (array_slice($files, 0, (int) config('guide_area.support.max_files', 3)) as $file) {
            $message->attachments()->create([
                'disk' => $this->storage->diskName(),
                'path' => $this->storage->store($file, $folder),
                'original_name' => mb_substr($file->getClientOriginalName() ?: 'file', 0, 200),
                'mime' => $file->getMimeType(),
                'size' => (int) $file->getSize(),
            ]);
        }

        return $message;
    }

    private function notifyAdmin(SupportTicket $ticket, bool $new): void
    {
        try {
            $this->adminNotifications->notify(
                'support_ticket',
                __($new ? 'guide_area.support.admin.notify_new' : 'guide_area.support.admin.notify_reply', ['number' => $ticket->number]),
                $ticket->subject,
                ['link' => route('admin.support-tickets.show', $ticket), 'created_by' => null],
            );
        } catch (Throwable $e) {
            Log::warning('Support ticket admin notification failed', ['ticket' => $ticket->id, 'error' => $e->getMessage()]);
        }
    }

    private function language(User $user): string
    {
        return in_array($user->language, ['de', 'en'], true) ? $user->language : app()->getLocale();
    }
}
