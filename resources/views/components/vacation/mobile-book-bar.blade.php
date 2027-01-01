@props([
    'priceDisplay' => null,
    'pricePrefix' => null,
    'priceSuffix' => null,
    'priceNote' => null,
    'noteNowrap' => false,
    'ctaLabel',
    'variant' => null,
])

<div @class([
    'listing-mobile-book',
    'listing-mobile-book--stacked' => $variant === 'stacked',
    'listing-mobile-book--note-nowrap' => $noteNowrap,
]) role="region" aria-label="{{ $ctaLabel }}">
    <div class="listing-mobile-book__inner">
        <div class="listing-mobile-book__bar">
            <div class="listing-mobile-book__top">
                <div class="listing-mobile-book__price">
                    @if($pricePrefix)
                        <span class="listing-mobile-book__unit" data-camp-booking-price-prefix>{{ $pricePrefix }}</span>
                    @else
                        <span class="listing-mobile-book__unit" data-camp-booking-price-prefix hidden></span>
                    @endif
                    <span class="listing-mobile-book__amount" data-camp-booking-price-amount>{{ $priceDisplay ?: '—' }}</span>
                    <span class="listing-mobile-book__unit" data-camp-booking-price-suffix @if(!$priceSuffix) hidden @endif>{{ $priceSuffix ?? '' }}</span>
                </div>
                @if($priceNote)
                    <span class="listing-mobile-book__note" data-camp-booking-price-note>{{ $priceNote }}</span>
                @else
                    <span class="listing-mobile-book__note" data-camp-booking-price-note hidden></span>
                @endif
            </div>
            <button type="button" {{ $attributes->class(['listing-mobile-book__cta']) }}>
                <span class="listing-mobile-book__cta-text">{{ $ctaLabel }}</span>
                <span class="listing-mobile-book__cta-arrow" aria-hidden="true">→</span>
            </button>
        </div>
    </div>
</div>
