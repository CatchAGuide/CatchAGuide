<?php

namespace App\Services\Crm;

use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProductType;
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
                ->get(['id', 'number', 'status', 'total_amount', 'valid_until', 'offer_sent_at', 'confirmation_sent_at'])
            : collect();

        return [
            'offers' => $offers,
            'canCreateOffer' => $case->status->isOpen() || $case->status === CaseStatus::Booked,
            'needsListing' => $request === null && ! $case->listing_id,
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
