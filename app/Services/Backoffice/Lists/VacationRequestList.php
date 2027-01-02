<?php

namespace App\Services\Backoffice\Lists;

use App\Models\Camp;
use App\Models\CampVacationBooking;
use App\Models\SalesDocument;
use App\Models\Trip;
use App\Models\TripBooking;
use App\Models\Vacation;
use App\Services\Booking\BookingStatusHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Backoffice › Bookings › Camps and Trips: the request lists with server-side filters and paging.
 */
class VacationRequestList
{
    public function __construct(private BookingStatusHistory $history)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function camps(Request $request): array
    {
        return $this->build(
            $request,
            CampVacationBooking::query()->whereIn('source_type', [CampVacationBooking::SOURCE_CAMP, CampVacationBooking::SOURCE_VACATION]),
            CampVacationBooking::statusOptions(),
            SalesDocument::SOURCE_CAMP_REQUEST,
            [CampVacationBooking::SOURCE_CAMP => Camp::class, CampVacationBooking::SOURCE_VACATION => Vacation::class],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function trips(Request $request): array
    {
        return $this->build(
            $request,
            TripBooking::query()->where('source_type', TripBooking::SOURCE_TRIP),
            TripBooking::statusOptions(),
            SalesDocument::SOURCE_TRIP_REQUEST,
            [TripBooking::SOURCE_TRIP => Trip::class],
        );
    }

    /**
     * @param  array<string, string>  $statusOptions
     * @param  array<string, class-string<Model>>  $listings  source_type => listing model, for the title search
     * @return array<string, mixed>
     */
    private function build(Request $request, Builder $base, array $statusOptions, string $offerSource, array $listings): array
    {
        $filters = ListRequest::from($request, array_keys($statusOptions));
        $search = fn (): Builder => $this->search(clone $base, $filters, $listings);

        $requests = $search()
            ->when($filters->status, fn (Builder $q, string $status) => $q->where('status', $status))
            ->with(['review', 'latestStatusChange.employee'])
            ->latest()
            ->paginate($filters->perPage)
            ->withQueryString();

        $items = $requests->getCollection();

        return [
            'requests' => $requests,
            'statusSummaries' => $items->mapWithKeys(fn (Model $item) => [$item->getKey() => $this->history->summary($item)]),
            'offers' => SalesDocument::forSources($offerSource, $items->modelKeys()),
            'filters' => $filters,
            'statusOptions' => $statusOptions,
            'statusCounts' => $search()->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status')->all(),
            'totals' => (clone $base)->selectRaw('COUNT(*) as total, SUM(status = "booked" OR status = "completed" OR status = "closed") as won, SUM(status = "lost") as lost')->toBase()->first(),
        ];
    }

    /** @param  array<string, class-string<Model>>  $listings */
    private function search(Builder $query, ListRequest $filters, array $listings): Builder
    {
        if ($filters->q === '') {
            return $query;
        }
        $like = $filters->like();

        return $query->where(function (Builder $w) use ($filters, $like, $listings) {
            if (ctype_digit($filters->q)) {
                $w->where('id', (int) $filters->q);
            }
            $w->orWhere('name', 'like', $like)
                ->orWhere('first_name', 'like', $like)
                ->orWhere('last_name', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('phone', 'like', $like)
                ->orWhereRaw("CONCAT_WS(' ', first_name, last_name) LIKE ?", [$like]);
            // The camp, vacation or trip the request is for, by its title.
            foreach ($listings as $sourceType => $model) {
                $w->orWhere(fn (Builder $source) => $source
                    ->where('source_type', $sourceType)
                    ->whereIn('source_id', $model::query()->select('id')->where('title', 'like', $like)));
            }
        });
    }
}
