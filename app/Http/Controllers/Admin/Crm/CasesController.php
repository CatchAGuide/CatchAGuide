<?php

namespace App\Http\Controllers\Admin\Crm;

use App\Enums\Crm\CaseChannel;
use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProductType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Crm\StoreCaseRequest;
use App\Http\Requests\Admin\Crm\SetFollowUpRequest;
use App\Models\Crm\CrmCase;
use App\Models\Employee;
use App\Services\Crm\CaseCreator;
use App\Services\Crm\CaseListQuery;
use App\Services\Crm\CaseListingTitles;
use App\Services\Crm\CaseNeighbours;
use App\Services\Crm\CaseProductPanel;
use App\Services\Crm\CaseTimeline;
use App\Services\Crm\CaseWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin › Sales › All requests, the case page and Add case.
 */
class CasesController extends Controller
{
    public function index(Request $request, CaseListQuery $query, CaseListingTitles $listingTitles): View
    {
        $filters = $request->only(['product', 'status', 'owner', 'follow_up', 'q', 'channel', 'travel', 'wrap_up', 'sort', 'dir']);
        // Opening the list shows the open cases, as in the mockup; ?status=all shows every case.
        $filters['status'] = ($filters['status'] ?? 'open') === 'all' ? null : ($filters['status'] ?? 'open');
        $me = $request->user('employees');

        $cases = $query->paginate($filters, $me);

        return view('admin.pages.crm.index', [
            'filters' => $filters,
            'cases' => $cases,
            'listingTitles' => $listingTitles->for($cases->getCollection()),
            'statusCounts' => $query->statusCounts($filters, $me),
            'optionCounts' => $query->optionCounts($filters, $me),
            'wrapUpCounts' => $query->wrapUpCounts($filters, $me),
            'wrapUpFilters' => CaseListQuery::WRAP_UP_FILTERS,
            'products' => ProductType::cases(),
            'statuses' => CaseStatus::cases(),
            'channels' => CaseChannel::cases(),
            'employees' => $this->employees(),
            'followUpFilters' => CaseListQuery::FOLLOW_UP_FILTERS,
            'travelFilters' => CaseListQuery::TRAVEL_FILTERS,
        ]);
    }

    public function create(): View
    {
        return view('admin.pages.crm.create', [
            'products' => ProductType::manual(),
            'channels' => CaseChannel::manual(),
        ]);
    }

    public function store(StoreCaseRequest $request, CaseCreator $creator): RedirectResponse
    {
        $cases = $creator->create($request->validated(), $request->user('employees'));

        $notice = __('crm.add.created', ['numbers' => $cases->pluck('case_number')->implode(', ')]);

        return $cases->count() === 1
            ? redirect()->route('backoffice.sales.cases.show', $cases->first())->with('crm_notice', $notice)
            : redirect()->route('backoffice.sales.cases.index')->with('crm_notice', $notice);
    }

    /**
     * Opening the case is what moves a New case to Clarifying and sets its owner (D10, D15).
     */
    public function show(Request $request, CrmCase $crmCase, CaseWorkflow $workflow, CaseTimeline $timeline, CaseProductPanel $panel, CaseNeighbours $neighbours): View
    {
        $workflow->open($crmCase, $request->user('employees'));
        $crmCase->load(['owner:id,name', 'createdBy:id,name', 'linkedCase:id,case_number']);

        return view('admin.pages.crm.show', [
            'case' => $crmCase,
            'task' => $workflow->nextTask($crmCase),
            'timeline' => $timeline->for($crmCase),
            'statuses' => $crmCase->product_type->steps(),
            'employees' => $this->employees(),
            'panel' => $panel->for($crmCase),
            'followUpPicks' => array_keys(SetFollowUpRequest::PICKS),
            'neighbours' => $neighbours->for($crmCase),
        ]);
    }

    private function employees()
    {
        return Employee::query()->orderBy('name')->get(['id', 'name']);
    }
}
