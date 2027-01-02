<?php

namespace App\Services\Crm\Rules;

use App\Enums\Crm\CaseStatus;

/**
 * The starting content of Backoffice › Sales › Rules & logic: the rules the CRM applies today,
 * written out per product flow and step (the classes in this namespace, plan v2). Texts come from
 * crm.rules.* and crm.task.* in the admin's language; once saved they are stored as typed.
 *
 * Shape: ['flows' => [flowKey => ['steps' => [status => step]]], 'globals' => [key => bool]]
 * step: use, start, entry, follow_up {on, n, unit, reference, hint}, tasks [{mark, condition, keyword, text}]
 */
final class RuleSetDefaults
{
    /** Product flows in the order of the page's tabs, with the product whose step labels they use. */
    public const FLOWS = [
        'tour_system' => 'tour',
        'tour_manual' => 'tour',
        'camp' => 'camp',
        'trip' => 'trip',
        'voucher_order' => 'voucher',
        'voucher_request' => 'voucher',
        'contact' => 'contact',
    ];

    public const MARKS = ['immediate', 'due', 'waiting', 'open'];

    public const UNITS = ['days', 'immediately', 'none'];

    public const REFERENCES = ['after_event', 'after_date', 'before_arrival', 'before_valid_until', 'none'];

    public const GLOBALS = ['manual_until_status', 'fallback'];

    /**
     * @return array{flows: array<string, array{steps: array<string, array<string, mixed>>}>, globals: array<string, bool>}
     */
    public function build(): array
    {
        $flows = [];
        foreach (array_keys(self::FLOWS) as $flow) {
            $steps = [];
            foreach (CaseStatus::cases() as $status) {
                $steps[$status->value] = $this->step($flow, $status);
            }
            $flows[$flow] = ['steps' => $steps];
        }

        return ['flows' => $flows, 'globals' => array_fill_keys(self::GLOBALS, false)];
    }

    /**
     * @return array<string, mixed>
     */
    private function step(string $flow, CaseStatus $status): array
    {
        $tour = in_array($flow, ['tour_system', 'tour_manual'], true);
        $vacation = in_array($flow, ['camp', 'trip'], true);

        return match ($status) {
            CaseStatus::New => in_array($flow, ['tour_system', 'voucher_order'], true)
                ? $this->skip()
                : $this->use($this->text('entry.new.'.$flow), $this->followUp('immediately', 0, 'after_event', 'hint.new'), start: true),

            CaseStatus::Clarifying => match ($flow) {
                'tour_system', 'voucher_order' => $this->skip(),
                'contact' => $this->use($this->text('entry.clarifying'), $this->followUp('days', 1, 'after_event', 'hint.clarifying'), [
                    $this->task('due', 'product_page', ContactCaseRules::TASK_APPROVE_PRODUCT),
                    $this->task('due', 'general_message', ContactCaseRules::TASK_ASSIGN_PRODUCT),
                ]),
                default => $this->use($this->text('entry.clarifying'), $this->followUp('days', 1, 'after_event', 'hint.clarifying'), [
                    $this->task('due', 'not_answered', SharedCaseRules::TASK_ANSWER_CUSTOMER),
                ]),
            },

            CaseStatus::OfferSent => match (true) {
                $tour => $this->use($this->text('entry.offer_sent.'.$flow), $this->followUp('none', 0, 'none', 'hint.guide_deadline'), [
                    $this->task('immediate', 'guide_running_out', TourCaseRules::TASK_CALL_GUIDE),
                ], start: $flow === 'tour_system'),
                $vacation => $this->use($this->text('entry.offer_sent.vacation'), $this->followUp('days', SharedCaseRules::REMINDER_DAYS, 'after_event', 'hint.valid_until'), [
                    $this->task('immediate', 'offer_accepted', VacationRequestCaseRules::TASK_SEND_CONFIRMATION),
                    $this->task('immediate', 'offer_ended', VacationRequestCaseRules::TASK_OFFER_ENDED),
                    ...$this->reminders(),
                ]),
                $flow === 'voucher_request' => $this->use($this->text('entry.offer_sent.voucher_request'), $this->followUp('days', SharedCaseRules::REMINDER_DAYS, 'after_event', 'hint.suggestions'), $this->reminders()),
                default => $this->skip(),
            },

            CaseStatus::Booked => match (true) {
                $tour => $this->use($this->text('entry.booked.tour'), $this->followUp('none', 0, 'none', 'hint.tour_reminder')),
                $vacation => $this->use($this->text('entry.booked.vacation'), $this->followUp('none', 0, 'none', null)),
                $flow === 'voucher_order', $flow === 'voucher_request' => $this->use(
                    $this->text('entry.booked.'.$flow),
                    $this->followUp('days', VoucherCaseRules::ASK_GUIDE_DAYS, 'after_event', 'hint.ask_guide'),
                    [$this->task('due', 'paid_or_sent_open', VoucherCaseRules::TASK_ASK_GUIDE)],
                    start: $flow === 'voucher_order',
                ),
                default => $this->skip(),
            },

            CaseStatus::Completed => $flow === 'contact'
                ? $this->skip()
                : $this->use($this->text('entry.completed.'.match (true) {
                    $tour => 'tour',
                    $vacation => $flow,
                    default => 'voucher',
                }), $this->followUp('days', 1, $tour || $vacation ? 'after_date' : 'after_event', 'hint.invoice'), [
                    $this->task('due', 'invoice_missing', SharedCaseRules::TASK_CREATE_INVOICE),
                    $this->task('due', 'invoice_unpaid', SharedCaseRules::TASK_CHECK_PAYMENT),
                ]),

            CaseStatus::Closed => $this->use($this->text($flow === 'contact' ? 'entry.closed.contact' : 'entry.closed.paid'), $this->followUp('none', 0, 'none', 'hint.statistics')),

            CaseStatus::Lost => $tour
                ? $this->use($this->text('entry.lost.tour'), $this->followUp('none', 0, 'none', 'hint.no_further_step'), [
                    $this->task('immediate', 'booking_ended', TourCaseRules::TASK_CALL_GUEST),
                ])
                : $this->use($this->text('entry.lost.manual'), $this->followUp('none', 0, 'none', 'hint.no_further_step')),
        };
    }

    /**
     * @return list<array<string, string>>
     */
    private function reminders(): array
    {
        return [
            $this->task('due', 'first_reminder', SharedCaseRules::TASK_FIRST_REMINDER),
            $this->task('due', 'later_reminder', SharedCaseRules::TASK_CALL_CUSTOMER),
        ];
    }

    /**
     * @param  list<array<string, string>>  $tasks
     * @return array<string, mixed>
     */
    private function use(string $entry, array $followUp, array $tasks = [], bool $start = false): array
    {
        return ['use' => true, 'start' => $start, 'entry' => $entry, 'follow_up' => $followUp, 'tasks' => $tasks];
    }

    /**
     * @return array<string, mixed>
     */
    private function skip(): array
    {
        return ['use' => false, 'start' => false, 'entry' => '', 'follow_up' => $this->followUp('none', 0, 'none', null), 'tasks' => []];
    }

    /**
     * @return array{on: bool, n: int, unit: string, reference: string, hint: string}
     */
    private function followUp(string $unit, int $n, string $reference, ?string $hint): array
    {
        return ['on' => true, 'n' => $n, 'unit' => $unit, 'reference' => $reference, 'hint' => $hint === null ? '' : $this->text($hint)];
    }

    /**
     * @return array{mark: string, condition: string, keyword: string, text: string}
     */
    private function task(string $mark, string $condition, string $taskKey): array
    {
        return [
            'mark' => $mark,
            'condition' => $this->text('condition.'.$condition),
            'keyword' => __('crm.task.'.$taskKey.'.keyword'),
            'text' => __('crm.task.'.$taskKey.'.text'),
        ];
    }

    private function text(string $key): string
    {
        return __('crm.rules.defaults.'.$key);
    }
}
