<?php

namespace App\Services\Crm\Offers;

use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProductType;
use App\Models\CampVacationBooking;
use App\Models\Crm\CrmCase;
use App\Models\Employee;
use App\Models\SalesDocument;
use App\Models\TripBooking;
use App\Services\Crm\CaseSources;
use App\Services\Crm\Sources\CampRequestCaseSource;
use App\Services\Crm\Sources\TripRequestCaseSource;
use App\Services\Sales\SalesDocumentFromRequest;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * "Create offer" in a camp or trip case: offers are made only from a case (D31). The first offer
 * of a case entered by hand creates its request row from the case data (camp or trip, travel
 * period, guests, customer), so the case has its legacy record from then on. The draft comes from
 * SalesDocumentFromRequest, which keeps one offer per request; a further version is a duplicate
 * made in the offer itself.
 */
class CaseOfferStarter
{
    public function __construct(
        private CaseSources $sources,
        private SalesDocumentFromRequest $fromRequest,
    ) {
    }

    public function start(CrmCase $case, ?int $listingId, ?Employee $by): SalesDocument
    {
        $request = $this->sources->recordOf($case) ?? $this->createRequest($case, $listingId);

        return match (true) {
            $request instanceof CampVacationBooking => $this->fromRequest->fromCampRequest($request, $by),
            $request instanceof TripBooking => $this->fromRequest->fromTripRequest($request, $by),
            default => throw new InvalidArgumentException('Offers are made in camp and trip cases.'),
        };
    }

    private function createRequest(CrmCase $case, ?int $listingId): CampVacationBooking|TripBooking
    {
        if (! in_array($case->product_type, [ProductType::Camp, ProductType::Trip], true)) {
            throw new InvalidArgumentException('Offers are made in camp and trip cases.');
        }
        $listingId ??= $case->listing_id;
        if (! $listingId) {
            throw new InvalidArgumentException(__('crm.offers.errors.listing_missing'));
        }
        if (blank($case->customer_email) || blank($case->customer_name)) {
            throw new InvalidArgumentException(__('crm.offers.errors.customer_missing'));
        }

        $phone = trim((string) $case->customer_phone);
        $code = preg_match('/^(\+\d{1,4})\s+(.*)$/', $phone, $m) ? $m[1] : null;
        $attributes = [
            'source_id' => $listingId,
            'preferred_date' => $case->travel_from?->toDateString(),
            'number_of_persons' => max(1, (int) $case->guests),
            'name' => $case->customer_name,
            'email' => $case->customer_email,
            'language' => $case->language,
            'phone_country_code' => $code,
            'phone' => $code !== null ? $m[2] : ($phone !== '' ? $phone : null),
            'message' => $case->request_details['request'] ?? null,
            // Hand-made cases are past New once they are opened.
            'status' => $case->status === CaseStatus::New ? CaseStatus::New->value : CaseStatus::Clarifying->value,
        ];

        return DB::transaction(function () use ($case, $attributes, $listingId) {
            if ($case->product_type === ProductType::Camp) {
                $nights = $case->travel_from && $case->travel_to ? max(1, (int) $case->travel_from->diffInDays($case->travel_to)) : null;
                $request = CampVacationBooking::create($attributes + ['source_type' => CampVacationBooking::SOURCE_CAMP, 'nights' => $nights]);
                $sourceType = CampRequestCaseSource::SOURCE_TYPE;
            } else {
                $request = TripBooking::create($attributes + [
                    'source_type' => TripBooking::SOURCE_TRIP,
                    'preferred_date_to' => $case->travel_to?->toDateString(),
                ]);
                $sourceType = TripRequestCaseSource::SOURCE_TYPE;
            }

            // Set before the commit, so the sync that follows the save finds this case.
            $case->forceFill(['source_type' => $sourceType, 'source_id' => $request->id, 'listing_id' => $listingId])->save();

            return $request;
        });
    }
}
