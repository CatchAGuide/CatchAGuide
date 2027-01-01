@use('Illuminate\Support\Collection')
{{--
    "3 booked · 1 lost · 75% booked" next to the finished count of a request list (CRM steps:
    booked / completed / closed count as booked). Styles live in admin.partials.booking-status-history.

    @param Collection $requests
--}}
@php
    $won = $requests->whereIn('status', ['booked', 'completed', 'closed'])->count();
    $lost = $requests->where('status', 'lost')->count();
    $rate = $won + $lost > 0 ? (int) round($won / ($won + $lost) * 100) : null;
@endphp
<span class="done-split">
    <span><i class="fa fa-check-circle" aria-hidden="true"></i> {{ __('crm.legacy.count_won', ['count' => $won]) }}</span>
    <span><i class="fa fa-comment-slash" aria-hidden="true"></i> {{ __('crm.legacy.count_lost', ['count' => $lost]) }}</span>
    @if($rate !== null)
        <span title="{{ __('crm.legacy.rate_hint') }}"><strong>{{ __('crm.legacy.rate', ['rate' => $rate]) }}</strong></span>
    @endif
</span>
