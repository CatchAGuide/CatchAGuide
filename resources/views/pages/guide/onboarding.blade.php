{{-- Become a guide (/guide/onboarding). Signed-in users see it inside the customer area (same
     sidebar and components as /profile); visitors without an account get the same page, without
     the sidebar, with an account step first. Field names, #guide-onboarding-form and the
     .wizard-step / .wizard-next / label.guide-type-card hooks are used by the script below and
     by e2e/guide-company-onboarding.spec.js. --}}
@extends($inProfile ? 'layouts.guide-area' : 'layouts.app-v2-1')

@section('title', __('profile.onboarding_intro_title'))

@unless($inProfile)
@section('css_after')
    <link rel="stylesheet" href="{{ mix('css/guide-area.css') }}" />
@endsection
@endunless

@section($inProfile ? 'area-main' : 'content')
@unless($inProfile)
<div class="ga-body"><div class="ga-shell"><main class="ga-main">
@endunless

<div class="ga-page ga-onb">
    <header class="ga-page__header">
        <div>
            <h1 class="ga-page__title">{{ __('profile.onboarding_intro_title') }}</h1>
            <p class="ga-page__subtitle">{{ __('profile.onboarding_intro_subtitle') }}</p>
        </div>
    </header>

    <p class="ga-note" role="status">
        <i class="fas fa-info-circle" aria-hidden="true"></i>
        <span>
            {{ __('profile.onboarding_after_submit') }}
            <span class="ga-onb__muted">{{ __('profile.onboarding_payment_note') }}</span>
        </span>
    </p>

    @if ($errors->any())
        <div class="ga-note ga-note--danger" role="alert">
            <i class="fas fa-exclamation-triangle" aria-hidden="true"></i>
            <div>
                <strong>{{ __('profile.fix_following_errors') }}</strong>
                <ul class="ga-onb__errors">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    <section class="ga-card ga-onb__why">
        <h2 class="ga-card__title"><i class="fas fa-question-circle" aria-hidden="true"></i> {{ __('profile.onboarding_why_verify') }}</h2>
        <p class="ga-card__subtitle">{{ __('profile.guideVerificationIntro') }}</p>
    </section>

    <nav class="guide-wizard-progress" aria-label="{{ __('profile.onboarding_intro_title') }}">
        <ol class="guide-wizard-progress__list">
            @foreach($wizardSteps as $index => $step)
                <li class="guide-wizard-progress__item" data-progress-step="{{ $index }}">
                    <span class="guide-wizard-progress__badge">{{ $index + 1 }}</span>
                    <span class="guide-wizard-progress__label">{{ $step['label'] }}</span>
                </li>
            @endforeach
        </ol>
    </nav>

    <form method="POST" action="{{ route('guide.onboarding.store') }}" id="guide-onboarding-form" class="guide-application-form">
        @csrf
        <input type="hidden" name="is_fast_lane" value="{{ $isFastLane ? '1' : '0' }}">

        @if($isFastLane)
        <div class="wizard-step" data-step-id="account">
            <section class="ga-card">
                <div class="ga-onb__head">
                    <span class="ga-onb__icon" aria-hidden="true"><i class="fas fa-user-plus"></i></span>
                    <div>
                        <h2 class="ga-card__title">{{ __('profile.onboarding_step_account') }}</h2>
                        <p class="ga-card__subtitle">{{ __('profile.createAccount') }}</p>
                    </div>
                </div>
                <div class="ga-grid-2">
                    <label class="ga-field">
                        <span class="ga-label">{{ __('checkout.forename') }} <span class="ga-required">*</span></span>
                        <input type="text" name="firstname" class="ga-input" value="{{ old('firstname') }}" required autocomplete="given-name">
                    </label>
                    <label class="ga-field">
                        <span class="ga-label">{{ __('checkout.surname') }} <span class="ga-required">*</span></span>
                        <input type="text" name="lastname" class="ga-input" value="{{ old('lastname') }}" required autocomplete="family-name">
                    </label>
                </div>
                <label class="ga-field">
                    <span class="ga-label">{{ __('profile.onboarding_email') }} <span class="ga-required">*</span></span>
                    <input type="email" name="email" class="ga-input" value="{{ old('email') }}" required autocomplete="email">
                </label>
                <div class="ga-grid-2">
                    <label class="ga-field">
                        <span class="ga-label">{{ __('global.Password') }} <span class="ga-required">*</span></span>
                        <input type="password" name="password" class="ga-input" required autocomplete="new-password">
                    </label>
                    <label class="ga-field">
                        <span class="ga-label">{{ __('global.Confirm Password') }} <span class="ga-required">*</span></span>
                        <input type="password" name="password_confirmation" class="ga-input" required autocomplete="new-password">
                    </label>
                </div>
                <label class="ga-checkline" for="terms">
                    <input type="checkbox" name="terms" value="1" id="terms" required @checked(old('terms'))>
                    {{ __('profile.onboarding_terms') }} <span class="ga-required">*</span>
                </label>
                <label class="ga-checkline" for="privacy">
                    <input type="checkbox" name="privacy" value="1" id="privacy" required @checked(old('privacy'))>
                    {{ __('checkout.privacy_policy') }} <span class="ga-required">*</span>
                </label>
            </section>
            @include('pages.guide.partials.wizard-nav', ['showBack' => false])
        </div>
        @endif

        <div class="wizard-step" data-step-id="type" @if($isFastLane) style="display:none" @endif>
            <section class="ga-card">
                <div class="ga-onb__head">
                    <span class="ga-onb__icon" aria-hidden="true"><i class="fas fa-id-card"></i></span>
                    <div>
                        <h2 class="ga-card__title">{{ __('profile.onboarding_step_type') }}</h2>
                        <p class="ga-card__subtitle">{{ __('profile.howDoYouOffer') }}</p>
                    </div>
                </div>
                <div class="ga-options">
                    <label class="ga-option guide-type-card">
                        <input type="radio" name="guide_type" value="private" class="ga-account__radio guide-type-card__input"
                            {{ old('guide_type', 'private') === 'private' ? 'checked' : '' }} required>
                        <span class="ga-onb__option">
                            <i class="fas fa-user" aria-hidden="true"></i>
                            <span class="ga-option__name">{{ __('profile.privatePerson') }}</span>
                            <span class="ga-option__text">{{ __('profile.offerAsIndividual') }}</span>
                        </span>
                    </label>
                    @if($companyEnabled)
                    <label class="ga-option guide-type-card">
                        <input type="radio" name="guide_type" value="company" class="ga-account__radio guide-type-card__input"
                            {{ old('guide_type') === 'company' ? 'checked' : '' }}>
                        <span class="ga-onb__option">
                            <i class="fas fa-building" aria-hidden="true"></i>
                            <span class="ga-option__name">{{ __('profile.company') }}</span>
                            <span class="ga-option__text">{{ __('profile.representCompany') }}</span>
                        </span>
                    </label>
                    @endif
                </div>
            </section>
            @include('pages.guide.partials.wizard-nav', ['showBack' => $isFastLane])
        </div>

        <div class="wizard-step" data-step-id="details" style="display:none">
            @if($user)
            <section class="ga-card">
                <div class="ga-onb__head">
                    <span class="ga-onb__icon" aria-hidden="true"><i class="fas fa-user-check"></i></span>
                    <div>
                        <h2 class="ga-card__title">{{ __('profile.onboarding_account_summary') }}</h2>
                        <p class="ga-card__subtitle">{{ __('profile.onboarding_account_summary_hint') }}</p>
                    </div>
                </div>
                <dl class="ga-onb__summary">
                    <div><dt>{{ __('global.Name') }}</dt><dd>{{ trim($user->firstname . ' ' . $user->lastname) }}</dd></div>
                    <div><dt>{{ __('profile.onboarding_email') }}</dt><dd>{{ $user->email }}</dd></div>
                </dl>
            </section>
            @endif

            <section class="ga-card">
                <div class="ga-onb__head">
                    <span class="ga-onb__icon" aria-hidden="true"><i class="fas fa-map-marker-alt"></i></span>
                    <div>
                        <h2 class="ga-card__title">{{ __('profile.address_information') }}</h2>
                        <p class="ga-card__subtitle">{{ __('profile.currentAddressVerification') }}</p>
                    </div>
                </div>
                @php
                    $selectedGuideType = old('guide_type', 'private');
                    $isCompanySelected = $selectedGuideType === 'company';
                    $countryPrefill = old('information.country', $user?->information?->country ?? 'DE');
                    if (is_string($countryPrefill) && strlen($countryPrefill) > 3) {
                        $countryPrefill = 'DE';
                    }
                @endphp
                <div class="ga-grid-2">
                    <label class="ga-field company-only" @if(!$isCompanySelected) style="display:none" @endif>
                        <span class="ga-label">{{ __('profile.companyName') }} <span class="ga-required">*</span></span>
                        <input type="text" name="information[company_name]" class="ga-input"
                            @if($isCompanySelected) required @endif
                            value="{{ old('information.company_name', $user?->information?->company_name) }}">
                    </label>
                    <label class="ga-field company-only" @if(!$isCompanySelected) style="display:none" @endif>
                        <span class="ga-label">{{ __('profile.legalForm') }} <span class="ga-required">*</span></span>
                        <select name="information[legal_form]" class="ga-input" @if($isCompanySelected) required @endif>
                            <option value="">—</option>
                            @foreach(['GmbH','UG','GbR','Einzelunternehmen','e.K.','AG','sonstige'] as $form)
                                <option value="{{ $form }}" @selected(old('information.legal_form', $user?->information?->legal_form) === $form)>{{ $form }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="ga-field private-only" @if($isCompanySelected) style="display:none" @endif>
                        <span class="ga-label">{{ __('profile.bday') }}</span>
                        <input type="date" max="{{ now()->format('Y-m-d') }}" name="information[birthday]" class="ga-input"
                            value="{{ old('information.birthday', optional($user?->information?->birthday)->format('Y-m-d')) }}">
                    </label>
                </div>
                <div class="ga-onb__row ga-onb__row--wide-narrow">
                    <label class="ga-field">
                        <span class="ga-label">{{ __('forms.street') }} <span class="ga-required">*</span></span>
                        <input type="text" name="information[address]" class="ga-input" required autocomplete="address-line1"
                            value="{{ old('information.address', $user?->information?->address) }}">
                    </label>
                    <label class="ga-field">
                        <span class="ga-label">{{ __('profile.no.') }} <span class="ga-required">*</span></span>
                        <input type="text" name="information[address_number]" class="ga-input" required
                            value="{{ old('information.address_number', $user?->information?->address_number) }}">
                    </label>
                </div>
                <div class="ga-onb__row ga-onb__row--narrow-wide">
                    <label class="ga-field">
                        <span class="ga-label">{{ __('profile.zip') }} <span class="ga-required">*</span></span>
                        <input type="text" name="information[postal]" class="ga-input" required autocomplete="postal-code"
                            value="{{ old('information.postal', $user?->information?->postal) }}">
                    </label>
                    <label class="ga-field">
                        <span class="ga-label">{{ __('checkout.city') }} <span class="ga-required">*</span></span>
                        <input type="text" name="information[city]" class="ga-input" required autocomplete="address-level2"
                            value="{{ old('information.city', $user?->information?->city) }}">
                    </label>
                </div>
                <div class="ga-grid-2">
                    <label class="ga-field">
                        <span class="ga-label">{{ __('global.Country') }}</span>
                        <input type="text" name="information[country]" class="ga-input"
                            maxlength="3" placeholder="DE" autocomplete="country"
                            value="{{ $countryPrefill }}">
                        <span class="ga-help">{{ __('profile.onboarding_country_hint') }}</span>
                    </label>
                    <label class="ga-field">
                        <span class="ga-label">{{ __('search-request.phone') }} <span class="ga-required">*</span></span>
                        <input type="text" name="information[phone]" class="ga-input" required autocomplete="tel"
                            value="{{ old('information.phone', $user?->information?->phone ?? $user?->phone) }}">
                    </label>
                    <label class="ga-field">
                        <span class="ga-label">{{ __('profile.taxIdNum') }} <span class="ga-optional">{{ __('guide_area.common.optional') }}</span></span>
                        <input type="text" name="information[taxId]" class="ga-input"
                            value="{{ old('information.taxId', $user?->tax_id) }}">
                        <span class="ga-help">{{ __('profile.taxIdNumHint') }}</span>
                    </label>
                </div>
            </section>

            @include('pages.guide.partials.wizard-nav', ['showBack' => true])
        </div>

        <div class="wizard-step" data-step-id="legal" style="display:none">
            <section class="ga-card">
                <div class="ga-onb__head">
                    <span class="ga-onb__icon" aria-hidden="true"><i class="fas fa-shield-alt"></i></span>
                    <div>
                        <h2 class="ga-card__title">{{ __('profile.legalConfirmation') }}</h2>
                        <p class="ga-card__subtitle">{{ __('profile.fishingLicenseCompliance') }}</p>
                    </div>
                </div>
                <div class="ga-onb__legal">
                    @foreach ([
                        'lawcard' => [__('profile.fishingLicense'), __('profile.confirmLicense')],
                        'lawcard_nature' => [__('profile.natureProtectionLaws'), __('profile.lawcard_nature_text')],
                        'lawcard_truthful' => [__('profile.truthfulDataConfirmation'), __('profile.lawcard_truthful_text')],
                    ] as $name => [$title, $text])
                        <label class="ga-option ga-onb__check" for="{{ $name }}">
                            <input type="checkbox" name="{{ $name }}" value="1" id="{{ $name }}" required @checked(old($name))>
                            <span>
                                <span class="ga-option__name">{{ $title }}</span>
                                <span class="ga-option__text">{{ $text }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
            </section>
            <div class="ga-onb__nav">
                <button type="button" class="ga-btn ga-btn--outline wizard-prev">
                    <i class="fas fa-arrow-left" aria-hidden="true"></i> {{ __('accommodations.previous') }}
                </button>
                <button type="submit" class="ga-btn ga-btn--coral">
                    <i class="fas fa-paper-plane" aria-hidden="true"></i> {{ __('profile.submitApplication') }}
                </button>
            </div>
        </div>
    </form>
</div>

@unless($inProfile)
</main></div></div>
@endunless
@endsection

@section('js_after')
@parent
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('guide-onboarding-form');
    if (!form) return;

    const steps = Array.from(form.querySelectorAll('.wizard-step'));
    const progressItems = Array.from(document.querySelectorAll('.guide-wizard-progress__item'));
    const hasServerErrors = {{ $errors->any() ? 'true' : 'false' }};
    let current = 0;

    function updateProgress() {
        progressItems.forEach((item, i) => {
            item.classList.toggle('is-active', i === current);
            item.classList.toggle('is-complete', i < current);
        });
    }

    function showStep(index) {
        if (index < 0 || index >= steps.length) return;
        steps.forEach((s, i) => { s.style.display = i === index ? 'block' : 'none'; });
        current = index;
        updateProgress();
        toggleCompanyFields();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function toggleCompanyFields() {
        // Scope to this form — the page also embeds guideApplicationModal with its own guide_type radios.
        const isCompany = form.querySelector('input[name="guide_type"]:checked')?.value === 'company';
        form.querySelectorAll('.company-only').forEach(el => {
            el.style.display = isCompany ? '' : 'none';
            el.querySelectorAll('input,select').forEach(inp => inp.required = !!isCompany);
        });
        form.querySelectorAll('.private-only').forEach(el => {
            el.style.display = isCompany ? 'none' : '';
        });
    }

    function validateStep(step) {
        const fields = step.querySelectorAll('input, select, textarea');
        for (const field of fields) {
            const companyOnly = field.closest('.company-only');
            const privateOnly = field.closest('.private-only');
            if (companyOnly && companyOnly.style.display === 'none') continue;
            if (privateOnly && privateOnly.style.display === 'none') continue;
            if (field.disabled || field.type === 'hidden') continue;
            if (!field.checkValidity()) {
                showStep(steps.indexOf(step));
                field.reportValidity();
                return false;
            }
        }
        return true;
    }

    function validateCurrentStep() {
        return validateStep(steps[current]);
    }

    function validateAllSteps() {
        for (const step of steps) {
            if (!validateStep(step)) return false;
        }
        return true;
    }

    function initialStepIndex() {
        if (!hasServerErrors) return 0;
        const detailsIndex = steps.findIndex(s => s.dataset.stepId === 'details');
        return detailsIndex >= 0 ? detailsIndex : 0;
    }

    form.querySelectorAll('.wizard-next').forEach(btn => {
        btn.addEventListener('click', () => {
            if (!validateCurrentStep()) return;
            if (current < steps.length - 1) showStep(current + 1);
        });
    });
    form.querySelectorAll('.wizard-prev').forEach(btn => {
        btn.addEventListener('click', () => { if (current > 0) showStep(current - 1); });
    });
    form.querySelectorAll('input[name="guide_type"]').forEach(r => {
        r.addEventListener('change', toggleCompanyFields);
    });

    form.addEventListener('submit', function (e) {
        if (!validateAllSteps()) {
            e.preventDefault();
        }
    });

    showStep(initialStepIndex());
});
</script>
@endsection
