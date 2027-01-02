<?php

namespace App\Services\Crm\Mail;

use App\Enums\Crm\ActivityType;
use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProcessType;
use App\Enums\Crm\ProductType;
use App\Mail\Crm\CaseMail;
use App\Models\Crm\CrmCase;
use App\Models\Employee;
use App\Services\Crm\CaseWorkflow;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;

/**
 * Sends a "Write email" from a case to the customer (D19, D38) and logs it with the employee. For
 * a voucher request, an email with tour suggestions moves the case to Suggestions sent.
 */
class CaseMailer
{
    public function __construct(private CaseWorkflow $workflow)
    {
    }

    public function send(CrmCase $case, string $subject, string $body, Employee $by, bool $suggestions = false): void
    {
        $to = trim((string) $case->customer_email);
        if ($to === '' || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException(__('crm.mail.errors.no_email'));
        }

        Mail::to($to, $case->customer_name ?: null)->send(new CaseMail($case, $subject, $body));

        $this->workflow->log($case, ActivityType::Email, $by, $subject, meta: ['to' => $to]);

        if ($suggestions && self::takesSuggestions($case)) {
            $this->workflow->changeStatus($case, CaseStatus::OfferSent, $by);
        }
    }

    /**
     * A voucher request still before its suggestions (D38).
     */
    public static function takesSuggestions(CrmCase $case): bool
    {
        return $case->product_type === ProductType::Voucher
            && $case->process_type === ProcessType::Request
            && in_array($case->status, [CaseStatus::New, CaseStatus::Clarifying], true);
    }
}
