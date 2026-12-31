@extends('admin.layouts.app')

@section('title', __('crm.add.heading'))

@section('content')
<div class="side-app">
    <div class="main-container container-fluid">
        <div class="page-header">
            <div>
                <h1 class="page-title mb-1">{{ __('crm.add.heading') }}</h1>
                <p class="text-muted small mb-0">{{ __('crm.add.subheading') }}</p>
            </div>
        </div>

        @include('admin.pages.crm.partials.notices')

        <form method="POST" action="{{ route('backoffice.sales.cases.store') }}" class="row">
            @csrf
            <div class="col-12 col-xl-8">
                <section class="card" aria-labelledby="crm-add-customer">
                    <div class="card-header"><h2 id="crm-add-customer" class="card-title mb-0">{{ __('crm.add.customer') }}</h2></div>
                    <div class="card-body row g-3">
                        <fieldset class="col-12">
                            <legend class="form-label small mb-1">{{ __('crm.add.channel') }}</legend>
                            @foreach($channels as $channel)
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="channel" id="crm-channel-{{ $channel->value }}" value="{{ $channel->value }}" @checked(old('channel', 'phone') === $channel->value)>
                                    <label class="form-check-label" for="crm-channel-{{ $channel->value }}">{{ $channel->label() }}</label>
                                </div>
                            @endforeach
                        </fieldset>
                        <div class="col-12 col-md-6">
                            <label class="form-label small mb-1" for="crm-name">{{ __('crm.case.name') }}</label>
                            <input id="crm-name" name="customer_name" value="{{ old('customer_name') }}" class="form-control form-control-sm" required maxlength="255" autocomplete="off">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label small mb-1" for="crm-language">{{ __('crm.case.language') }}</label>
                            <select id="crm-language" name="language" class="form-select form-select-sm">
                                <option value="">{{ __('crm.add.language_any') }}</option>
                                @foreach(['de', 'en'] as $language)
                                    <option value="{{ $language }}" @selected(old('language') === $language)>{{ __('crm.add.language.'.$language) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label small mb-1" for="crm-email">{{ __('crm.case.email') }}</label>
                            <input id="crm-email" type="email" name="customer_email" value="{{ old('customer_email') }}" class="form-control form-control-sm" maxlength="255" autocomplete="off">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label small mb-1" for="crm-phone">{{ __('crm.case.phone') }}</label>
                            <input id="crm-phone" type="tel" name="customer_phone" value="{{ old('customer_phone') }}" class="form-control form-control-sm" maxlength="255" autocomplete="off">
                        </div>
                    </div>
                </section>

                <section class="card" aria-labelledby="crm-add-request">
                    <div class="card-header"><h2 id="crm-add-request" class="card-title mb-0">{{ __('crm.add.request') }}</h2></div>
                    <div class="card-body row g-3">
                        <div class="col-6 col-md-3">
                            <label class="form-label small mb-1" for="crm-from">{{ __('crm.add.travel_from') }}</label>
                            <input id="crm-from" type="date" name="travel_from" value="{{ old('travel_from') }}" class="form-control form-control-sm">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small mb-1" for="crm-to">{{ __('crm.add.travel_to') }}</label>
                            <input id="crm-to" type="date" name="travel_to" value="{{ old('travel_to') }}" class="form-control form-control-sm">
                        </div>
                        <div class="col-6 col-md-3 d-flex align-items-end">
                            <div class="form-check">
                                <input type="hidden" name="date_flexible" value="0">
                                <input class="form-check-input" type="checkbox" name="date_flexible" id="crm-flexible" value="1" @checked(old('date_flexible'))>
                                <label class="form-check-label" for="crm-flexible">{{ __('crm.case.details.date_flexible') }}</label>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small mb-1" for="crm-guests">{{ __('crm.case.guests') }}</label>
                            <input id="crm-guests" type="number" min="1" max="500" name="guests" value="{{ old('guests') }}" class="form-control form-control-sm">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label small mb-1" for="crm-country">{{ __('crm.case.details.country') }}</label>
                            <input id="crm-country" name="country" value="{{ old('country') }}" class="form-control form-control-sm" maxlength="100">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label small mb-1" for="crm-region">{{ __('crm.case.details.region') }}</label>
                            <input id="crm-region" name="region" value="{{ old('region') }}" class="form-control form-control-sm" maxlength="100">
                        </div>
                        <div class="col-4">
                            <label class="form-label small mb-1" for="crm-days">{{ __('crm.case.details.days') }}</label>
                            <input id="crm-days" type="number" min="1" max="365" name="days" value="{{ old('days') }}" class="form-control form-control-sm">
                        </div>
                        <div class="col-4">
                            <label class="form-label small mb-1" for="crm-accommodations">{{ __('crm.case.details.accommodations') }}</label>
                            <input id="crm-accommodations" type="number" min="0" max="50" name="accommodations" value="{{ old('accommodations') }}" class="form-control form-control-sm">
                        </div>
                        <div class="col-4">
                            <label class="form-label small mb-1" for="crm-boats">{{ __('crm.case.details.boats') }}</label>
                            <input id="crm-boats" type="number" min="0" max="50" name="boats" value="{{ old('boats') }}" class="form-control form-control-sm">
                        </div>
                        <div class="col-12">
                            <label class="form-label small mb-1" for="crm-request">{{ __('crm.case.details.request') }}</label>
                            <textarea id="crm-request" name="request" rows="3" class="form-control form-control-sm" maxlength="5000">{{ old('request') }}</textarea>
                        </div>
                        <div class="col-12">
                            <label class="form-label small mb-1" for="crm-call-note">{{ __('crm.add.call_note') }}</label>
                            <textarea id="crm-call-note" name="call_note" rows="3" class="form-control form-control-sm" maxlength="5000" placeholder="{{ __('crm.add.call_note_placeholder') }}">{{ old('call_note') }}</textarea>
                        </div>
                    </div>
                </section>
            </div>

            <div class="col-12 col-xl-4">
                <section class="card" aria-labelledby="crm-add-products">
                    <div class="card-header"><h2 id="crm-add-products" class="card-title mb-0">{{ __('crm.add.products') }}</h2></div>
                    <div class="card-body">
                        @foreach($products as $product)
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="products[]" id="crm-product-{{ $product->value }}" value="{{ $product->value }}" @checked(in_array($product->value, old('products', []), true))>
                                <label class="form-check-label" for="crm-product-{{ $product->value }}">{{ $product->label() }}</label>
                            </div>
                        @endforeach
                        <button class="btn btn-primary w-100 mt-3">{{ __('crm.add.submit') }}</button>
                    </div>
                </section>
            </div>
        </form>
    </div>
</div>
@endsection
