<?php

namespace App\Services\Crm;

use App\Enums\Crm\ActivityType;
use App\Enums\Crm\CaseStatus;
use App\Models\Crm\CrmActivity;
use App\Models\Crm\CrmCase;
use App\Models\EmailLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A case's one timeline (plan v2, "Activity log"): CRM activities plus the emails in email_logs,
 * newest first. Emails are matched by target: the case's own (crm_case_{id}) and its legacy
 * record's, as its adapter lists them. The full email body is never loaded here.
 */
class CaseTimeline
{
    private const EMAIL_LIMIT = 200;

    public function __construct(private CaseSources $sources)
    {
    }

    /**
     * @return Collection<int, array{at: Carbon, kind: string, title: string, body: ?string, who: ?string}>
     */
    public function for(CrmCase $case): Collection
    {
        $activities = $case->activities()->with('employee:id,name')->get()
            ->map(fn (CrmActivity $activity) => [
                'at' => $activity->created_at,
                'kind' => $activity->type->value,
                'title' => $this->title($case, $activity),
                'body' => $activity->type === ActivityType::TaskDone ? null : $activity->body,
                'who' => $activity->employee?->name,
            ]);

        $emails = EmailLog::query()
            ->whereIn('target', $this->emailTargets($case))
            // "Write email" is an activity with its author; skip its email_logs row.
            ->where('type', '!=', 'crm_case_email')
            ->latest('created_at')
            ->limit(self::EMAIL_LIMIT)
            ->get(['id', 'email', 'subject', 'type', 'target', 'created_at'])
            ->map(fn (EmailLog $log) => [
                'at' => $log->created_at,
                'kind' => 'email',
                'title' => __('crm.activity.email', ['email' => $log->email]),
                'body' => $log->subject,
                'who' => null,
            ]);

        return $activities->concat($emails)->sortByDesc(fn (array $entry) => $entry['at']?->timestamp ?? 0)->values();
    }

    /**
     * @return list<string>
     */
    private function emailTargets(CrmCase $case): array
    {
        $targets = [$case->emailTarget()];
        $record = $this->sources->recordOf($case);
        if ($record !== null) {
            $targets = array_merge($targets, $this->sources->forType($case->source_type)->emailTargets($record));
        }

        return array_values(array_unique($targets));
    }

    private function title(CrmCase $case, CrmActivity $activity): string
    {
        $meta = $activity->meta ?? [];

        return match ($activity->type) {
            ActivityType::Status => ($meta['from'] ?? null) === null
                ? __('crm.activity.created', ['status' => $this->statusLabel($case, $meta['to'] ?? null)])
                : __('crm.activity.status', [
                    'from' => $this->statusLabel($case, $meta['from']),
                    'to' => $this->statusLabel($case, $meta['to'] ?? null),
                ]),
            ActivityType::Owner => __('crm.activity.owner', [
                'from' => $meta['from_name'] ?? __('crm.case.nobody'),
                'to' => $meta['to_name'] ?? __('crm.case.nobody'),
            ]),
            ActivityType::FollowUp => __('crm.activity.follow_up', [
                'from' => $this->date($meta['from'] ?? null),
                'to' => $this->date($meta['to'] ?? null),
            ]),
            ActivityType::TaskDone => __('crm.activity.task_done', ['task' => $activity->body]),
            ActivityType::Email => __('crm.activity.email', ['email' => $meta['to'] ?? '–']),
            default => $activity->type->label(),
        };
    }

    private function statusLabel(CrmCase $case, ?string $value): string
    {
        $status = $value !== null ? CaseStatus::tryFrom($value) : null;

        return $status?->label($case->product_type) ?? '–';
    }

    private function date(?string $value): string
    {
        return $value !== null ? Carbon::parse($value)->format('d.m.Y') : __('crm.case.no_follow_up');
    }
}
