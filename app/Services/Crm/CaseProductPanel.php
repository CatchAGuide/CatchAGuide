<?php

namespace App\Services\Crm;

use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProductType;
use App\Enums\Sales\SalesDocumentStatus;
use App\Enums\VoucherOrderKind;
use App\Models\Booking;
use App\Models\Camp;
use App\Models\CampVacationBooking;
use App\Models\ContactSubmission;
use App\Models\Crm\CrmCase;
use App\Models\Guiding;
use App\Models\SalesDocument;
use App\Models\Trip;
use App\Models\TripBooking;
use App\Models\VoucherOrder;
use App\Services\BookingService;
use App\Services\Crm\Mail\CaseMailer;
use App\Services\Crm\Rules\CaseRulesRegistry;
use App\Services\Crm\Rules\VacationRequestCaseRules;
use App\Services\Legal\TermsConsentRecorder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Lang;

/**
 * Data of the product panel on the case page: the booking of a tour case, the request and offers
 * of a camp or trip case, the voucher of a voucher case, the message of a contact case, plus the
 * terms consent (D41) and the commission (D21). The panel's view is
 * admin.pages.crm.panels.{product}.
 */
class CaseProductPanel
{
    public function __construct(
        private CaseSources $sources,
        private CaseRulesRegistry $rules,
        private TermsConsentRecorder $consents,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function for(CrmCase $case): array
    {
        $record = $this->sources->recordOf($case);

        $panel = match ($case->product_type) {
            ProductType::Tour => $this->tour($case, $record),
            ProductType::Camp, ProductType::Trip => $this->vacation($case, $record),
            ProductType::Voucher => $this->voucher($case, $record),
            ProductType::Contact => $this->contact($case, $record),
        };

        return $panel + [
            'view' => 'admin.pages.crm.panels.'.$case->product_type->value,
            'record' => $record,
            'listing' => $this->listing($case),
            'consent' => $record !== null ? $this->consents->for($record) : null,
            'commission' => $this->rules->for($case->product_type)->commissionLabel($case),
            'detailsEditable' => CaseDetailsEditor::editable($case),
            'takesSuggestions' => CaseMailer::takesSuggestions($case),
            'steps' => $case->product_type->steps(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function tour(CrmCase $case, ?Model $booking): array
    {
        if (! $booking instanceof Booking) {
            return ['booking' => null];
        }
        $booking->loadMissing(['guiding.user']);
        $pending = $booking->status === 'pending';
        $expires = $booking->expires_at ? Carbon::parse($booking->expires_at) : null;

        return [
            'booking' => $booking,
            'guide' => $booking->guiding?->user,
            'pending' => $pending,
            'statusLabel' => $this->bookingStatusLabel((string) $booking->status),
            'expiresAt' => $pending ? $expires : null,
            'runningOut' => $pending && $expires !== null && $expires->lte(Carbon::now()->addHours(6)),
            'declineUrl' => $pending && $booking->token ? route('booking.reject', $booking->token) : null,
            'canAccept' => $pending && $case->status->isOpen(),
            'canEdit' => $case->status->isOpen() || $case->status === CaseStatus::Lost,
            'canReschedule' => in_array($booking->status, BookingService::adminReschedulableStatuses(), true),
            'bookingDate' => $booking->getBookingDate(),
            'breakdown' => $this->tourBreakdown($booking),
        ];
    }

    /**
     * Price breakdown of a tour booking as in the mockup: the tour, each booked extra, the total, the
     * CaG commission and the guide's share. The booking stores one commission amount (cag_percent) for
     * the whole booking, so each line shows its share of it at the booking's effective rate.
     *
     * @return array{lines: list<array{kind: string, label: string, price: float, commission: float}>, total: float, commission: float, guide: float, rate: ?float}
     */
    private function tourBreakdown(Booking $booking): array
    {
        $gross = $booking->getGrossAmount();
        $commission = (float) ($booking->cag_percent ?? 0);
        $rate = $gross > 0 ? $commission / $gross : 0.0;

        $lines = [['kind' => 'tour', 'label' => (string) ($booking->guiding?->title ?? ''), 'price' => $booking->getBaseAmount()]]; // price holds tour + extras
        foreach ($booking->extrasList() as $extra) {
            if (! is_array($extra)) {
                continue;
            }
            $quantity = (int) ($extra['extra_quantity'] ?? 0);
            $lines[] = [
                'kind' => 'extra',
                'label' => trim((string) ($extra['extra_name'] ?? '')).($quantity > 1 ? ' · '.$quantity.' ×' : ''),
                'price' => (float) ($extra['extra_total_price'] ?? $extra['price'] ?? 0),
            ];
        }
        foreach ($lines as $index => $line) {
            $lines[$index]['commission'] = round($line['price'] * $rate, 2);
        }

        return [
            'lines' => $lines,
            'total' => $gross,
            'commission' => $commission,
            'guide' => $booking->getGuideShareAmount(),
            'rate' => $gross > 0 ? round($rate * 100, 1) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function vacation(CrmCase $case, ?Model $request): array
    {
        $offers = $request instanceof CampVacationBooking || $request instanceof TripBooking
            ? SalesDocument::query()
                ->where('source_type', $case->product_type === ProductType::Camp ? SalesDocument::SOURCE_CAMP_REQUEST : SalesDocument::SOURCE_TRIP_REQUEST)
                ->where('source_id', $request->getKey())
                ->latest('id')
                ->get(['id', 'number', 'status', 'language', 'public_token', 'total_amount', 'valid_until', 'travel_from', 'travel_to', 'offer_sent_at', 'confirmation_sent_at', 'viewed_at', 'accepted_at', 'created_at'])
            : collect();

        // Money as in the mockup: the confirmed offer, otherwise the newest one still open; 10 % CaG (D37).
        $priced = $offers->first(fn (SalesDocument $offer) => $offer->status === SalesDocumentStatus::Confirmed)
            ?? $offers->first(fn (SalesDocument $offer) => ! in_array($offer->status, [SalesDocumentStatus::Declined, SalesDocumentStatus::Cancelled, SalesDocumentStatus::Expired], true));
        $total = $priced !== null ? (float) $priced->total_amount : null;
        // Arrival/departure: the priced offer's dates once an offer fixes them, else the guest's wish window.
        $stayFrom = $priced?->travel_from ?? $case->travel_from;
        $stayTo = $priced?->travel_from !== null ? $priced->travel_to : $case->travel_to;
        $commission = $total !== null ? round($total * VacationRequestCaseRules::COMMISSION_RATE, 2) : null;

        return [
            'offers' => $offers,
            'versions' => $offers->values()->mapWithKeys(fn (SalesDocument $offer, int $index) => [$offer->id => $offers->count() - $index])->all(),
            'commissionRate' => VacationRequestCaseRules::COMMISSION_RATE,
            'canCreateOffer' => $case->status->isOpen() || $case->status === CaseStatus::Booked,
            'canDuplicate' => $case->status->isOpen() || $case->status === CaseStatus::Booked,
            'needsListing' => $request === null && ! $case->listing_id,
            'details' => $request instanceof CampVacationBooking || $request instanceof TripBooking ? [
                'listing' => $request->getSourceTitle(),
                'listingUrl' => $request->getSourceFrontUrl(),
                'location' => $request->getSourceLocation(),
                'requestedOn' => $request->created_at,
                'arrival' => $stayFrom,
                'departure' => $stayTo,
                'nights' => $priced?->travel_from !== null || ! $request instanceof CampVacationBooking || $request->nights === null
                    ? ($stayFrom !== null && $stayTo !== null ? (int) $stayFrom->diffInDays($stayTo) : null)
                    : $request->nights,
                'services' => $request instanceof CampVacationBooking
                    ? array_keys(array_filter(['accommodation' => $request->accommodation_id, 'boat' => $request->rental_boat_id, 'guiding' => $request->guiding_id]))
                    : [],
                'estimate' => $request->estimated_total !== null ? (float) $request->estimated_total : null,
                'wish' => $request->message,
            ] : null,
            'money' => $priced === null ? null : [
                'offer' => $priced,
                'total' => $total,
                'commission' => $commission,
                'share' => round($total - $commission, 2),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function voucher(CrmCase $case, ?Model $voucher): array
    {
        $voucher = $voucher instanceof VoucherOrder ? $voucher : null;
        $voucher?->loadMissing('guiding');

        return [
            'voucher' => $voucher,
            'isRequest' => $voucher === null || $voucher->kind === VoucherOrderKind::Request,
            'canConvert' => ($voucher === null || $voucher->kind === VoucherOrderKind::Request) && $case->status->isOpen(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function contact(CrmCase $case, ?Model $message): array
    {
        $message = $message instanceof ContactSubmission ? $message : null;

        return [
            'message' => $message,
            'canHandOver' => $case->status->isOpen(),
            'handOverProducts' => array_values(array_filter(ProductType::cases(), fn (ProductType $p) => $p !== ProductType::Contact)),
            'assignedProduct' => $case->listing_type !== null ? ProductType::tryFrom($case->listing_type) : null,
        ];
    }

    /**
     * @return array{title: string, url: ?string}|null
     */
    private function listing(CrmCase $case): ?array
    {
        if (! $case->listing_id || $case->listing_type === null) {
            return null;
        }

        [$model, $route] = match ($case->listing_type) {
            ProductType::Tour->value => [Guiding::class, 'admin.guidings.edit'],
            ProductType::Camp->value => [Camp::class, 'admin.camps.edit'],
            ProductType::Trip->value => [Trip::class, 'admin.trips.edit'],
            default => [null, null],
        };
        $listing = $model !== null ? $model::query()->find($case->listing_id, ['id', 'title']) : null;

        return [
            'title' => '#'.$case->listing_id.($listing?->title ? ' · '.$listing->title : ''),
            'url' => $listing !== null ? route($route, $listing->id) : null,
        ];
    }

    private function bookingStatusLabel(string $status): string
    {
        $key = 'admin.guiding_booking_status.'.strtolower($status);

        return $status === '' ? '–' : (Lang::has($key) ? __($key) : $status);
    }
}
