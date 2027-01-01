<?php

namespace App\Http\Controllers\Admin\Crm;

use App\Enums\Crm\ActivityType;
use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProductType;
use App\Exceptions\Crm\CaseStatusNotWritable;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Crm\ConvertVoucherCaseRequest;
use App\Http\Requests\Admin\Crm\HandOverContactRequest;
use App\Http\Requests\Admin\Crm\SendCaseEmailRequest;
use App\Http\Requests\Admin\Crm\StartCaseOfferRequest;
use App\Http\Requests\Admin\Crm\UpdateCaseDetailsRequest;
use App\Http\Requests\Admin\Crm\UpdateTourCaseRequest;
use App\Models\Crm\CrmCase;
use App\Models\Guiding;
use App\Models\SalesDocument;
use App\Services\Crm\CaseDetailsEditor;
use App\Services\Crm\CaseSources;
use App\Services\Crm\CaseWorkflow;
use App\Services\Crm\Contact\ContactHandover;
use App\Services\Crm\Mail\CaseMailer;
use App\Services\Crm\Offers\CaseOfferStarter;
use App\Services\Crm\Tour\TourCaseEditor;
use App\Services\Crm\Voucher\VoucherRequestConverter;
use App\Services\Sales\SalesCatalog;
use App\Services\Sales\SalesDocumentDuplicator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * The product forms on the case page: tour accept and edit (Phase 3), offers (Phases 4, 5),
 * voucher order (Phase 6), contact hand-over (Phase 7), "Write email" and the details of a case
 * entered by hand. Each delegates to its service; errors come back as a notice on the case.
 */
class CaseProductController extends Controller
{
    public function acceptTour(Request $request, CrmCase $crmCase, CaseWorkflow $workflow, TourCaseEditor $tours): RedirectResponse
    {
        $this->expect($crmCase, ProductType::Tour);
        $by = $request->user('employees');

        try {
            $workflow->changeStatus($crmCase, CaseStatus::Booked, $by);
        } catch (CaseStatusNotWritable $e) {
            return $this->failed($crmCase, $e->getMessage());
        }
        $guide = $tours->booking($crmCase)?->guiding?->user;
        $workflow->log($crmCase, ActivityType::Note, $by, __('crm.tour.accepted_for', ['guide' => trim(($guide?->firstname ?? '').' '.($guide?->lastname ?? '')) ?: '–']));

        return $this->done($crmCase, 'crm.tour.accepted');
    }

    public function updateTour(UpdateTourCaseRequest $request, CrmCase $crmCase, TourCaseEditor $tours): RedirectResponse
    {
        $this->expect($crmCase, ProductType::Tour);

        try {
            $tours->update($crmCase, $request->validated(), $request->user('employees'));
        } catch (InvalidArgumentException $e) {
            return $this->failed($crmCase, $e->getMessage());
        }

        return $this->done($crmCase, 'crm.tour.edit.saved');
    }

    public function startOffer(StartCaseOfferRequest $request, CrmCase $crmCase, CaseOfferStarter $starter): RedirectResponse
    {
        try {
            $document = $starter->start($crmCase, $request->validated('listing_id'), $request->user('employees'));
        } catch (InvalidArgumentException $e) {
            return $this->failed($crmCase, $e->getMessage());
        }

        return redirect()->route('backoffice.sales.cases.offers.edit', [$crmCase, $document]);
    }

    /**
     * The offer builder inside the case: the same builder, with the case above it.
     */
    public function editOffer(CrmCase $crmCase, SalesDocument $document, CaseSources $sources, SalesCatalog $catalog): View
    {
        $request = $sources->recordOf($crmCase);
        abort_unless($request !== null && $document->sourceRequest()?->is($request), 404);

        return view('admin.pages.sales.builder', [
            'document' => $document,
            'case' => $crmCase,
            'options' => [
                SalesCatalog::TOUR => $catalog->options(SalesCatalog::TOUR),
                SalesCatalog::CAMP => $catalog->options(SalesCatalog::CAMP),
                SalesCatalog::TRIP => $catalog->options(SalesCatalog::TRIP),
            ],
        ]);
    }

    /**
     * Duplicate an offer of this case as an alternative; the copy stays in the case (D31).
     */
    public function duplicateOffer(Request $request, CrmCase $crmCase, SalesDocument $document, CaseSources $sources, SalesDocumentDuplicator $duplicator): RedirectResponse
    {
        $record = $sources->recordOf($crmCase);
        abort_unless($record !== null && $document->sourceRequest()?->is($record), 404);

        $copy = $duplicator->duplicate($document, $request->user('employees'));

        return redirect()->route('backoffice.sales.cases.offers.edit', [$crmCase, $copy])
            ->with('sales_notice', __('sales.list.duplicated', ['number' => $document->number]));
    }

    public function convertVoucher(ConvertVoucherCaseRequest $request, CrmCase $crmCase, VoucherRequestConverter $converter): RedirectResponse
    {
        $this->expect($crmCase, ProductType::Voucher);

        try {
            $converter->convertCase(
                $crmCase,
                Guiding::query()->findOrFail($request->validated('guiding_id')),
                (int) $request->validated('guests'),
                (float) $request->validated('price'),
                $request->validated('recipient_names'),
                $request->user('employees'),
            );
        } catch (InvalidArgumentException $e) {
            return $this->failed($crmCase, $e->getMessage());
        }

        return $this->done($crmCase, 'crm.voucher.converted');
    }

    public function handOver(HandOverContactRequest $request, CrmCase $crmCase, ContactHandover $handover): RedirectResponse
    {
        $this->expect($crmCase, ProductType::Contact);

        try {
            $case = $handover->handOver(
                $crmCase,
                ProductType::from($request->validated('product')),
                $request->validated('listing_id'),
                $request->safe()->only(['guests', 'travel_from', 'travel_to']),
                $request->user('employees'),
            );
        } catch (InvalidArgumentException $e) {
            return $this->failed($crmCase, $e->getMessage());
        }

        return redirect()->route('backoffice.sales.cases.show', $case)
            ->with('crm_notice', __('crm.handover.done', ['number' => $crmCase->case_number]));
    }

    public function email(SendCaseEmailRequest $request, CrmCase $crmCase, CaseMailer $mailer): RedirectResponse
    {
        try {
            $mailer->send(
                $crmCase,
                $request->validated('subject'),
                $request->validated('body'),
                $request->user('employees'),
                $request->boolean('suggestions'),
            );
        } catch (InvalidArgumentException $e) {
            return $this->failed($crmCase, $e->getMessage());
        }

        return $this->done($crmCase, 'crm.mail.sent');
    }

    public function details(UpdateCaseDetailsRequest $request, CrmCase $crmCase, CaseDetailsEditor $editor): RedirectResponse
    {
        try {
            $editor->update($crmCase, $request->validated(), $request->user('employees'));
        } catch (InvalidArgumentException $e) {
            return $this->failed($crmCase, $e->getMessage());
        }

        return $this->done($crmCase, 'crm.details.saved');
    }

    private function expect(CrmCase $case, ProductType $product): void
    {
        abort_unless($case->product_type === $product, 404);
    }

    private function done(CrmCase $case, string $message): RedirectResponse
    {
        return redirect()->route('backoffice.sales.cases.show', $case)->with('crm_notice', __($message));
    }

    private function failed(CrmCase $case, string $message): RedirectResponse
    {
        return redirect()->route('backoffice.sales.cases.show', $case)->with('crm_error', $message)->withInput();
    }
}
