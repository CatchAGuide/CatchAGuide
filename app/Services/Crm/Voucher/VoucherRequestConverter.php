<?php

namespace App\Services\Crm\Voucher;

use App\Enums\Crm\CaseStatus;
use App\Enums\VoucherOrderKind;
use App\Models\Crm\CrmCase;
use App\Models\Employee;
use App\Models\Guiding;
use App\Models\VoucherOrder;
use App\Services\Booking\BookingStatusHistory;
use App\Services\Crm\CaseSources;
use App\Services\Crm\Sources\VoucherCaseSource;
use App\Services\HelperService;
use App\Services\Voucher\VoucherCodeGenerator;
use App\Services\Voucher\VoucherLanguage;
use App\Services\Voucher\VoucherMailer;
use App\Services\Voucher\VoucherOrderService;
use App\Services\Voucher\VoucherValidity;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * "Convert to order" in a voucher request case (plan v2, Phase 6): the request becomes an order
 * of the chosen tour in the same record, so it stays the same case, and moves to Booked. From
 * then on it is an order like one from a tour page: the guide's voucher design, the commission of
 * a booking of that tour, the PDF when the guide uses the CaG design, and the usual emails to the
 * buyer and the guide.
 */
class VoucherRequestConverter
{
    public function __construct(
        private HelperService $helper,
        private BookingStatusHistory $history,
        private VoucherOrderService $orders,
        private VoucherMailer $mailer,
        private VoucherCodeGenerator $codes,
        private CaseSources $sources,
    ) {
    }

    /**
     * From the case: its voucher request, or for a case entered by hand a new voucher row made
     * from the case data first (docs/crm database: a hand-made case gets its record with its order).
     */
    public function convertCase(CrmCase $case, Guiding $tour, int $guests, float $price, ?string $recipientNames, ?Employee $by): VoucherOrder
    {
        $record = $this->sources->recordOf($case);
        if ($record === null) {
            if (blank($case->customer_email) || blank($case->customer_name)) {
                throw new InvalidArgumentException(__('crm.offers.errors.customer_missing'));
            }
            $record = DB::transaction(function () use ($case, $price, $guests) {
                [$first, $last] = array_pad(explode(' ', trim((string) $case->customer_name), 2), 2, '');
                $request = VoucherOrder::create([
                    'voucher_code' => $this->codes->generate(),
                    'kind' => VoucherOrderKind::Request,
                    'status' => $case->status === CaseStatus::OfferSent ? VoucherOrder::STATUS_OFFER_SENT : VoucherOrder::STATUS_CLARIFYING,
                    'number_of_guests' => $guests,
                    'price_total' => $price,
                    'currency' => 'EUR',
                    'buyer_first_name' => $first,
                    'buyer_last_name' => $last !== '' ? $last : null,
                    'buyer_email' => $case->customer_email,
                    'buyer_phone' => (string) ($case->customer_phone ?? ''),
                    'language' => in_array($case->language, ['de', 'en'], true) ? $case->language : 'de',
                ]);
                // Set before the commit, so the sync that follows the save finds this case.
                $case->forceFill(['source_type' => VoucherCaseSource::SOURCE_TYPE, 'source_id' => $request->id])->save();

                return $request;
            });
        }
        if (! $record instanceof VoucherOrder) {
            throw new InvalidArgumentException('Only voucher cases can be converted.');
        }

        return $this->convert($record, $tour, $guests, $price, $recipientNames, $by);
    }

    public function convert(VoucherOrder $request, Guiding $tour, int $guests, float $price, ?string $recipientNames, ?Employee $by): VoucherOrder
    {
        if ($request->kind !== VoucherOrderKind::Request) {
            throw new InvalidArgumentException('Only a voucher request can be converted.');
        }
        if ($price <= 0 || $guests < 1) {
            throw new InvalidArgumentException('A voucher order needs guests and a price.');
        }

        $guide = $tour->user;
        $commission = round((float) $this->helper->calculateRates($price), 2);
        $language = in_array($request->language, ['de', 'en'], true) ? $request->language : 'de';

        $order = DB::transaction(function () use ($request, $tour, $guide, $guests, $price, $recipientNames, $commission, $language, $by) {
            $request->forceFill([
                'kind' => VoucherOrderKind::Order,
                'guiding_id' => $tour->id,
                'guide_id' => $tour->user_id,
                'tour_title_snapshot' => (string) $tour->title,
                'number_of_guests' => $guests,
                'price_total' => $price,
                'recipient_names' => filled($recipientNames) ? $recipientNames : ($request->recipient_names ?: trim($request->buyer_first_name.' '.$request->buyer_last_name)),
                'design_type' => $guide?->voucherDesign(),
                'voucher_language' => VoucherLanguage::forGuide($guide, $language),
                'valid_until' => VoucherValidity::until(now()),
                'commission_rate' => round($commission / $price, 4),
                'commission_amount' => $commission,
            ])->save();

            $this->history->change($request, VoucherOrder::STATUS_BOOKED, $by);

            return $request;
        });

        $order->setRelation('guiding', $tour);
        $order->setRelation('guide', $guide);

        if ($order->design_type?->generatesPdf()) {
            $this->orders->attachPdf($order);
        }
        if (! app()->environment('local')) {
            $this->mailer->orderPlaced($order);
        }

        return $order;
    }
}
