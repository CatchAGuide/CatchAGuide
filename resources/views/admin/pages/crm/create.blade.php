@extends('admin.layouts.app')

{{-- Backoffice › Sales › Add case, laid out like the CRM mockup's form (EnAddForm). Same fields as before;
     the mockup's offer mode, duplicate warning and "save & add next" are not part of the plan. --}}

@section('title', __('crm.add.heading'))

@php
    $chosen = old('products', []);
@endphp

@section('content')
<div class="bo-page bo-add">
    <div class="bo-page__head">
        <div>
            <h1 class="bo-page__title">{{ __('crm.add.heading') }}</h1>
            <p class="bo-page__sub">{{ __('crm.add.subheading') }}</p>
        </div>
    </div>

    @include('admin.pages.crm.partials.notices')

    <form method="POST" action="{{ route('backoffice.sales.cases.store') }}" class="bo-stack" id="crm-add-form">
        @csrf

        <fieldset class="bo-card bo-fieldset">
            <legend class="bo-card__title">{{ __('crm.add.channel_question') }}</legend>
            <div class="bo-choice-pills">
                @foreach($channels as $channel)
                    <label class="bo-choice-pill">
                        <input type="radio" name="channel" id="crm-channel-{{ $channel->value }}" value="{{ $channel->value }}" @checked(old('channel', 'phone') === $channel->value)>
                        <span>{{ $channel->label() }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <div class="bo-grid bo-grid--2">
            <section class="bo-card bo-section" aria-labelledby="crm-add-customer">
                <div class="bo-section__head">
                    <h2 id="crm-add-customer" class="bo-section__title">{{ __('crm.add.contact') }}</h2>
                </div>
                <p class="bo-hint">{{ __('crm.add.contact_hint') }}</p>
                <label class="bo-field">
                    <span>{{ __('crm.case.name') }} *</span>
                    <input id="crm-name" name="customer_name" value="{{ old('customer_name') }}" class="form-control" required maxlength="255" autocomplete="off">
                </label>
                <div class="bo-form-pair">
                    <label class="bo-field">
                        <span>{{ __('crm.case.phone') }}</span>
                        <input id="crm-phone" type="tel" name="customer_phone" value="{{ old('customer_phone') }}" class="form-control" maxlength="255" autocomplete="off">
                    </label>
                    <label class="bo-field">
                        <span>{{ __('crm.case.email') }}</span>
                        <input id="crm-email" type="email" name="customer_email" value="{{ old('customer_email') }}" class="form-control" maxlength="255" autocomplete="off">
                    </label>
                </div>
                <label class="bo-field">
                    <span>{{ __('crm.case.language') }}</span>
                    <select id="crm-language" name="language" class="form-select">
                        <option value="">{{ __('crm.add.language_any') }}</option>
                        @foreach(['de', 'en'] as $language)
                            <option value="{{ $language }}" @selected(old('language') === $language)>{{ __('crm.add.language.'.$language) }}</option>
                        @endforeach
                    </select>
                </label>
            </section>

            <section class="bo-card bo-section" aria-labelledby="crm-add-request">
                <div class="bo-section__head">
                    <h2 id="crm-add-request" class="bo-section__title">{{ __('crm.add.request') }}</h2>
                </div>
                <div class="bo-form-pair">
                    <label class="bo-field">
                        <span>{{ __('crm.case.details.country') }}</span>
                        <input id="crm-country" name="country" value="{{ old('country') }}" class="form-control" maxlength="100">
                    </label>
                    <label class="bo-field">
                        <span>{{ __('crm.case.details.region') }}</span>
                        <input id="crm-region" name="region" value="{{ old('region') }}" class="form-control" maxlength="100">
                    </label>
                    <label class="bo-field">
                        <span>{{ __('crm.add.travel_from') }}</span>
                        <input id="crm-from" type="date" name="travel_from" value="{{ old('travel_from') }}" class="form-control">
                    </label>
                    <label class="bo-field">
                        <span>{{ __('crm.add.travel_to') }}</span>
                        <input id="crm-to" type="date" name="travel_to" value="{{ old('travel_to') }}" class="form-control">
                    </label>
                    <label class="bo-field">
                        <span>{{ __('crm.case.guests') }}</span>
                        <input id="crm-guests" type="number" min="1" max="500" name="guests" value="{{ old('guests') }}" class="form-control">
                    </label>
                    <label class="bo-check bo-check--field">
                        <input type="hidden" name="date_flexible" value="0">
                        <input class="form-check-input" type="checkbox" name="date_flexible" id="crm-flexible" value="1" @checked(old('date_flexible'))>
                        <span>{{ __('crm.case.details.date_flexible') }}</span>
                    </label>
                </div>
                <label class="bo-field">
                    <span>{{ __('crm.case.details.request') }}</span>
                    <textarea id="crm-request" name="request" rows="3" class="form-control" maxlength="5000">{{ old('request') }}</textarea>
                </label>
            </section>
        </div>

        <fieldset class="bo-card bo-section bo-fieldset">
            <div class="bo-section__head">
                <legend class="bo-section__title">{{ __('crm.add.what') }}</legend>
                <span class="bo-hint">{{ __('crm.add.multiple') }}</span>
            </div>
            <div class="bo-product-cards">
                @foreach($products as $product)
                    <div class="bo-product-card">
                        <label class="bo-product-card__pick">
                            <input type="checkbox" name="products[]" id="crm-product-{{ $product->value }}" value="{{ $product->value }}" @checked(in_array($product->value, $chosen, true)) data-bo-product="{{ $product->value }}">
                            <span class="bo-product-card__box" aria-hidden="true">✓</span>
                            <span>
                                <span class="bo-product-card__name">{{ $product->label() }}</span>
                                <span class="bo-product-card__hint">{{ __('crm.add.product_hint.'.$product->value) }}</span>
                            </span>
                        </label>
                        @if($product->value === 'tour')
                            <label class="bo-field bo-product-card__extra" data-bo-for="tour">
                                <span>{{ __('crm.case.details.days') }}</span>
                                <input id="crm-days" type="number" min="1" max="365" name="days" value="{{ old('days') }}" class="form-control">
                            </label>
                        @elseif($product->value === 'camp')
                            <div class="bo-product-card__extra bo-form-pair" data-bo-for="camp">
                                <label class="bo-field">
                                    <span>{{ __('crm.case.details.accommodations') }}</span>
                                    <input id="crm-accommodations" type="number" min="0" max="50" name="accommodations" value="{{ old('accommodations') }}" class="form-control">
                                </label>
                                <label class="bo-field">
                                    <span>{{ __('crm.case.details.boats') }}</span>
                                    <input id="crm-boats" type="number" min="0" max="50" name="boats" value="{{ old('boats') }}" class="form-control">
                                </label>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </fieldset>

        <section class="bo-card bo-section">
            <label class="bo-field">
                <span class="bo-section__title">{{ __('crm.add.call_note') }}</span>
                <textarea id="crm-call-note" name="call_note" rows="4" class="form-control" maxlength="5000" placeholder="{{ __('crm.add.call_note_placeholder') }}">{{ old('call_note') }}</textarea>
            </label>
        </section>

        <div class="bo-card bo-card--row bo-submitbar">
            <span class="bo-hint">{{ __('crm.add.footer_hint') }}</span>
            <div class="bo-inline">
                <a href="{{ route('backoffice.sales.cases.index') }}" class="bo-btn bo-btn--ghost">{{ __('crm.add.cancel') }}</a>
                <button class="bo-btn bo-btn--primary bo-btn--lg">{{ __('crm.add.submit') }}</button>
            </div>
        </div>
    </form>
</div>
@endsection

@push('js_after')
<script>
    // The per-product fields (days, accommodations, boats) show when their product is ticked; they are
    // only hidden, so whatever was typed is still sent, as before.
    (function () {
        var sync = function (box) {
            document.querySelectorAll('[data-bo-for="' + box.getAttribute('data-bo-product') + '"]').forEach(function (extra) {
                extra.hidden = !box.checked;
            });
        };
        document.querySelectorAll('[data-bo-product]').forEach(function (box) {
            box.addEventListener('change', function () { sync(box); });
            sync(box);
        });
    })();
</script>
@endpush
