@if(!empty($paymentTerms))
    <section class="tour-payment mb-3" data-reveal aria-labelledby="tour-payment-title">
        <div class="tour-payment__card">
            <h3 id="tour-payment-title" class="tour-payment__title">
                <i class="far fa-credit-card" aria-hidden="true"></i>
                <span>{{ __('booking.payment_card.title') }}</span>
            </h3>

            <div class="tour-payment__columns">
                <div class="tour-payment__column">
                    <h4 class="tour-payment__heading">{{ __('booking.payment_card.when_you_pay') }}</h4>
                    <ol class="tour-payment__steps">
                        @foreach($paymentTerms['steps'] as $step)
                            <li class="tour-payment__step">
                                <span class="tour-payment__step-num" aria-hidden="true">{{ $step['number'] }}</span>
                                <div class="tour-payment__step-body">
                                    <p class="tour-payment__step-title">{{ $step['title'] }}</p>
                                    <p class="tour-payment__step-text">{{ $step['text'] }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </div>

                <div class="tour-payment__column">
                    <h4 class="tour-payment__heading">{{ __('booking.payment_card.if_you_cancel') }}</h4>
                    <ul class="tour-payment__rules">
                        @foreach($paymentTerms['cancellation_rows'] as $row)
                            <li class="tour-payment__rule">
                                <span class="tour-payment__rule-outcome">{{ $row['outcome'] }}</span>
                                <span class="tour-payment__rule-when">{{ $row['when'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <div class="tour-payment__note">
                        <i class="fas fa-cloud" aria-hidden="true"></i>
                        <p>{{ $paymentTerms['guide_cancels_note'] }}</p>
                    </div>
                </div>
            </div>

            @if($paymentTerms['methods'] !== [])
                <div class="tour-payment__pay">
                    <h4 class="tour-payment__heading">{{ __('booking.how_you_can_pay') }}</h4>
                    <div class="tour-payment__pay-row">
                        <ul class="tour-payment__methods">
                            @foreach($paymentTerms['methods'] as $method)
                                <li class="tour-payment__method">
                                    <i class="{{ $method['icon'] }}" aria-hidden="true"></i>
                                    <span>{{ $method['label'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                        <p class="tour-payment__pay-note">{{ __('booking.payment_card.details_after_confirm') }}</p>
                    </div>
                </div>
            @endif
        </div>
    </section>
@endif
