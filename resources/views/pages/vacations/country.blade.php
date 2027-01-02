@use('App\Services\Seo\SeoRobotsPolicy')
@use('Illuminate\Support\Str')
@extends('layouts.app-v2')

@php
    $isAllOffers = $isAllOffers ?? false;
    $destination = $vm->destination;
    $countryName = $vm->countryName;
    $hasMap = count($vm->mapMarkers) > 0;
    $countrySubtitle = strip_tags($destination->scopedCmsValue('sub_title') ?? '');
    $countryIntro = strip_tags($destination->scopedCmsValue('introduction') ?? '');
    $cmsTitle = $destination->scopedCmsValue('title');
    $listingTitle = $isAllOffers
        ? __('vacations.all_offers_listing_title')
        : (filled($cmsTitle) ? $cmsTitle : __('vacations.country_listing_title', ['country' => $countryName]));
    $breadcrumbLabel = $isAllOffers
        ? __('vacations.all_offers_breadcrumb')
        : (filled($cmsTitle) ? $cmsTitle : __('vacations.country_listing_title', ['country' => $countryName]));
    // "Angelurlaub in Schweden" already names the section; appending it again read
    // "Angelurlaub in Schweden — Angelurlaub" in the browser tab and in search results.
    $sectionLabel = __('vacations.hub_breadcrumb');
    $documentTitle = Str::contains($listingTitle, $sectionLabel, ignoreCase: true)
        ? $listingTitle
        : $listingTitle . ' — ' . $sectionLabel;
    $faqHeading = filled($destination->scopedCmsValue('faq_title'))
        ? $destination->scopedCmsValue('faq_title')
        : __('vacations.hub_faq_title');
@endphp

@section('title', $documentTitle)
@section('header_title', $listingTitle)
@section('header_sub_title', $countrySubtitle)
@section('description', Str::limit($countrySubtitle ?: $countryIntro ?: ($isAllOffers ? __('vacations.all_offers_subtitle') : __('vacations.country_meta_description', ['country' => $countryName])), 155))

@php $seoRobots = app(SeoRobotsPolicy::class); @endphp
@if($noindex ?? false)
{{-- Below the inventory gate: still reachable, kept out of the index. --}}
@section('meta_robots')
    <meta name="robots" content="NOINDEX, FOLLOW" />
@endsection
@elseif($seoRobots->shouldNoindexVacations(request()))
@section('meta_robots')
    <meta name="robots" content="{{ $seoRobots->robotsContentForVacations(request()) }}" />
@endsection
@endif

@section('content')
@include('pages.vacations.partials.catalog-header', [
    'listingTitle' => $listingTitle,
    'listingSubtitle' => $countrySubtitle,
    'currentVacationCountry' => $isAllOffers ? 'all-offers' : ($destination->slug ?? null),
    'breadcrumbItems' => [
        ['label' => __('vacations.hub_breadcrumb'), 'url' => route('vacations.index')],
        ['label' => $breadcrumbLabel, 'url' => null],
    ],
])

<div
    class="container vacation-country"
    id="vacations-category"
    data-analytics-page="vacation-country"
    data-country="{{ $destination->slug }}"
>
    @if(filled($destination->scopedCmsValue('introduction')))
        <div id="page-main-intro" class="mb-3">
            <div class="page-main-intro-text mb-1">{!! translate(nl2br($destination->scopedCmsValue('introduction'))) !!}</div>
            <p class="see-more text-center">
                <a href="#" class="btn btn-primary btn-sm read-more-btn">@lang('vacations.read_more')</a>
            </p>
        </div>
    @endif

    @if($hasMap)
        @include('pages.vacations.partials.country-map-modal', ['markers' => $vm->mapMarkers])
    @endif

    <x-vacation.catalog-layout
        :has-map="$hasMap"
        :filter="$vm->filter"
        :trips-total="$vm->tripsTotal"
        :camps-total="$vm->campsTotal"
        :species-options="$vm->speciesOptions"
        :accommodation-type-options="$vm->accommodationTypeOptions"
        :pillar-links="$vm->pillarToggleUrls()"
        :title="$listingTitle"
    >
        @if($vm->listingsTotal > 0)
            @foreach($listingRows as $card)
                @if(($card['type'] ?? '') === 'camp')
                    <x-vacation.camp-list-row :card="$card" />
                @else
                    <x-vacation.trip-list-row :card="$card" />
                @endif
            @endforeach

            <div class="mt-3">{{ $vm->listings->links('vendor.pagination.default') }}</div>
        @else
            <p class="vacation-country__section-empty">
                @if($vm->filter->pillar === 'trips')
                    {{ __('vacations.empty_state_body_trip', ['country' => $countryName]) }}
                @else
                    {{ __('vacations.empty_state_body_camp', ['country' => $countryName]) }}
                @endif
            </p>
        @endif
    </x-vacation.catalog-layout>

    @if($destination->fish_avail_title && $destination->fish_avail_intro && $vm->fishChart->count() > 0)
        <section class="vacation-country__seasonality mb-4">
            <x-vacation.section-heading :title="translate($destination->fish_avail_title)" />
            <p class="vacation-country__seasonality-intro">{!! translate($destination->fish_avail_intro) !!}</p>
            @include('pages.vacations.partials.fish-chart', ['fish_chart' => $vm->fishChart])
        </section>
    @endif

    @if(filled($destination->scopedCmsValue('content')))
        <section class="vacation-country__seo mb-4 vacation-country__intro">
            {!! clean_html(translate($destination->scopedCmsValue('content'))) !!}
        </section>
    @endif
</div>

@if($vm->faq->isNotEmpty())
    <x-vacation.faq
        class="vacation-country__faq"
        :title="$faqHeading"
        :items="$vm->faq->map(fn ($item) => [
            'question' => translate($item->question ?? $item['question'] ?? ''),
            'answer' => translate($item->answer ?? $item['answer'] ?? ''),
        ])"
    />
@endif

@endsection

@section('js_after')
<script>
$(function () {
    var wordCharCountAllowed = $(window).width() <= 768 ? 300 : 1200;
    var content = $('#page-main-intro .page-main-intro-text');
    var seeMoreBtn = $('.see-more');
    var fullText = content.html();
    var textLength = content.text().length;
    var ellipsis = '...';
    var moreText = '<a href="#" class="btn btn-primary btn-sm read-more-btn">@lang('vacations.read_more')</a>';
    var lessText = '<a href="#" class="btn btn-primary btn-sm read-more-btn">@lang('vacations.read_less')</a>';

    if (textLength > wordCharCountAllowed) {
        content.html('<div class="content-wrapper">' + fullText + '</div>');
        var wrapper = content.find('.content-wrapper');

        wrapper.hide();
        content.append(
            '<div class="truncated-content">' +
                fullText.substring(0, wordCharCountAllowed) +
                '<span class="more-ellipsis">' + ellipsis + '</span>' +
            '</div>'
        );

        seeMoreBtn.show();

        seeMoreBtn.find('a').on('click', function (event) {
            event.preventDefault();

            if ($(this).hasClass('less')) {
                $(this).removeClass('less').html(moreText);
                content.find('.truncated-content').show();
                wrapper.hide();
            } else {
                $(this).addClass('less').html(lessText);
                content.find('.truncated-content').hide();
                wrapper.show();
            }
        });
    } else {
        seeMoreBtn.hide();
    }
});
</script>
@endsection
