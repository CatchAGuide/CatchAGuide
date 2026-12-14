@php
    // Trello #1024: Booking terms. Day text for a step: "More than X days", last step uses the value above it.
    $lastDays = (int) (end($tiers)['days'] ?? 0);
    $balanceLabel = fn (int $days) => $days === 0
        ? __('guide_area.booking_terms.payment.balance_on_day')
        : __('guide_area.booking_terms.payment.balance_days_before', ['days' => $days]);
    $retainLabel = fn (int $percent) => $percent === 0
        ? __('guide_area.booking_terms.cancellation.keep_nothing')
        : __('guide_area.booking_terms.cancellation.keep_percent', ['percent' => $percent]);
    $standardTiers = $standard['cancellation_tiers'];
    $standardLastDays = (int) ($standardTiers[count($standardTiers) - 2]['more_than_days_before'] ?? 0);
@endphp
<div class="ga-page ga-terms"
     x-data="{ dirty: false }"
     x-init="window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } })"
     @booking-terms-saved.window="dirty = false">
    <form wire:submit="save" novalidate @input="dirty = true" @change="dirty = true">
        <header class="ga-page__header">
            <div>
                <h1 class="ga-page__title">{{ __('guide_area.booking_terms.title') }}</h1>
                <p class="ga-page__subtitle">{{ __('guide_area.booking_terms.subtitle') }}</p>
            </div>
            <button type="submit" class="ga-btn ga-btn--dark" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">{{ __('guide_area.booking_terms.save') }}</span>
                <span wire:loading wire:target="save">{{ __('guide_area.common.saving') }}</span>
            </button>
        </header>

        <div class="ga-note ga-terms__banner">
            <i class="fas fa-info-circle" aria-hidden="true"></i>
            <span>{!! __('guide_area.booking_terms.banner', ['standard' => '<strong>'.e(__('guide_area.booking_terms.standard')).'</strong>']) !!}</span>
        </div>

        {{-- Payment terms --}}
        <section class="ga-card" aria-labelledby="ga-payterms-title">
            <div class="ga-card__head ga-terms__head">
                <div>
                    <h2 id="ga-payterms-title" class="ga-card__title">{{ __('guide_area.booking_terms.payment.title') }}</h2>
                    <p class="ga-card__subtitle">{{ __('guide_area.booking_terms.payment.subtitle') }}</p>
                </div>
                @include('livewire.guide.partials.terms-mode-switch', ['model' => 'paymentMode', 'value' => $paymentMode, 'label' => __('guide_area.booking_terms.payment.title')])
            </div>

            @if ($customPayment)
                <div class="ga-terms__step">
                    <span class="ga-terms__num">1</span>
                    <div class="ga-terms__body">
                        <h3 class="ga-terms__step-title">{{ __('guide_area.booking_terms.payment.deposit') }}</h3>
                        <div class="ga-grid-2">
                            <div class="ga-field">
                                <label class="ga-label" for="ga-deposit">{{ __('guide_area.booking_terms.payment.deposit_amount') }}</label>
                                <div class="ga-terms__inline">
                                    <select id="ga-deposit" class="ga-input ga-terms__select" wire:model="depositPercent">
                                        @foreach ($options['deposit_percent'] as $percent)
                                            <option value="{{ $percent }}">{{ $percent }} %</option>
                                        @endforeach
                                    </select>
                                    <span>{{ __('guide_area.booking_terms.payment.of_total') }}</span>
                                </div>
                                <p class="ga-help">{{ __('guide_area.booking_terms.payment.deposit_help') }}</p>
                                @error('depositPercent') <p class="ga-error">{{ $message }}</p> @enderror
                            </div>
                            <div class="ga-field">
                                <label class="ga-label" for="ga-deposit-due">{{ __('guide_area.booking_terms.payment.due') }}</label>
                                <select id="ga-deposit-due" class="ga-input" wire:model="depositDueDays">
                                    @foreach ($options['deposit_due_days_after_confirmation'] as $days)
                                        <option value="{{ $days }}">{{ __('guide_area.booking_terms.payment.within_days', ['days' => $days]) }}</option>
                                    @endforeach
                                </select>
                                @error('depositDueDays') <p class="ga-error">{{ $message }}</p> @enderror
                            </div>
                        </div>
                    </div>
                </div>
                <div class="ga-terms__step">
                    <span class="ga-terms__num">2</span>
                    <div class="ga-terms__body">
                        <h3 class="ga-terms__step-title">{{ __('guide_area.booking_terms.payment.balance') }}</h3>
                        <div class="ga-grid-2">
                            <div class="ga-field">
                                <label class="ga-label" for="ga-balance-due">{{ __('guide_area.booking_terms.payment.due') }}</label>
                                <select id="ga-balance-due" class="ga-input" wire:model="balanceDueDays">
                                    @foreach ($options['balance_due_days_before_tour'] as $days)
                                        <option value="{{ $days }}">{{ $balanceLabel((int) $days) }}</option>
                                    @endforeach
                                </select>
                                @error('balanceDueDays') <p class="ga-error">{{ $message }}</p> @enderror
                            </div>
                        </div>
                    </div>
                </div>
            @else
                <div class="ga-terms__step">
                    <span class="ga-terms__num">1</span>
                    <div class="ga-terms__body">
                        <h3 class="ga-terms__step-title">{{ __('guide_area.booking_terms.payment.deposit') }}</h3>
                        <p class="ga-terms__text">{{ __('guide_area.booking_terms.payment.standard_deposit', ['percent' => $standard['deposit_percent'], 'days' => $standard['deposit_due_days_after_confirmation']]) }}</p>
                    </div>
                </div>
                <div class="ga-terms__step">
                    <span class="ga-terms__num">2</span>
                    <div class="ga-terms__body">
                        <h3 class="ga-terms__step-title">{{ __('guide_area.booking_terms.payment.balance') }}</h3>
                        <p class="ga-terms__text">{{ $balanceLabel($standard['balance_due_days_before_tour']) }}</p>
                    </div>
                </div>
                <p class="ga-terms__hint">{{ __('guide_area.booking_terms.payment.standard_hint') }}</p>
            @endif

            <div class="ga-note ga-note--warning ga-terms__tip">
                <i class="far fa-clock" aria-hidden="true"></i>
                <span><strong>{{ __('guide_area.booking_terms.payment.tip_title') }}</strong> {{ __('guide_area.booking_terms.payment.tip') }}</span>
            </div>
        </section>

        {{-- Payment methods for guests (moved from the guide profile) --}}
        <section class="ga-card" aria-labelledby="ga-pay-title">
            <h2 id="ga-pay-title" class="ga-card__title">{{ __('guide_area.payments.title') }}</h2>
            <p class="ga-card__subtitle">{{ __('guide_area.payments.subtitle') }}</p>

            <div class="ga-note"><i class="fas fa-info-circle" aria-hidden="true"></i> {{ __('guide_area.payments.note') }}</div>

            <div class="ga-methods" role="group" aria-label="{{ __('guide_area.payments.title') }}">
                <label @class(['ga-method', 'is-checked' => $barAllowed])>
                    <input type="checkbox" wire:model.live="barAllowed"> <span>{{ __('guide_area.payments.cash') }}</span>
                </label>
                <label @class(['ga-method', 'is-checked' => $bankAllowed])>
                    <input type="checkbox" wire:model.live="bankAllowed"> <span>{{ __('guide_area.payments.bank') }}</span>
                </label>
                <label @class(['ga-method', 'is-checked' => $paypalAllowed])>
                    <input type="checkbox" wire:model.live="paypalAllowed"> <span>{{ __('guide_area.payments.paypal') }}</span>
                </label>
            </div>
            @error('paymentMethods') <p class="ga-error">{{ $message }}</p> @enderror

            @if ($bankAllowed)
                <div class="ga-subpanel">
                    @if ($legacyBankDetails !== '')
                        <p class="ga-help ga-help--block">{{ __('guide_area.payments.legacy_hint') }} <strong>{{ $legacyBankDetails }}</strong></p>
                    @endif
                    <div class="ga-grid-3">
                        <div class="ga-field">
                            <label class="ga-label" for="ga-holder">{{ __('guide_area.payments.account_holder') }}</label>
                            <input id="ga-holder" type="text" class="ga-input" wire:model="bankHolder" maxlength="120" autocomplete="name">
                            @error('bankHolder') <p class="ga-error">{{ $message }}</p> @enderror
                        </div>
                        <div class="ga-field">
                            <label class="ga-label" for="ga-iban">{{ __('guide_area.payments.iban') }}</label>
                            <input id="ga-iban" type="text" class="ga-input ga-input--mono" wire:model="bankIban" maxlength="42" placeholder="DE00 0000 0000 0000 0000 00" autocomplete="off" spellcheck="false">
                            @error('bankIban') <p class="ga-error">{{ $message }}</p> @enderror
                        </div>
                        <div class="ga-field">
                            <label class="ga-label" for="ga-bic">{{ __('guide_area.payments.bic') }} <span class="ga-optional">({{ __('guide_area.common.optional') }})</span></label>
                            <input id="ga-bic" type="text" class="ga-input ga-input--mono" wire:model="bankBic" maxlength="11" autocomplete="off" spellcheck="false">
                            @error('bankBic') <p class="ga-error">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </div>
            @endif

            @if ($paypalAllowed)
                <div class="ga-subpanel">
                    <div class="ga-field">
                        <label class="ga-label" for="ga-paypal">{{ __('guide_area.payments.paypal_details') }}</label>
                        <input id="ga-paypal" type="text" class="ga-input" wire:model="paypalDetails" maxlength="255" placeholder="{{ __('guide_area.payments.paypal_placeholder') }}">
                        @error('paypalDetails') <p class="ga-error">{{ $message }}</p> @enderror
                    </div>
                </div>
            @endif
        </section>

        {{-- Cancellation terms --}}
        <section class="ga-card" aria-labelledby="ga-cancel-title">
            <div class="ga-card__head ga-terms__head">
                <div>
                    <h2 id="ga-cancel-title" class="ga-card__title">{{ __('guide_area.booking_terms.cancellation.title') }}</h2>
                    <p class="ga-card__subtitle">{{ __('guide_area.booking_terms.cancellation.subtitle') }}</p>
                </div>
                @include('livewire.guide.partials.terms-mode-switch', ['model' => 'cancellationMode', 'value' => $cancellationMode, 'label' => __('guide_area.booking_terms.cancellation.title')])
            </div>

            @if ($customCancellation)
                <div class="ga-terms__tiers">
                    @foreach ($tiers as $i => $tier)
                        <div class="ga-terms__tier" wire:key="tier-{{ $i }}">
                            <div class="ga-terms__tier-days">
                                <label for="ga-tier-days-{{ $i }}">{{ __('guide_area.booking_terms.cancellation.more_than') }}</label>
                                <input id="ga-tier-days-{{ $i }}" type="number" min="1" max="{{ config('booking_terms.max_days_before', 365) }}" step="1" inputmode="numeric"
                                       class="ga-input ga-terms__days" wire:model.live.debounce.400ms="tiers.{{ $i }}.days">
                                <span>{{ __('guide_area.booking_terms.cancellation.days_before') }}</span>
                            </div>
                            <div class="ga-terms__tier-keep">
                                <label for="ga-tier-retain-{{ $i }}">{{ __('guide_area.booking_terms.cancellation.keep') }}</label>
                                <select id="ga-tier-retain-{{ $i }}" class="ga-input ga-terms__select" wire:model="tiers.{{ $i }}.retain">
                                    @foreach ($options['retain_percent'] as $percent)
                                        <option value="{{ $percent }}">{{ $percent }} %</option>
                                    @endforeach
                                </select>
                                <span>{{ __('guide_area.booking_terms.cancellation.of_paid') }}</span>
                                @if (count($tiers) > 1)
                                    <button type="button" class="ga-terms__remove" wire:click="removeTier({{ $i }})" @click="dirty = true" aria-label="{{ __('guide_area.booking_terms.cancellation.remove_step') }}" title="{{ __('guide_area.booking_terms.cancellation.remove_step') }}">
                                        <i class="fas fa-times" aria-hidden="true"></i>
                                    </button>
                                @else
                                    <span class="ga-terms__remove-spacer" aria-hidden="true"></span>
                                @endif
                            </div>
                            @error("tiers.$i.days") <p class="ga-error ga-terms__tier-error">{{ $message }}</p> @enderror
                            @error("tiers.$i.retain") <p class="ga-error ga-terms__tier-error">{{ $message }}</p> @enderror
                        </div>
                    @endforeach

                    @if (count($tiers) < $maxSteps)
                        <button type="button" class="ga-terms__add" wire:click="addTier" @click="dirty = true">+ {{ __('guide_area.booking_terms.cancellation.add_step') }}</button>
                    @endif

                    <div class="ga-terms__tier">
                        <div class="ga-terms__tier-days">
                            <span>{{ __('guide_area.booking_terms.cancellation.last_step', ['days' => $lastDays]) }}</span>
                        </div>
                        <div class="ga-terms__tier-keep">
                            <label for="ga-tier-retain-last">{{ __('guide_area.booking_terms.cancellation.keep') }}</label>
                            <select id="ga-tier-retain-last" class="ga-input ga-terms__select" wire:model="lastRetain">
                                @foreach ($options['retain_percent'] as $percent)
                                    <option value="{{ $percent }}">{{ $percent }} %</option>
                                @endforeach
                            </select>
                            <span>{{ __('guide_area.booking_terms.cancellation.of_paid') }}</span>
                            <span class="ga-terms__remove-spacer" aria-hidden="true"></span>
                        </div>
                        @error('lastRetain') <p class="ga-error ga-terms__tier-error">{{ $message }}</p> @enderror
                    </div>
                    @error('tiers') <p class="ga-error">{{ $message }}</p> @enderror
                </div>
                <p class="ga-help">{{ __('guide_area.booking_terms.cancellation.steps_help') }}</p>
            @else
                <table class="ga-terms__table">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('guide_area.booking_terms.cancellation.if_guest_cancels') }}</th>
                            <th scope="col">{{ __('guide_area.booking_terms.cancellation.you_keep') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($standardTiers as $tier)
                            <tr>
                                <td>
                                    @if ($tier['more_than_days_before'] !== null)
                                        {{ __('guide_area.booking_terms.cancellation.more_than_row', ['days' => $tier['more_than_days_before']]) }}
                                    @else
                                        {{ __('guide_area.booking_terms.cancellation.last_step', ['days' => $standardLastDays]) }}
                                    @endif
                                </td>
                                <td @class(['is-refund' => $tier['retain_percent'] === 0])>
                                    @if ($tier['retain_percent'] === 0)
                                        {{ __('guide_area.booking_terms.cancellation.full_refund') }}
                                    @elseif ($tier['retain_percent'] === 100 && $tier['more_than_days_before'] === null)
                                        {{ __('guide_area.booking_terms.cancellation.keep_deposit') }}
                                    @else
                                        {{ $retainLabel($tier['retain_percent']) }}
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            <p class="ga-terms__hint">{{ __('guide_area.booking_terms.cancellation.paid_help') }}</p>

            <div class="ga-terms__locked">
                <i class="fas fa-lock" aria-hidden="true"></i>
                <div>
                    <strong>{{ __('guide_area.booking_terms.cancellation.guide_cancels_title') }}</strong>
                    <p>{{ __('guide_area.booking_terms.cancellation.guide_cancels') }}</p>
                </div>
            </div>
        </section>

        <div class="ga-savebar">
            <p>{{ __('guide_area.booking_terms.savebar') }}</p>
            <button type="submit" class="ga-btn ga-btn--dark" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">{{ __('guide_area.booking_terms.save') }}</span>
                <span wire:loading wire:target="save">{{ __('guide_area.common.saving') }}</span>
            </button>
        </div>
    </form>
</div>
