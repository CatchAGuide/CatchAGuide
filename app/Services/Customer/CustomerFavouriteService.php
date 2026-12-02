<?php

namespace App\Services\Customer;

use App\Domain\Vacation\BookableListingPolicy;
use App\Models\Camp;
use App\Models\Guiding;
use App\Models\Trip;
use App\Models\User;
use App\Models\WishlistItem;
use App\Presenters\Booking\CustomerBookingPresenter;
use App\Presenters\Offers\TourCardPresenter;
use App\Presenters\Vacation\CampCardPresenter;
use App\Presenters\Vacation\TripCardPresenter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The user's saved listings (wishlist_items: tours, camps, trips) for the heart on listing cards,
 * Customer area › Favourites and the Overview. Only listings that still exist and are live are
 * shown; the rows of deleted or paused listings stay untouched.
 */
class CustomerFavouriteService
{
    public const PER_PAGE = 12;

    /** @var array<int, array<string, true>> Saved keys per user id, for the hearts of one request. */
    private array $keys = [];

    public function __construct(
        private readonly TourCardPresenter $tours,
        private readonly CampCardPresenter $camps,
        private readonly TripCardPresenter $trips,
        private readonly CustomerBookingPresenter $bookings,
    ) {}

    public function paginate(User $user, int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        $page = $this->query($user)->paginate($perPage);
        $page->setCollection($page->getCollection()->map(fn (WishlistItem $item) => $this->present($item)));

        return $page;
    }

    /** @return Collection<int, array<string, mixed>> */
    public function latest(User $user, int $limit): Collection
    {
        return $this->query($user)->limit($limit)->get()->map(fn (WishlistItem $item) => $this->present($item));
    }

    public function count(User $user): int
    {
        return $this->query($user)->count();
    }

    /** Whether the user saved this listing ('tour'|'camp'|'trip', id). One query per request. */
    public function isSaved(User $user, string $type, int $id): bool
    {
        $this->keys[$user->id] ??= WishlistItem::query()
            ->where('user_id', $user->id)
            ->get()
            ->mapWithKeys(fn (WishlistItem $item) => [$item->key() => true])
            ->all();

        return isset($this->keys[$user->id][$type.':'.$id]);
    }

    /**
     * Saves or un-saves a listing. Returns whether it is saved now. Only live listings can be
     * saved; removing always works. 404 for an unknown type or listing.
     */
    public function toggle(User $user, string $type, int $id): bool
    {
        $column = WishlistItem::TYPES[$type] ?? abort(404);

        if ($this->remove($user, $type, $id)) {
            return false;
        }

        abort_unless($this->isLive($type, $id), 404);
        WishlistItem::query()->firstOrCreate(['user_id' => $user->id, $column => $id]);
        $this->keys[$user->id][$type.':'.$id] = true;

        return true;
    }

    /** Removes a saved listing; true when there was one. */
    public function remove(User $user, string $type, int $id): bool
    {
        $column = WishlistItem::TYPES[$type] ?? null;
        if ($column === null) {
            return false;
        }

        $removed = $user->wishlist_items()->where($column, $id)->delete() > 0;
        unset($this->keys[$user->id][$type.':'.$id]);

        return $removed;
    }

    private function isLive(string $type, int $id): bool
    {
        return match ($type) {
            'tour' => Guiding::query()->whereKey($id)->where('status', 1)->exists(),
            'camp' => Camp::query()->whereKey($id)->where('status', BookableListingPolicy::ACTIVE_STATUS)->exists(),
            'trip' => Trip::query()->whereKey($id)->where('status', BookableListingPolicy::ACTIVE_STATUS)->exists(),
            default => false,
        };
    }

    /** @return array<string, mixed> */
    private function present(WishlistItem $item): array
    {
        $type = $item->type();

        if ($type === 'tour') {
            $guiding = $item->guiding;
            $price = (float) $guiding->getLowestPrice();

            return ['id' => (int) $guiding->id, 'type' => 'tour'] + $this->tours->presentCheckoutSummary($guiding) + [
                'price_label' => $price > 0
                    ? __('guide_area.customer.favourites.from', ['price' => $this->bookings->money($price)])
                    : null,
            ];
        }

        $card = $type === 'camp' ? $this->camps->present($item->camp) : $this->trips->present($item->trip);

        return [
            'id' => (int) $card['id'],
            'type' => $type,
            'title' => (string) $card['title'],
            'image' => (string) ($card['image'] ?: asset('images/placeholder_guide.jpg')),
            'location' => (string) ($card['location'] ?? ''),
            'duration' => $card['duration_pill'] ?? null,
            'url' => (string) $card['url'],
            'price_label' => $card['compact_price_label'] ?? null,
        ];
    }

    private function query(User $user): Builder
    {
        $active = BookableListingPolicy::ACTIVE_STATUS;

        return WishlistItem::query()
            ->where('user_id', $user->id)
            ->where(fn (Builder $q) => $q
                ->whereHas('guiding', fn (Builder $g) => $g->where('status', 1))
                ->orWhereHas('camp', fn (Builder $c) => $c->where('status', $active))
                ->orWhereHas('trip', fn (Builder $t) => $t->where('status', $active)))
            ->with(['guiding', 'camp', 'trip'])
            ->orderByDesc('id');
    }
}
