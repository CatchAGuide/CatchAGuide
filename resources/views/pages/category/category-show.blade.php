@use('App\Domain\Offers\OfferListingFilter')
@use('App\Support\Maps\MapMarkerCollection')
@use('Illuminate\Contracts\Pagination\Paginator')
@use('Illuminate\Support\Collection')
@extends('layouts.app-v2')

@php
    $useCategoryHeroHeader = request()->routeIs('targets.show', 'guidings.targets', 'guidings.methods.show', 'vacations.targets', 'vacations.camps.targets', 'vacations.trips.targets');
    $heroSearchAction = listing_search_action();
    $guidingsLandingCrumb = ['label' => __('homepage.filter-fishing-near-me'), 'url' => route('guidings.landing')];
    $heroParentCrumbs = match (true) {
        request()->routeIs('guidings.methods.show') => [
            $guidingsLandingCrumb,
            ['label' => __('category.methods.breadcrumb'), 'url' => route('guidings.methods')],
        ],
        request()->routeIs('guidings.targets') => [
            $guidingsLandingCrumb,
            ['label' => __('category.targets.breadcrumb'), 'url' => route('guidings.targets.index')],
        ],
        request()->routeIs('vacations.targets', 'vacations.camps.targets', 'vacations.trips.targets') => [
            ['label' => __('vacations.hub_breadcrumb'), 'url' => route('vacations.index')],
        ],
        default => [
            ['label' => __('category.targets.breadcrumb'), 'url' => route('targets.index')],
        ],
    };
@endphp

@if($noindex ?? false)
    {{-- Below the inventory gate: still reachable, kept out of the index. --}}
    @section('meta_robots')
        <meta name="robots" content="NOINDEX, FOLLOW" />
    @endsection
@endif

@section('title', $pillarTitle ?? $row_data->language->title)
@php
    // CMS copy is often markup with no text ("<p>&nbsp;</p>"): use the first field with visible
    // text, then a generic sentence naming the species.
    $metaDescription = collect([$row_data->language->introduction, $row_data->language->sub_title])
        ->first(fn ($copy) => preg_replace('/[\s\x{A0}]+/u', '', html_entity_decode(strip_tags((string) $copy))) !== '')
        ?? __('category.targets.meta_description', ['fish' => $row_data->source->name ?? $row_data->name]);
@endphp
@section('description', $metaDescription)
@section('header_title', $pillarTitle ?? $row_data->language->title)
@section('header_sub_title', $row_data->language->sub_title)

@section('share_tags')
    <meta property="og:title" content="{{ $row_data->source->name ?? $row_data->name }}" />
    <meta property="og:description" content="{{$row_data->language->introduction ?? ""}}" />
    
    @php
        $ogImage = category_page_tile_thumbnail($row_data);
    @endphp
    @if(! str_contains($ogImage, '300x300.png'))
        <meta property="og:image" content="{{ $ogImage }}"/>
    @endif
@endsection

@section('custom_style')
<style>
    #destination{
        max-width: 1600px;
    }
    .guiding-item-desc a:hover {
        color: #000!important;
    }
    #page-main-intro {
    }
    #carousel-regions,
    #carousel-cities {
        min-height: 301.6px;
    }
    #carousel-regions .dimg-fluid,
    #carousel-cities .dimg-fluid {
        min-height: 301.6px;
    }
    .country-listing-item p {
        font-size: 12px;
    }
    .country-listing-item-rating p {
        line-height: 12px;
    }
    #destination-form input,
    #destination-form select {
        padding-left: 30px;
    }

    @media (max-width: 767px) {
        #carousel-regions .carousel-inner .carousel-item > div {
            display: none;
        }
        #carousel-regions .carousel-inner .carousel-item > div:first-child {
            display: block;
        }
        .dimg-fluid {
            width: 100%!important;
        }
    }

    #carousel-regions .carousel-inner .carousel-item.active,
    #carousel-regions .carousel-inner .carousel-item-next,
    #carousel-regions .carousel-inner .carousel-item-prev,
    #carousel-cities .carousel-inner .carousel-item.active,
    #carousel-cities .carousel-inner .carousel-item-next,
    #carousel-cities .carousel-inner .carousel-item-prev {
        display: flex;
    }

    /* medium and up screens */
    @media (min-width: 768px) {
        #carousel-regions .carousel-inner .carousel-item img,
        #carousel-cities .carousel-inner .carousel-item img {
            margin-right: 2px;
        }
        
        #carousel-regions .carousel-inner .carousel-item-end.active,
        #carousel-regions .carousel-inner .carousel-item-next,
        #carousel-cities .carousel-inner .carousel-item-end.active,
        #carousel-cities .carousel-inner .carousel-item-next {
          transform: translateX(25%);
        }
        
        #carousel-regions .carousel-inner .carousel-item-start.active, 
        #carousel-regions .carousel-inner .carousel-item-prev,
        #carousel-cities .carousel-inner .carousel-item-start.active, 
        #carousel-cities .carousel-inner .carousel-item-prev {
          transform: translateX(-25%);
        }
    }

    #carousel-regions .carousel-inner .carousel-item-end,
    #carousel-regions .carousel-inner .carousel-item-start,
    #carousel-cities .carousel-inner .carousel-item-end,
    #carousel-cities .carousel-inner .carousel-item-start { 
      transform: translateX(0);
    }

    #map-placeholder {
        width: 100%;
        height: 200px;
        background-image: url({{ url('') }}/assets/images/map-bg.png);
        background-size: cover;
        background-position: center;
        position: relative;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    #map-placeholder button {
        position: static;
        margin: 0;
    }

    #offcanvasBottomSearch {
        height: 90%!important;
    }

    .btn-outline-theme {
        color: #E8604C!important;
        border-color: #E8604C!important;
    }
    #num-guests {
        background: url("data:image/svg+xml,<svg height='10px' width='10px' viewBox='0 0 16 16' fill='%23808080' xmlns='http://www.w3.org/2000/svg'><path d='M7.247 11.14 2.451 5.658C1.885 5.013 2.345 4 3.204 4h9.592a1 1 0 0 1 .753 1.659l-4.796 5.48a1 1 0 0 1-1.506 0z'/></svg>") no-repeat;
        background-position: right 0.3rem center !important;
    }

    li.select2-selection__choice{
        background-color: #E8604C !important;
        color: #fff !important;
        border: 0 !important;
        font-size:14px;
        vertical-align: middle !important;
        margin-top:0 !important;
     
    }
    button.select2-selection__choice__remove{
        border: 0 !important;
        color: #fff !important;
    }
    .select2-container--default .select2-selection--multiple .select2-selection__choice__remove:hover, .select2-container--default .select2-selection--multiple .select2-selection__choice__remove:focus{
        background:none;
    }
    span.select2-selection.select2-selection--multiple{
        border: 1px solid #d4d5d6;
        border-radius: 5px;
        padding: 7px 10px;
    }
    .select2-selection--multiple:before {
        content: "";
        position: absolute;
        right: 7px;
        top: 42%;
        border-top: 5px solid #888;
        border-left: 4px solid transparent;
        border-right: 4px solid transparent;
    }
    
    #fish_size_limit_table th:first-child, 
    #fish_size_limit_table td:first-child,
    #fish_time_limit_table th:first-child, 
    #fish_time_limit_table td:first-child
    {
        /*background-color: #fad4b9;*/
    }
    @media (min-width: 400px) {
        #fish_chart_table th:first-child, 
        #fish_chart_table td:first-child
        {
            position:sticky;
            left:0px;
            background-color: #fff;
            min-width: 156px !important;
        }
    }
    .card-img-overlay h5 {
        position: absolute;
        bottom: 20px;
        left: 20px;
        color: #fff;
    }
    .read-more-btn {
        background-color: #E8604C !important;
        color: #fff !important;
        border: 2px solid #E8604C !important;
    }
    .cag-btn {
        background-color: #E8604C !important;
        color: #fff !important;
        border: 2px solid #E8604C !important;
    }
    .cag-btn-inverted {
        background-color: #313041 !important;
        color: #fff !important;
        border: 2px solid #313041 !important;
    }
    .mobile-selection-sfm {
        position: sticky;
        z-index: 10;
        top: 0;
        background-color: #fff;
        padding-top: 15px;
        padding-left: 15px;
        padding-right: 15px;
    }
    .dimg-fluid {
        width: 300px;
        height:300px;
    }
    .filter-select {
        background: url("data:image/svg+xml,<svg height='10px' width='10px' viewBox='0 0 16 16' fill='%23808080' xmlns='http://www.w3.org/2000/svg'><path d='M7.247 11.14 2.451 5.658C1.885 5.013 2.345 4 3.204 4h9.592a1 1 0 0 1 .753 1.659l-4.796 5.48a1 1 0 0 1-1.506 0z'/></svg>") no-repeat;
        background-position: right 0.3rem center !important;
        padding-left: 30px !important;
        border: 0;
        border-bottom: 1px solid #ccc;
    }

    .filter-group {
        position: relative;
        margin-bottom: 1rem;
    }

    .filter-icon {
        position: absolute;
        left: 8px;
        top: 50%;
        transform: translateY(-50%);
        z-index: 1;
        color: #808080;
    }

    /* Override Select2 styles to match */
    .select2-container--default .select2-selection--single,
    .select2-container--default .select2-selection--multiple {
        border: 0 !important;
        border-bottom: 1px solid #ccc !important;
        border-radius: 0 !important;
        padding-left: 30px !important;
    }

    .slider-label {
        position: absolute;
        top: -25px; /* Adjust as needed */
        transform: translateX(-50%);
        background-color: white;
        padding: 2px 5px;
        border-radius: 3px;
        font-size: 12px;
        color: black;
        white-space: nowrap;
    }

    #radius {
        background: url("data:image/svg+xml,<svg height='10px' width='10px' viewBox='0 0 16 16' fill='%23808080' xmlns='http://www.w3.org/2000/svg'><path d='M7.247 11.14 2.451 5.658C1.885 5.013 2.345 4 3.204 4h9.592a1 1 0 0 1 .753 1.659l-4.796 5.48a1 1 0 0 1-1.506 0z'/></svg>") no-repeat;
        background-position: right 0.3rem center !important;
    }

    .custom-select:has(option:disabled:checked[hidden]) {
        color: gray;
    }
    .custom-select option {
        color: black;
    }

    .form-custom-input {
        border: 1px solid #d4d5d6;
        border-radius: 5px;
        padding: 8px 10px;
        width: 100%;
    }
    .form-control:focus {
        box-shadow: none;
    }
    .form-custom-input:focus-visible {
        border: 0;
        outline: solid #e8604c 1px !important;
    }

    #guidings-menu-search {
        position: absolute;
        top: 133px;
        z-index: 3;
    }
    #guidings-result {
        line-height: 14px;
    }
    .pac-container {
        z-index: 2000;
    }

    .guiding-item-price {
        display: flex;
        flex-direction: column;
        align-items: flex-end;
    }

    .guiding-item-price h5 {
        margin: 0;
        white-space: nowrap;
        font-size: clamp(14px, 2vw, 18px);  /* Responsive font size between 14px and 18px */
    }

    .guiding-item-price span {
        display: inline-block;
        padding: 4px 8px;
    }

    .tours-list {
        position: relative;
        padding: 30px 0;  /* Reduced default padding */
    }

    @media only screen and (max-width: 767px) {
        .tours-list {
            padding: 15px 0;  /* Even smaller padding for mobile */
        }
    }

    .inclusions-price {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 10px;
        margin-top: 10px;
    }

    .guidings-inclusions-container {
        flex: 1;
        min-width: 0; /* Prevents flex item from overflowing */
    }

    .guidings-included {
        font-size: 14px;
    }

    .guidings-included strong {
        display: block;
    }

    .inclusions-list {
        display: flex;
        flex-wrap: wrap;
        max-width: 100%;
    }

    .inclusion-item {
        white-space: nowrap;
        padding: 2px 8px;
        border-radius: 4px;
        display: inline-flex;
        align-items: center;
    }

    .inclusion-item i {
        font-size: 10px;
        margin-right: 4px;
        /* color: #E8604C; */
    }

    @media (max-width: 767px) {
        .inclusions-price {
            flex-direction: column;
        }
        
        .guiding-item-price {
            width: 100%;
            text-align: left;
            padding-left: 0;
        }

        .inclusion-item {
            font-size: 13px; /* Larger font size for mobile */
            padding: 3px 10px;
        }
        
        .guidings-included strong {
            font-size: 14px;
        }
    }

    .guidings-item-title {
        margin-bottom: 10px;
    }

    .guidings-item-title h5 {
        font-size: clamp(18px, 2vw, 22px);
        margin-bottom: 5px;
    }

    .guidings-item-title span {
        display: block;
        font-size: 15px;
        color: #444;
        max-width: 100%;
    }

    /* Only apply truncation on desktop */
    @media (min-width: 768px) {
        .guidings-item-title span.truncate {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
    }

    .guidings-item-title i {
        font-size: 13px;
        margin-right: 4px;
        color: #666;
    }

    .guidings-item-icon {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        margin-bottom: 10px;
    }

    .guidings-icon-container {
        display: flex;
        align-items: center;
        gap: 5px;
        font-size: 14px;
    }

    .carousel-image {
        height: 250px;
        object-fit: cover;
        width: 100%;
        background: black;
    }

    #filter-loading-overlay {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(255, 255, 255, 0.7);
        z-index: 9999;
        display: flex;
        justify-content: center;
        align-items: center;
        transition: opacity 0.3s ease;
    }
    
    .listings-container.loading {
        opacity: 0.5;
        pointer-events: none;
    }

    .sort-row .form-select {
        width: auto;
    }

    .active-filters {
        display: flex;
        flex-wrap: wrap;
        gap: 5px;
        margin-top: 10px;
    }

    .filter-sort-container {
        display: flex;
        flex-direction: column;
        margin-bottom: 15px;
    }

    .ave-reviews-row {
        display: flex;
        gap: 8px;
        align-items: center;
        justify-content: flex-end;
        position: absolute;
        right: 0px;
        top: 0;  /* Position at the top, aligned with the title */
        .ratings-score{
            background-color: #313041;
            color: #fff;
            font-weight: bold;
            width: 32px;
            height: 32px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-direction: column;
            border-radius: 8px 8px 0 8px;
            font-size: 12px;
            .rating-value{
                color: #fff;
                min-width: unset;
                font-size: 14px;
            }
            .rating-label{
                color: #fff;
            }
        }
    }

    .ratings-score {
        background-color: #E8604C;
        color: white;
        padding: 2px 5px;
        border-radius: 3px;
        font-weight: bold;
    }

    .no-reviews {
        width: 100%;
        display: flex;
        align-items: center;
        text-align: right;
        span{
            font-size: 14px;
            width: 100%;
        }
    }

    /* Adjust the mobile layout */
    @media (max-width: 767px) {
        .ave-reviews-row {
            position: absolute;
            top: 0;
            right: 0;
            width: auto;
            display: block;
            flex-direction: column;
            align-items: flex-end;
        }
        
        .ratings-score {
            margin-left: auto; /* Push to the right */
        }
        
        .guidings-item-title {
            padding-right: 50px;  /* Make room for the rating */
        }
    }

    /* Make sure the parent container has proper positioning */
    .guidings-item {
        position: relative;
    }
</style>
@endsection

@section('content')
    @if($useCategoryHeroHeader)
        <div class="category-hero-page" data-category-hero-page>
        @include('pages.category.partials.hero-header', [
            'listingTitle' => $pillarTitle ?? $row_data->language->title,
            'listingSubtitle' => $row_data->language->sub_title,
            'searchAction' => $heroSearchAction,
            'breadcrumbItems' => array_merge($heroParentCrumbs, [
                ['label' => $row_data->source->name ?? $row_data->name, 'url' => null],
            ]),
        ])
    @endif
    <div class="container" id="destination">
        @unless($useCategoryHeroHeader)
        <div class="container">
            <section class="page-header">
                <div class="page-header__bottom breadcrumb-container guiding">
                    <div class="page-header__bottom-inner">
                        <ul class="thm-breadcrumb list-unstyled">
                            <li><a href="{{ route('welcome') }}">@lang('message.home')</a></li>
                            @if(request()->routeIs('guidings.methods.show', 'guidings.targets'))
                                <li><span><i class="fas fa-solid fa-chevron-right"></i></span></li>
                                <li><a href="{{ route('guidings.landing') }}">{{ __('homepage.filter-fishing-near-me') }}</a></li>
                            @endif
                            <li><span><i class="fas fa-solid fa-chevron-right"></i></span></li>
                            <li><a href="{{ match (true) {
                                request()->routeIs('guidings.methods.show') => route('guidings.methods'),
                                request()->routeIs('guidings.targets') => route('guidings.targets.index'),
                                strtolower($row_data->type) === 'methods' => route('guidings.methods'),
                                strtolower($row_data->type) === 'targets' => route('targets.index'),
                                default => route('category.types', ['type' => strtolower($row_data->type)]),
                            } }}">{{ ucfirst(strtolower($row_data->type)) }}</a></li>
                            <li><span><i class="fas fa-solid fa-chevron-right"></i></span></li>
                            <li class="active">{{ $row_data->source->name ?? $row_data->name }}</li>
                        </ul>
                    </div>
                </div>
            </section>
        </div>
        @endunless

        <div class="container {{ $useCategoryHeroHeader ? 'category-hero-page__body offers-page-header__anim' : '' }}" @if($useCategoryHeroHeader) style="--offers-anim-i: 4" @endif>
            <div class="col-12">
                <div id="page-main-intro" class="mb-3">
                    <div class="page-main-intro-text mb-1">{!! clean_html($row_data->language->introduction) !!}</div>
                    <p class="see-more text-center"><a href="#" class="btn btn-primary btn-sm read-more-btn">@lang('destination.read_more')</a></p>
                </div>
                {{-- <h5 class="mb-2">{{ $row_data->source->name ?? $row_data->name }}</h5> --}}
                @if(isset($offerModules))
                    <div class="cag-home cag-home--embed cag-dest-offers-wrap mb-5">
                        @include('pages.home.partials.mixed-offers-rail')
                    </div>
                @elseif(isset($vm))
                    <div class="offers-catalog-page mb-5">
                        <x-offers.catalog-listing
                            :vm="$vm"
                            :show-faq="false"
                            analytics-page="target-fish-offers-catalog"
                            :species-redirect-options="$speciesRedirectOptions ?? collect()"
                            :species-redirect-current="$speciesRedirectCurrent ?? null"
                            :species-redirect-all-url="$speciesRedirectAllUrl ?? null"
                            :method-redirect-options="$methodRedirectOptions ?? collect()"
                            :method-redirect-current="$methodRedirectCurrent ?? null"
                            :method-redirect-all-url="$methodRedirectAllUrl ?? null"
                        />
                    </div>
                @else
                <div class="row mb-5">
                    <div id="filterCard" class="col-sm-12 col-lg-3">        
                        <div class="card mb-2 d-none d-sm-block overflow-hidden border-0 shadow-sm">
                            <x-maps.preview-trigger
                                id="openMapModal"
                                target="#mapModal"
                                tag="a"
                                :label="__('destination.show_on_map')"
                                :result-count="isset($allGuidings) ? count($allGuidings) : null"
                            />
                        </div>            
                        @include('pages.guidings.includes.filters', ['formAction' => route('guidings.index')])
                    </div>
                    <div class="col-sm-12 col-lg-9 country-listing-item">
                        <div class="tours-list__right">
                            <div class="tours-list__inner" id="guidings-list">
                                @include('pages.guidings.partials.guiding-card', [
                                    'guidings'         => $guidings,
                                    'targetsMap'       => $targetsMap ?? null,
                                ])
                                {!! $guides->links('vendor.pagination.default') !!}
                            </div>
                        </div>
                    </div>
                </div>
                @endif

                <div class="mb-3">{!! clean_html($row_data->language->content) !!}</div>

                @if($row_data->fish_avail_title != '' && $row_data->fish_avail_intro != '')
                    <h2 class="mb-2 mt-5">{{ translate($row_data->fish_avail_title) }}</h2>
                    <p>{!! translate($row_data->fish_avail_intro) !!}</p>
                    @if($fish_chart->count() > 0)
                    <div class="table-responsive">
                        <table class="table table-bordered " id="fish_chart_table">
                            <thead>
                                <tr>
                                    <th width="28%">@lang('destination.fish')</th>
                                    <th width="6%" class="text-center">{{ __('category.month_jan') }}</th>
                                    <th width="6%" class="text-center">{{ __('category.month_feb') }}</th>
                                    <th width="6%" class="text-center">{{ __('category.month_mar') }}</th>
                                    <th width="6%" class="text-center">{{ __('category.month_apr') }}</th>
                                    <th width="6%" class="text-center">{{ __('category.month_may') }}</th>
                                    <th width="6%" class="text-center">{{ __('category.month_jun') }}</th>
                                    <th width="6%" class="text-center">{{ __('category.month_jul') }}</th>
                                    <th width="6%" class="text-center">{{ __('category.month_aug') }}</th>
                                    <th width="6%" class="text-center">{{ __('category.month_sep') }}</th>
                                    <th width="6%" class="text-center">{{ __('category.month_oct') }}</th>
                                    <th width="6%" class="text-center">{{ __('category.month_nov') }}</th>
                                    <th width="6%" class="text-center">{{ __('category.month_dec') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($fish_chart as $row)
                                <tr>
                                    <td>{{ $row->fish }}</td>
                                    <td class="text-center" style="background-color: {{ $row->bg_color($row->jan) }}"></td>
                                    <td class="text-center" style="background-color: {{ $row->bg_color($row->feb) }}"></td>
                                    <td class="text-center" style="background-color: {{ $row->bg_color($row->mar) }}"></td>
                                    <td class="text-center" style="background-color: {{ $row->bg_color($row->apr) }}"></td>
                                    <td class="text-center" style="background-color: {{ $row->bg_color($row->may) }}"></td>
                                    <td class="text-center" style="background-color: {{ $row->bg_color($row->jun) }}"></td>
                                    <td class="text-center" style="background-color: {{ $row->bg_color($row->jul) }}"></td>
                                    <td class="text-center" style="background-color: {{ $row->bg_color($row->aug) }}"></td>
                                    <td class="text-center" style="background-color: {{ $row->bg_color($row->sep) }}"></td>
                                    <td class="text-center" style="background-color: {{ $row->bg_color($row->oct) }}"></td>
                                    <td class="text-center" style="background-color: {{ $row->bg_color($row->nov) }}"></td>
                                    <td class="text-center" style="background-color: {{ $row->bg_color($row->dec) }}"></td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @endif
                @endif

                <div class="row">
                    @if($row_data->size_limit_title != '' && $row_data->size_limit_intro != '')
                    <div class="col-sm-12 col-md-12 col-lg-12 mt-5">
                        <h2>{{ translate($row_data->size_limit_title) }}</h2>
                        <p>{!! translate($row_data->size_limit_intro) !!}</p>
                        @if(!empty($fish_size_limit))
                        <table class="table table-bordered table-striped" id="fish_size_limit_table">
                            <thead>
                                <tr>
                                    <th width="20%">@lang('destination.fish')</th>
                                    <th width="80%">{{ __('category.size_limit') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                            @if(!empty($fish_size_limit))
                                @foreach($fish_size_limit as $row)
                                <tr>
                                    <td>{{ translate($row->fish) }}</td>
                                    <td>{{ translate($row->data) }}</td>
                                </tr>
                                @endforeach
                            @endif
                            </tbody>
                        </table>
                        @endif
                    </div>
                    @endif
                    @if($row_data->time_limit_title != '' && $row_data->time_limit_intro != '')
                    <div class="col-sm-12 col-md-12 col-lg-12 mt-5">
                        <h2>{{ translate($row_data->time_limit_title) }}</h2>
                        <p>{!! translate($row_data->time_limit_intro) !!}</p>
                        @if(!empty($fish_time_limit))
                        <table class="table table-bordered table-striped" id="fish_time_limit_table">
                            <thead>
                                <tr>
                                    <th width="20%">@lang('destination.fish')</th>
                                    <th width="80%">{{ __('category.time_limit') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                            @if(!empty($fish_time_limit))
                                @foreach($fish_time_limit as $row)
                                <tr>
                                    <td>{{ translate($row->fish) }}</td>
                                    <td>{{ translate($row->data) }}</td>
                                </tr>
                                @endforeach
                            @endif
                            </tbody>
                        </table>
                        @endif
                    </div>
                    @endif
                </div>
                @if($row_data->language->faq_title != '' && $row_data->faq->count() > 0)
                <h2 class="mb-3 mt-5">{{ translate($row_data->language->faq_title) }}</h2>
                    <div class="accordion mb-5" id="faq">
                        @foreach($row_data->faq as $row)
                            <div class="accordion-item">
                                <h2 class="accordion-header">
                                    <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq{{ $row->id }}" aria-expanded="true" aria-controls="faq{{ $row->id }}">{{ translate($row->question) }}</button>
                                </h2>
                                <div class="accordion-collapse collapse" id="faq{{ $row->id }}" data-bs-parent="#faq">
                                    <div class="accordion-body ">{!! clean_html(translate($row->answer)) !!}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
    <!--News One End-->

    @unless(isset($vm) || isset($offerModules))
    @php
        if ($allGuidings->isEmpty()) {
            $mapSource = $otherguidings ?? collect();
            $mapGrayIds = collect($mapSource)->pluck('id')->map(fn ($id) => (int) $id)->all();
        } else {
            $mapSource = $allGuidings instanceof Collection
                ? $allGuidings
                : collect($allGuidings instanceof Paginator ? $allGuidings->items() : $allGuidings);
            if (isset($otherguidings) && count($otherguidings) > 0) {
                $mapSource = $mapSource->concat($otherguidings);
            }
            $mapGrayIds = isset($otherguidings)
                ? collect($otherguidings)->pluck('id')->map(fn ($id) => (int) $id)->all()
                : [];
        }
        $guidingMapMarkers = MapMarkerCollection::fromGuidings(
            $mapSource,
            $mapGrayIds,
            OfferListingFilter::productPageQueryFromInput(request()->query())
        );
        $mapCenterLat = request()->get('placeLat')
            ?: (isset($guides[0]) ? $guides[0]->lat : config('services.maps.default_center.lat'));
        $mapCenterLng = request()->get('placeLng')
            ?: (isset($guides[0]) ? $guides[0]->lng : config('services.maps.default_center.lng'));
    @endphp
    <x-maps.listing-modal
        modal-id="mapModal"
        :title="__('destination.show_on_map')"
        :result-count="count($guidingMapMarkers)"
        map-id="map"
        :markers="$guidingMapMarkers"
        :center="['lat' => (float) $mapCenterLat, 'lng' => (float) $mapCenterLng]"
        instance-key="category"
        :cluster="true"
        :show-gray-nearby="true"
        :single-zoom="12"
        :default-zoom="5"
        :lazy-modal="true"
        :updatable="true"
        :interactive-preview="true"
        :show-rail="true"
        :show-filter-chips="true"
        :price-chips="true"
        :landmarks="false"
        filter-form-id="filterContainer"
    />

    <div class="offcanvas offcanvas-bottom" tabindex="-1" id="offcanvasBottomSearch" aria-labelledby="offcanvasBottomLabel">
        <div class="offcanvas-header">
            <h5 class="offcanvas-title" id="offcanvasBottomLabel">{{ __('message.filter') }}</h5>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
        <div class="offcanvas-body small">
            <form id="filterContainerOffCanvass" action="{{ url()->current() }}" method="get" class="px-4 py-2">
                @if(request()->has('sortby'))
                    <input type="hidden" name="sortby" value="{{ request()->get('sortby') }}">
                @endif
                <div class="row">
                    <div class="col-12">
                        <div class="input-group my-1">
                            <div class="input-group-prepend border-0 border-bottom">
                                <span class="d-flex align-items-center px-2 h-100">
                                    <i class="fas fa-user"></i>
                                </span>
                            </div>
                            <select id="num-guestsOffCanvass" class="form-control form-select border-0 border-bottom rounded-0" name="num_guests">
                                <option value="">@lang('message.choose')...</option>
                                <option value="1">1</option>
                                <option value="2">2</option>
                                <option value="3">3</option>
                                <option value="4">4</option>
                                <option value="5">5</option>
                            </select>
                        </div>
                    </div>
                 
                    <div class="col-12">
                        <div class="form-group my-1 d-flex align-items-center border-bottom">
                            <div class="px-2 select2-icon">
                                <img src="{{asset('assets/images/icons/fish.png')}}" height="20" width="20" alt="" />
                            </div>
                           
                            <select class="form-control form-select border-0 rounded-0" id="target_fishOffCanvass" name="target_fish[]" multiple></select>
                        </div>
                    </div>
                    
                    <div class="col-12">
                        <div class="form-group my-1 d-flex align-items-center border-bottom">
                            <div class="px-2 select2-icon">
                                <img src="{{asset('assets/images/icons/water-waves.png')}}" height="20" width="20" alt="" />
                            </div>
                            <select class="form-control form-select border-0  rounded-0" id="waterOffCanvass" name="water[]" multiple></select>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-group my-1 d-flex align-items-center border-bottom ">
                            <div class="px-2 select2-icon">
                                <img src="{{asset('assets/images/icons/fishing.png')}}" height="20" width="20" alt="" />
                            </div>
                            <select class="form-control form-select border-0 rounded-0" id="methodsOffCanvass" name="methods[]" multiple></select>
                        </div>
                    </div>
                    <div class="col-12 mb-2">
                        <div class="input-group my-1">
                            <div class="input-group-prepend border-0 border-bottom ">
                                <span class="d-flex align-items-center px-2 h-100">
                                    <i class="fa fa-euro-sign"></i>
                                </span>
                            </div>
                            <select id="price_rangeOffCanvass" class="form-control form-select border-0 border-bottom rounded-0 custom-select" name="price_range">
                                <option selected disabled hidden>{{ __('trips.price_per_person_short') }}</option>
                                <option value="" >@lang('message.choose')...</option>
                                <option value="1-50">1 - 50 p.P.</option>
                                <option value="51-100">51 - 100 p.P.</option>
                                <option value="101-150">101 - 150 p.P.</option>
                                <option value="151-200">151 - 200 p.P.</option>
                                <option value="201-250">201 - 250 p.P.</option>
                                <option value="350">350 and more</option>
                            </select>
                          </div>
                    </div>
                    <div class="col-sm-12 col-lg-12 ps-md-0">
                        <button class="btn btn-sm theme-primary btn-theme-new w-100 h-100" >@lang('message.Search')</button>    
                    </div>
                </div>
            </form>
        </div>
    </div>
    @endunless
    @if($useCategoryHeroHeader)
        </div>
    @endif
@endsection

@section('js_after')
@if($useCategoryHeroHeader)
@include('layouts.partials.category-hero-header-script')
@endif
@if(isset($vm) || isset($offerModules))
@if(isset($offerModules))
@include('pages.category.partials.destination-offers-script')
@else
@endif
<script>
    $(function() {
        var word_char_count_allowed = $(window).width() <= 768 ? 300 : 1200;
        var page_main_intro = $('.page-main-intro-text');
        var page_main_intro_text = page_main_intro.html();
        var page_main_intro_count = page_main_intro.text().length;
        var ellipsis = "...";
        var moreText = '<a href="#" class="btn btn-primary btn-sm read-more-btn">@lang('destination.read_more')</a>';
        var lessText = '<a href="#" class="btn btn-primary btn-sm read-more-btn">@lang('destination.read_less')</a>';

        var visible_text = page_main_intro_text.substring(0, word_char_count_allowed);
        var hidden_text = page_main_intro_text.substring(word_char_count_allowed);

        if (page_main_intro_count >= word_char_count_allowed) {
            $('.page-main-intro-text').html(visible_text + '<span class="more-ellipsis">' + ellipsis + '</span><span class="more-text" style="display:none;">' + hidden_text + '</span>');
            $('.see-more').click(function(e) {
                e.preventDefault();
                var textContainer = $(this).prev('.page-main-intro-text');

                if ($(this).hasClass('less')) {
                    $(this).removeClass('less');
                    $(this).html(moreText);
                    textContainer.find('.more-text').hide();
                    textContainer.find('.more-ellipsis').show();
                } else {
                    $(this).addClass('less');
                    $(this).html(lessText);
                    textContainer.find('.more-text').show();
                    textContainer.find('.more-ellipsis').hide();
                }
            });
        } else {
            $('.see-more').hide();
        }
    });
</script>
@endif
@unless(isset($vm) || isset($offerModules))
<script>
    $('#sortby').on('change',function(){
        $('#form-sortby').submit();
    });
    
    $(document).ready(function(){
        $('#carousel-regions').owlCarousel({
            loop: false,
            margin: 10,
            nav: true,
            navText: ['<', '>'],
            autoplay: true,
            responsive: {
                0: {
                    items: 1
                },
                600: {
                    items: 2
                },
                1000: {
                    items: 4
                }
            }
        });

        $('#carousel-cities').owlCarousel({
            loop: false,            // Infinite looping
            margin: 10,            // Space between items
            nav: true,             // Show next/prev buttons
            dots: true,            // Show pagination dots
            autoplay: true,        // Enable auto-play
            navText: ['<', '>'],
            responsive: {
                0: {
                    items: 1   // Show 1 item on small screens
                },
                600: {
                    items: 2   // Show 2 items on medium screens
                },
                1000: {
                    items: 4   // Show 4 items on large screens
                }
            }
        });
        
        // Add this function to handle filter form submissions properly
        window.updateResults = function() {
            // Try different ways to find the form
            let form = document.getElementById('filterContainer');
            
            // If not found, try by name
            if (!form) {
                form = document.querySelector('form[name="filterContainer"]');
            }
            
            // If still not found, try by class
            if (!form) {
                form = document.querySelector('form.filter-form');
            }
            
            // If still not found, try any form that might be related to filtering
            if (!form) {
                form = document.querySelector('form[action*="guidings"]');
            }
            
            // If still not found, try the offcanvas form
            if (!form) {
                form = document.getElementById('filterContainerOffCanvass');
            }
            
            // If we found a form, use it
            if (form && form instanceof HTMLFormElement) {
                const formData = new FormData(form);
                const params = new URLSearchParams();
                
                // Add form parameters to URL
                for (const [key, value] of formData.entries()) {
                    if (value) {
                        params.append(key, value);
                    }
                }
                
                // Redirect to the new URL
                window.location.href = `${window.location.pathname}?${params.toString()}`;
            } else {
                console.error('Filter form not found');
                
                // As a last resort, try to get the form from the input that triggered the change
                const inputs = document.querySelectorAll('input[type="checkbox"], select');
                inputs.forEach(input => {
                    if (input.form) {
                        const formData = new FormData(input.form);
                        const params = new URLSearchParams();
                        
                        for (const [key, value] of formData.entries()) {
                            if (value) {
                                params.append(key, value);
                            }
                        }
                        
                        window.location.href = `${window.location.pathname}?${params.toString()}`;
                        return;
                    }
                });
            }
        };
        
        // Add event listeners to all filter inputs
        document.querySelectorAll('input[type="checkbox"], select').forEach(input => {
            input.addEventListener('change', function() {
                if (this.form) {
                    // If the input has a form, use it directly
                    const formData = new FormData(this.form);
                    const params = new URLSearchParams();
                    
                    for (const [key, value] of formData.entries()) {
                        if (value) {
                            params.append(key, value);
                        }
                    }
                    
                    window.location.href = `${window.location.pathname}?${params.toString()}`;
                } else {
                    // Otherwise use the updateResults function
                    updateResults();
                }
            });
        });
    });

    let itemsCollapseCities = document.querySelectorAll('#carousel-cities .carousel-item');
    itemsCollapseCities.forEach((el) => {
        const minPerSlide = (itemsCollapseCities.length >= 4) ? 4 : itemsCollapseCities.length;
        let next = el.nextElementSibling
        for (var i=1; i<minPerSlide; i++) {
            if (!next) {
                next = itemsCollapseCities[0]
            }
            let cloneChild = next.cloneNode(true)
            el.appendChild(cloneChild.children[0])
            next = next.nextElementSibling
        }
    });
    
    $(function() {
        var word_char_count_allowed = $(window).width() <= 768 ? 300 : 1200;  // Adjust character count based on screen size
        var page_main_intro = $('.page-main-intro-text');
        var page_main_intro_html = page_main_intro.html();
        var page_main_intro_text = page_main_intro.text();
        var page_main_intro_count = page_main_intro_text.length;
        var ellipsis = "..."; 
        var moreText = '<a href="#" class="btn btn-primary btn-sm read-more-btn">@lang('destination.read_more')</a>';
        var lessText = '<a href="#" class="btn btn-primary btn-sm read-more-btn">@lang('destination.read_less')</a>';

        if (page_main_intro_count >= word_char_count_allowed) {
            // Store the full HTML content
            page_main_intro.attr('data-full-content', page_main_intro_html);
            
            // Create a truncated version by counting characters in the text
            var truncatedText = '';
            var currentLength = 0;
            var tempDiv = $('<div>').html(page_main_intro_html);
            
            // Process each child node to create truncated content
            tempDiv.contents().each(function() {
                var node = $(this).clone();
                var nodeText = node.text();
                
                if (currentLength + nodeText.length <= word_char_count_allowed) {
                    // Add the entire node if it fits
                    truncatedText += node[0].outerHTML || node[0].textContent;
                    currentLength += nodeText.length;
                } else {
                    // Add partial content of the node
                    var remainingChars = word_char_count_allowed - currentLength;
                    if (remainingChars > 0) {
                        // For text nodes
                        if (node[0].nodeType === 3) {
                            truncatedText += node[0].textContent.substring(0, remainingChars);
                        } 
                        // For element nodes (like paragraphs)
                        else {
                            var textNode = $(node).text().substring(0, remainingChars);
                            var newNode = $('<' + node[0].tagName + '>').html(textNode);
                            truncatedText += newNode[0].outerHTML;
                        }
                    }
                    return false; // Stop the loop
                }
            });
            
            // Set the truncated content
            page_main_intro.html(truncatedText + '<span class="more-ellipsis">' + ellipsis + '</span>');
            page_main_intro.append('<span class="more-text" style="display:none;">' + page_main_intro.attr('data-full-content') + '</span>');
            
            // Handle click events
            $('.see-more').click(function(e) {
                e.preventDefault();
                var textContainer = $(this).prev('.page-main-intro-text');

                if ($(this).hasClass('less')) {
                    $(this).removeClass('less');
                    $(this).html(moreText);
                    textContainer.find('.more-text').hide();
                    textContainer.find('> :not(.more-text, .more-ellipsis)').show();
                    textContainer.find('.more-ellipsis').show();
                } else {
                    $(this).addClass('less');
                    $(this).html(lessText);
                    textContainer.find('.more-text').show();
                    textContainer.find('> :not(.more-text)').hide();
                    textContainer.find('.more-ellipsis').hide();
                }
            });
        } else {
            $('.see-more').hide();
        }

        // Re-adjust the text length if window is resized
        $(window).resize(function() {
            if (!$('.see-more').hasClass('less')) {
                word_char_count_allowed = $(window).width() <= 768 ? 300 : 1200;
                // Reapply the truncation logic on resize
                if (page_main_intro_count >= word_char_count_allowed) {
                    $('.see-more').show();
                    // Similar truncation logic as above could be applied here if needed
                } else {
                    $('.see-more').hide();
                }
            }
        });
    });

</script>
<script>
// Get the toggle button and filter container elements
var toggleBtn = document.getElementById('toggleFilterBtn');
var filterContainer = document.getElementById('filterContainer');

// Add click event listener to the toggle button
if (toggleBtn) {
    toggleBtn.addEventListener('click', function() {
        filterContainer.classList.toggle('d-block');
    });
}
</script>

<script>
    initializeSelect2();

function initializeSelect2() {
    var selectTarget = $('#target_fish, #target_fishOffCanvass');
    var selectWater = $('#water, #waterOffCanvass');
    var selectMethod = $('#methods, #methodsOffCanvass');
    var selectPrice = $('#price_range, #price_rangeOffCanvass');
    var selectGuests = $('#num_guests, #num-guestsOffCanvass');

    // Clear all select2 instances first
    selectTarget.empty();
    selectWater.empty();
    selectMethod.empty();

    // Initialize select2 instances
    selectWater.select2({
        multiple: true,
        placeholder: '@lang('message.body-type')',
        width: 'resolve'
    });

    selectTarget.select2({
        multiple: true,
        placeholder: '@lang('message.target-fish')',
        width: 'resolve'
    });

    selectMethod.select2({
        multiple: true,
        placeholder: '{{__('category.fishing_type_label')}}',
        width: 'resolve'
    });

    // Get unique selected values from URL parameters
    var selectedFish = @json(array_unique(request()->get('target_fish') ?? []));
    var selectedWater = @json(array_unique(request()->get('water') ?? []));
    var selectedMethods = @json(array_unique(request()->get('methods') ?? []));

    // Add target fish options
    @foreach($alltargets as $fish)
        var fishname = '{{$fish->name}}';
        @if(app()->getLocale() == 'en')
            fishname = '{{$fish->name_en}}';
        @endif
        var fishOption = new Option(fishname, '{{ $fish->id }}', 
            selectedFish.includes('{{ $fish->id }}'),
            selectedFish.includes('{{ $fish->id }}')
        );
        selectTarget.append(fishOption);
    @endforeach

    // Add water options
    @foreach($allwaters as $water)
        var watername = '{{$water->name}}';
        @if(app()->getLocale() == 'en')
            watername = '{{$water->name_en}}';
        @endif
        var waterOption = new Option(watername, '{{ $water->id }}',
            selectedWater.includes('{{ $water->id }}'),
            selectedWater.includes('{{ $water->id }}')
        );
        selectWater.append(waterOption);
    @endforeach

    // Add fishing method options
    @foreach($allfishingfrom as $method)
        var methodname = '{{$method->name}}';
        @if(app()->getLocale() == 'en')
            methodname = '{{$method->name_en}}';
        @endif
        var methodOption = new Option(methodname, '{{ $method->id }}',
            selectedMethods.includes('{{ $method->id }}'),
            selectedMethods.includes('{{ $method->id }}')
        );
        selectMethod.append(methodOption);
    @endforeach

    // Set non-select2 values
    if ('{{ request()->get('num_guests') }}') {
        selectGuests.val('{{ request()->get('num_guests') }}');
    }
    
    if ('{{ request()->get('price_range') }}') {
        selectPrice.val('{{ request()->get('price_range') }}');
    }

    // Trigger final change events
    selectTarget.trigger('change');
    selectWater.trigger('change');
    selectMethod.trigger('change');
}

// Add form submit handler to clean up parameters
$('.filter-form, #filterContainerOffCanvass').on('submit', function(e) {
                e.preventDefault();
    
    var formData = new FormData(this);
    var params = new URLSearchParams();
    var seenValues = new Map();

    // Clean and add parameters without duplicates
    for (var pair of formData.entries()) {
        var key = pair[0];
        var value = pair[1];

        if (key.endsWith('[]')) {
            // Handle array parameters
            if (!seenValues.has(key)) {
                seenValues.set(key, new Set());
            }
            if (!seenValues.get(key).has(value) && value) {
                seenValues.get(key).add(value);
                params.append(key, value);
            }
        } else if (value) {
            params.append(key, value);
        }
    }

    window.location.href = `${window.location.pathname}?${params.toString()}`;
});

$(document).ready(function() {
    initializeSelect2();
});
</script>


<script>
    // Use centralized GoogleMapsManager (Places autocomplete shim)
    const MapsManager = window.GoogleMapsManager;

    // Initialize Places Autocomplete using centralized manager
    function initialize() {
        const input = document.getElementById('searchPlace');
        if (!input || !MapsManager) return;
        const boot = function () {
            MapsManager.waitForGoogleMaps(function() {
                MapsManager.initAutocomplete('searchPlace', function(place) {
                    const locationData = MapsManager.extractLocationData(place);
                    const latInput = document.getElementById('placeLat');
                    const lngInput = document.getElementById('placeLng');
                    if (latInput) latInput.value = locationData.lat;
                    if (lngInput) lngInput.value = locationData.lng;
                });
            });
        };
        input.addEventListener('focus', boot, { once: true });
        input.addEventListener('click', boot, { once: true });
    }

    window.addEventListener('load', initialize);

window.addEventListener('load', function() {
    var placeLatitude = '{{ request()->get('placeLat') }}';
    var placeLongitude = '{{ request()->get('placeLng') }}';

    if (placeLatitude && placeLongitude) {
        document.getElementById('placeLat').value = placeLatitude;
        document.getElementById('placeLng').value = placeLongitude;
    }
});       
</script>

<script src="https://cdn.jsdelivr.net/npm/core-js-bundle@3.30.2/minified.js"></script>



@endunless
@endsection

@stack('guidingListingScripts')