<?php

namespace App\Http\Controllers\Api\Guide;

use App\Http\Controllers\Controller;
use App\Models\FinanceItem;
use App\Presenters\Guide\GuideInvoicePresenter;
use App\Services\Guide\Area\GuideEarningsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/guide/invoices?year (spec 11): the year's earnings and request figures, the monthly
 * series and the commission invoices. Read-only from today's data; PDF and ZIP downloads wait
 * for plan decision D-1 (monthly invoices).
 */
class InvoicesController extends Controller
{
    public function index(Request $request, GuideEarningsService $earnings, GuideInvoicePresenter $presenter): JsonResponse
    {
        $data = $request->validate(['year' => ['nullable', 'integer', 'min:2000', 'max:2100']]);
        $guide = $request->user();
        $years = $earnings->years($guide);
        $year = in_array((int) ($data['year'] ?? 0), $years, true) ? (int) $data['year'] : $years[0];
        $summary = $earnings->year($guide, $year);
        $summary['open_due'] = $summary['open_due']?->toDateString();

        return response()->json([
            'data' => $earnings->invoices($guide, $year)->map(fn (FinanceItem $item) => $presenter->present($item))->values(),
            'meta' => [
                'year' => $year,
                'years' => $years,
                'summary' => $summary,
            ],
        ]);
    }
}
