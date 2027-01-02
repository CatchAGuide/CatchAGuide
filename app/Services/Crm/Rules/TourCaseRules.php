<?php

namespace App\Services\Crm\Rules;

use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProductType;
use App\Models\Booking;
use App\Models\Crm\CrmCase;
use App\Services\Crm\CaseSources;
use App\Services\Crm\Sources\BookingCaseSource;
use App\Services\Sales\SalesFormat;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;

/**
 * Tour rules (plan v2, Phase 3). Requested and Booked have no follow-up: the system reminds the
 * guide before the deadline and guest and guide before the tour. Requested: "Call the guide" as
 * Immediate 6 h before the deadline. Lost through the booking (declined, expired, cancelled):
 * "Call the guest" as Immediate until done; an alternative is a new case, made by hand (D18).
 * Manual tour cases start at New and use the shared Clarifying task.
 */
class TourCaseRules extends SharedCaseRules
{
    public const TASK_CALL_GUIDE = 'call_guide';

    public const TASK_CALL_GUEST = 'call_guest';

    /** Hours before the guide's deadline when "Call the guide" becomes Immediate. */
    public const CALL_GUIDE_HOURS = 6;

    /** "Call the guest" is offered for a booking that ended within this many days (not for old imports). */
    public const CALL_GUEST_DAYS = 30;

    public function __construct(private CaseSources $sources)
    {
    }

    public function followUpOnEntry(CrmCase $case, CaseStatus $status): ?CarbonInterface
    {
        return match ($status) {
            CaseStatus::OfferSent, CaseStatus::Booked => null,
            default => parent::followUpOnEntry($case, $status),
        };
    }

    /**
     * Requested cases whose guide runs out of time, and Lost cases from a declined, expired or
     * cancelled booking (their "Call the guest" task is Immediate).
     */
    public function immediateCandidates(): ?Builder
    {
        $soon = Booking::query()->select('id')
            ->where('status', 'pending')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', Carbon::now()->addHours(self::CALL_GUIDE_HOURS));
        $ended = Booking::query()->select('id')->whereIn('status', BookingCaseSource::ENDED);

        return CrmCase::query()
            ->where('product_type', ProductType::Tour->value)
            ->where('source_type', BookingCaseSource::SOURCE_TYPE)
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $requested) => $requested->where('status', CaseStatus::OfferSent->value)->whereIn('source_id', $soon))
                ->orWhere(fn (Builder $lost) => $lost->where('status', CaseStatus::Lost->value)
                    ->where('status_changed_at', '>=', Carbon::now()->subDays(self::CALL_GUEST_DAYS))
                    ->whereIn('source_id', $ended)));
    }

    protected function tasksFor(CrmCase $case, array $doneTaskKeys): array
    {
        return match ($case->status) {
            CaseStatus::OfferSent => $this->guideRunningOut($case) ? [$this->task(self::TASK_CALL_GUIDE, immediate: true)] : [],
            CaseStatus::Lost => $this->endedByBooking($case) ? [$this->task(self::TASK_CALL_GUEST, immediate: true)] : [],
            default => parent::tasksFor($case, $doneTaskKeys),
        };
    }

    private function guideRunningOut(CrmCase $case): bool
    {
        $booking = $this->booking($case);
        if ($booking === null || $booking->status !== 'pending' || $booking->expires_at === null) {
            return false;
        }

        return Carbon::parse($booking->expires_at)->lte(Carbon::now()->addHours(self::CALL_GUIDE_HOURS));
    }

    private function endedByBooking(CrmCase $case): bool
    {
        if ($case->status_changed_at === null || $case->status_changed_at->lt(Carbon::now()->subDays(self::CALL_GUEST_DAYS))) {
            return false;
        }
        $booking = $this->booking($case);

        return $booking !== null && in_array(strtolower((string) $booking->status), BookingCaseSource::ENDED, true);
    }

    private function booking(CrmCase $case): ?Booking
    {
        $record = $this->sources->recordOf($case);

        return $record instanceof Booking ? $record : null;
    }

    /**
     * CaG's fee of the booking (bookings.cag_percent holds the amount, not a rate).
     */
    public function commissionLabel(CrmCase $case): ?string
    {
        $booking = $this->sources->recordOf($case);

        return $booking instanceof Booking && $booking->cag_percent !== null
            ? SalesFormat::money((float) $booking->cag_percent, App::getLocale())
            : null;
    }
}
