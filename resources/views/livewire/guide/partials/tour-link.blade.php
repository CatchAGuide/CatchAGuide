{{-- A tour name that opens the public product page in a new tab when the tour is live. $tour: ['title', 'url'] from GuideBookingPresenter. --}}
@if (! empty($tour['url']))<a href="{{ $tour['url'] }}" class="ga-tour-link" target="_blank" rel="noopener">{{ $tour['title'] }}</a>@else{{ $tour['title'] }}@endif
