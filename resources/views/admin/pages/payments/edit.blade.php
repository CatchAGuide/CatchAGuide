@extends('admin.layouts.app')

@section('title', __('admin.legacy.payment_show', ['id' => $payment->id]))

@section('content')
    <div class="side-app">

        <!-- CONTAINER -->
        <div class="main-container container-fluid">

            <!-- PAGE-HEADER -->
            <div class="page-header">
                <h1 class="page-title">@yield('title')</h1>
                <div>
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="#">{{ __('admin.legacy.admin') }}</a></li>
                        <li class="breadcrumb-item"><a href="{{route('admin.payments.index')}}">{{ __('admin.legacy.payments') }}</a></li>
                        <li class="breadcrumb-item active" aria-current="page">@yield('title')</li>
                    </ol>
                </div>

            </div>
            <!-- PAGE-HEADER END -->
            <!-- Row -->
            <div class="row">
                @if($payment->is_completed == 0)
                    <div class="alert alert-light" role="alert">
                        {{ __('admin.legacy.payout_requested') }}
                    </div>
                @else
                    <div class="alert alert-success" role="alert">
                        {{ __('admin.legacy.payout_released') }}
                    </div>
                @endif

                <div class="col-xl-12">
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">{{ __('admin.legacy.customer') }}</h3>
                        </div>
                        <div class="card-body">
                            <div class="row">

                                <div class="col-lg-4 col-md-12">
                                    <div class="form-group">
                                        <label for="firstname">{{ __('admin.legacy.firstname') }}</label>
                                        <input type="text" class="form-control" id="firstname" name="firstname" placeholder="{{ __('admin.legacy.firstname') }}" value="{{ $payment->user->firstname }}">
                                    </div>
                                </div>
                                <div class="col-lg-4 col-md-12">
                                    <div class="form-group">
                                        <label for="lastname">{{ __('admin.legacy.lastname') }}</label>
                                        <input type="text" class="form-control" id="lastname" name="lastname" placeholder="{{ __('admin.legacy.lastname') }}" value="{{ $payment->user->lastname }}">
                                    </div>
                                </div>
                                <div class="col-lg-4 col-md-12">
                                    <div class="form-group">
                                        <label for="email">{{ __('admin.legacy.email_address') }}</label>
                                        <input type="email" class="form-control" id="email"  name="email" placeholder="{{ __('admin.legacy.email_address') }}" value="{{ $payment->user-> email}}">
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
            </div>
            <!-- End Row -->
            @if($payment->is_completed == 0 )
                <div class="row">
                    <div class="col-xl-12">
                        <div class="card">
                            <div class="card-header">
                                <h3 class="card-title">beantragte Auszahlung {{$payment->id}} aktueller Kontostand: {{two($payment->user->balance)}} €</h3>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-lg-6 col-md-6">
                                        <a href="{{route('admin.payments.aproveoutpayments', $payment->id)}}">
                                            <div class="alert alert-success" role="alert">
                                                {{ __('admin.legacy.approve_amount', ['amount' => two($payment->user->pending_balance)]) }} <i class="side-menu__icon fe fe-check"></i>
                                            </div>
                                        </a>

                                    </div>
                                    <div class="col-lg-6 col-md-6">
                                        <a href="{{route('admin.payments.deletepayments', $payment->id)}}">
                                            <div class="alert alert-danger" role="alert">
                                                {{ __('admin.legacy.reject_amount', ['amount' => two($payment->user->pending_balance)]) }} <i class="side-menu__icon fe fe-crosshair"></i>
                                            </div>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div
            @else
                <div class="row">
                    <div class="col-xl-12">
                        <div class="card">
                            <div class="card-header alert-success">
                                <h3 class="card-title">{{ __('admin.legacy.payout_paid', ['amount' => two($payment->amount)]) }}</h3>
                            </div>
                        </div>
                    </div>
                </div
            @endif
        </div>
        <!-- CONTAINER CLOSED -->

    </div>
@endsection
