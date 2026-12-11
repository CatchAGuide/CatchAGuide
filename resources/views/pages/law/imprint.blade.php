@extends('layouts.app-v2-1')

@section('title',  ucwords(__('message.imprint')))

@section('meta_robots')
    <meta name="robots" content="noindex, nofollow">
@endsection

@section('content')
    <!--Page Header Start-->
    <div class="container">
        <section class="page-header">
            <div class="page-header__bottom breadcrumb-container guiding">
                <div class="page-header__bottom-inner">
                    <ul class="thm-breadcrumb list-unstyled">
                        <li><a href="{{ route('welcome') }}">@lang('message.home')</a></li>
                        <li><span><i class="fas fa-solid fa-chevron-right"></i></span></li>
                        <li class="active">@lang('message.imprint')</li>
                    </ul>
                </div>
            </div>
        </section>
    </div>
    <!--Page Header End-->

    <!--About Page Start-->
    <section class="about-pages">
        <div class="container">
            <div class="row">
                <h1 class="h2">@lang('message.imprint')</h1>
                @include('pages.law.partials.imprint-static-body')


            </div>
        </div>
    </section>
    <!--About Page End-->
@endsection
