{{-- Admin-managed legal page (privacy policy, imprint): every active section on one page.
     Expects: $sections (array of id/title/content), $pageTitle, $breadcrumb, $subtitle (nullable), $icon --}}
@extends('layouts.app-v2-1')

@section('title', $pageTitle)

@section('meta_robots')
    <meta name="robots" content="noindex, nofollow">
@endsection

@include('pages.law.partials.terms-page-assets')

@php
    $hasToc = count($sections) > 1;
@endphp

@section('content')
<div id="termsProgress" class="terms-progress"></div>

<div class="container">
    <section class="page-header">
        <div class="page-header__bottom breadcrumb-container guiding">
            <div class="page-header__bottom-inner">
                <ul class="thm-breadcrumb list-unstyled">
                    <li><a href="{{ route('welcome') }}">@lang('message.home')</a></li>
                    <li><span><i class="fas fa-solid fa-chevron-right"></i></span></li>
                    <li class="active">{{ $breadcrumb }}</li>
                </ul>
            </div>
        </div>
    </section>
</div>

<section class="terms-page">
    <div class="container">

        <div class="terms-hero">
            <span class="terms-hero__eyebrow"><i class="fas fa-balance-scale"></i> @lang('terms.eyebrow')</span>
            <h1>{{ $pageTitle }}</h1>
            @if($subtitle)
                <p class="terms-hero__subtitle">{{ $subtitle }}</p>
            @endif
            <div class="terms-hero__meta">
                @if($hasToc)
                    <span class="terms-hero__badge"><i class="fas fa-list-ol"></i> {{ count($sections) }} @lang('terms.sections')</span>
                @endif
                <span class="terms-hero__badge"><i class="fas fa-clock"></i> <span id="termsReadTime"></span></span>
            </div>
        </div>

        <div class="row">
            @if($hasToc)
                @include('pages.law.partials.terms-sidebar', ['navItems' => null])
            @endif

            <div class="{{ $hasToc ? 'col-lg-8 col-xl-9' : 'col-12' }}" style="word-wrap: break-word;">
                <div id="termsContent">
                    @foreach($sections as $index => $section)
                        <article class="terms-section" id="section-{{ $section['id'] }}">
                            <div class="terms-section__header">
                                <span class="terms-section__icon"><i class="fas {{ $icon }}"></i></span>
                                <div class="terms-section__heading">
                                    @if($hasToc)
                                        <span class="terms-section__kicker">{{ $index + 1 }}.</span>
                                    @endif
                                    <h2 class="terms-section__title">{{ $section['title'] }}</h2>
                                </div>
                                <button type="button" class="terms-copy-link" aria-label="@lang('terms.copy_link')" title="@lang('terms.copy_link')">
                                    <i class="fas fa-link"></i>
                                </button>
                            </div>
                            <div class="terms-section__body">
                                {!! $section['content'] !!}
                            </div>
                        </article>
                    @endforeach

                    <div class="terms-no-results" id="termsNoResults">
                        <i class="fas fa-search"></i>
                        <h5>@lang('terms.no_results_title')</h5>
                        <p class="mb-0">@lang('terms.no_results_text')</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<button type="button" class="terms-back-top" id="termsBackTop" aria-label="@lang('terms.back_to_top')">
    <i class="fas fa-arrow-up"></i>
</button>
@endsection
