{{--
    The heart on a listing card's image (top right): saves or un-saves a tour, camp or trip for the
    signed-in user without a reload (favourite-hearts-script). Guests get the login modal.
    Usage: <x-favourite-heart type="camp" :id="$card['id']" />
--}}
@props(['type', 'id'])

@php
    use App\Services\Customer\CustomerFavouriteService;

    $id = (int) $id;
    $user = auth('web')->user();
    $saved = $user !== null && $id > 0 && app(CustomerFavouriteService::class)->isSaved($user, $type, $id);
    $saveLabel = __('guide_area.customer.favourites.save');
    $unsaveLabel = __('guide_area.customer.favourites.unsave');
@endphp

@if ($id > 0 && in_array($type, ['tour', 'camp', 'trip'], true))
    <button
        type="button"
        {{ $attributes->class(['cag-fav-heart', 'is-saved' => $saved]) }}
        data-fav-toggle
        data-fav-key="{{ $type }}:{{ $id }}"
        data-fav-url="{{ route('favourites.toggle', ['type' => $type, 'id' => $id]) }}"
        data-label-save="{{ $saveLabel }}"
        data-label-unsave="{{ $unsaveLabel }}"
        aria-pressed="{{ $saved ? 'true' : 'false' }}"
        aria-label="{{ $saved ? $unsaveLabel : $saveLabel }}"
        title="{{ $saved ? $unsaveLabel : $saveLabel }}"
    >
        <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false">
            <path d="M12 20.5s-7.5-4.6-9.6-9.2C1 8.2 2.8 4.5 6.5 4.5c2.1 0 3.6 1.2 4.5 2.6.9-1.4 2.4-2.6 4.5-2.6 3.7 0 5.5 3.7 4.1 6.8-2.1 4.6-9.6 9.2-9.6 9.2z"/>
        </svg>
    </button>
@endif
