<?php

namespace App\Http\Controllers\Admin\Crm;

use App\Enums\Crm\ActivityType;
use App\Enums\Crm\CaseStatus;
use App\Exceptions\Crm\CaseStatusNotWritable;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Crm\AddCaseNoteRequest;
use App\Http\Requests\Admin\Crm\AssignCaseOwnerRequest;
use App\Http\Requests\Admin\Crm\ChangeCaseStatusRequest;
use App\Http\Requests\Admin\Crm\SetFollowUpRequest;
use App\Models\Crm\CrmCase;
use App\Services\Crm\CaseWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * The forms on the case page: status, follow-up, owner, note or call, task done.
 */
class CaseActionsController extends Controller
{
    public function __construct(private CaseWorkflow $workflow)
    {
    }

    public function status(ChangeCaseStatusRequest $request, CrmCase $crmCase): RedirectResponse
    {
        try {
            $this->workflow->changeStatus(
                $crmCase,
                CaseStatus::from($request->validated('status')),
                $request->user('employees'),
                $request->validated('lost_reason'),
            );
        } catch (CaseStatusNotWritable $e) {
            // The legacy record refused the step (e.g. a pending tour set to Lost): nothing changed.
            return redirect()->route('backoffice.sales.cases.show', $crmCase)->with('crm_error', $e->getMessage())->withInput();
        }

        return $this->back($crmCase, 'crm.case.saved_status');
    }

    public function followUp(SetFollowUpRequest $request, CrmCase $crmCase): RedirectResponse
    {
        $this->workflow->setFollowUp($crmCase, $request->followUpDate(), $request->user('employees'));

        return $this->back($crmCase, 'crm.case.saved_follow_up');
    }

    public function owner(AssignCaseOwnerRequest $request, CrmCase $crmCase): RedirectResponse
    {
        $this->workflow->assignOwner($crmCase, $request->owner(), $request->user('employees'));

        return $this->back($crmCase, 'crm.case.saved_owner');
    }

    public function note(AddCaseNoteRequest $request, CrmCase $crmCase): RedirectResponse
    {
        $this->workflow->addNote(
            $crmCase,
            ActivityType::from($request->validated('type')),
            $request->validated('body'),
            $request->user('employees'),
        );

        return $this->back($crmCase, 'crm.case.saved_note');
    }

    public function taskDone(Request $request, CrmCase $crmCase, string $taskKey): RedirectResponse
    {
        try {
            $this->workflow->completeTask($crmCase, $taskKey, $request->user('employees'));
        } catch (InvalidArgumentException) {
            return redirect()->route('backoffice.sales.cases.show', $crmCase)->with('crm_error', __('crm.case.task_gone'));
        }

        return $this->back($crmCase, 'crm.case.saved_task');
    }

    private function back(CrmCase $crmCase, string $message): RedirectResponse
    {
        return redirect()->route('backoffice.sales.cases.show', $crmCase)->with('crm_notice', __($message));
    }
}
