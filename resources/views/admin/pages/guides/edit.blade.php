@extends('admin.layouts.app')

@section('title', __('admin.legacy.guide_edit', ['id' => $guide->id]))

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
                        <li class="breadcrumb-item"><a href="#">Guide</a></li>
                        <li class="breadcrumb-item active" aria-current="page">@yield('title')</li>
                    </ol>
                </div>

            </div>
            <!-- PAGE-HEADER END -->
            <!-- Row -->
            <div class="row">
                @if (Session::has('message'))
                    <div class="alert alert-info">{{ Session::get('message') }}</div>
                @endif
                <div class="col-xl-12">
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">@yield('title')</h3>
                        </div>
                        <div class="card-body">
                            <form action="{{route('admin.guides.update', $guide->id)}}" method="post">
                                @csrf
                                @method('PUT')
                                <div class="row">
                                    <div class="col-lg-4 col-md-12">
                                        <div class="form-group">
                                            <label for="firstname">{{ __('admin.legacy.firstname') }}</label>
                                            <input type="text" class="form-control" id="firstname" name="firstname"
                                                   placeholder="{{ __('admin.legacy.firstname') }}" value="{{ $guide->firstname }}">
                                        </div>
                                    </div>
                                    <div class="col-lg-4 col-md-12">
                                        <div class="form-group">
                                            <label for="lastname">{{ __('admin.legacy.lastname') }}</label>
                                            <input type="text" class="form-control" id="lastname" name="lastname"
                                                   placeholder="{{ __('admin.legacy.lastname') }}" value="{{ $guide->lastname }}">
                                        </div>
                                    </div>
                                    <div class="form-group col-md-4">
                                        <label for="birthday">{{ __('admin.legacy.birthday') }}</label>
                                        <input type="date" max="{{ Carbon\Carbon::now()->format('Y-m-d') }}" class="form-control" id="birthday" name="information[birthday]"
                                               placeholder="{{ __('admin.legacy.birthday') }}" value="{{ $guide->information?->birthday?->format('Y-m-d') ?? '' }}">
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="form-group col-md-4">
                                        <label for="address">{{ __('admin.legacy.street') }}<span style="color: #e8604c">*</span></label>
                                        <input type="text" class="form-control" id="address" placeholder="{{ __('admin.legacy.street') }}" required
                                               name="information[address]" value="{{$guide->information->address ?? ''}}">
                                    </div>
                                    <div class="form-group col-md-2">
                                        <label for="address_number">{{ __('admin.legacy.house_number') }}<span style="color: #e8604c">*</span></label>
                                        <input type="number" class="form-control" id="address_number" placeholder="{{ __('admin.legacy.house_number') }}"
                                               name="information[address_number]"
                                               value="{{$guide->information->address_number ?? ''}}" required>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="form-group col-md-4">
                                        <label for="postal">{{ __('admin.legacy.postal') }}<span style="color: #e8604c">*</span></label>
                                        <input type="text" class="form-control" id="postal" name="information[postal]" placeholder="{{ __('admin.legacy.postal') }}"
                                               value="{{$guide->information->postal ?? ''}}" required>
                                    </div>
                                    <div class="form-group col-md-8">
                                        <label for="city">{{ __('admin.legacy.city') }}<span style="color: #e8604c">*</span></label>
                                        <input type="text" class="form-control" id="city" name="information[city]" placeholder="{{ __('admin.legacy.city') }}"
                                               value="{{$guide->information->city ?? ''}}" required>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="form-group col-md-6">
                                        <label for="phone">{{ __('admin.legacy.phone') }}<span style="color: #e8604c">*</span></label>
                                        <input type="text" class="form-control" id="phone" name="information[phone]" placeholder="{{ __('admin.legacy.phone') }}"
                                               value="{{$guide->information->phone ?? ''}}" required>
                                    </div>
                                    <div class="form-group col-md-6">
                                        <label for="Email">{{ __('admin.legacy.email') }}<span style="color: #e8604c">*</span></label>
                                        <input type="text" class="form-control" id="city" name="email" placeholder="{{ __('admin.legacy.email') }}"
                                               value="{{$guide->email ?? ''}}" required>
                                    </div>
                                    <div class="form-group col-md-6">
                                        <label for="taxId">{{ __('admin.legacy.vat_id') }}</label>
                                        <input type="text" class="form-control" id="taxId" name="taxId" placeholder="{{ __('admin.legacy.vat_id') }}"
                                               value="{{$guide->tax_id ?? ''}}">
                                    </div>
                                </div>
                                <div class="card-footer text-end">
                                    <button type="submit" class=" btn btn-success my-1">{{ __('admin.legacy.save') }}</button>
                                    <a href="{{ route('admin.customers.index') }}"
                                       class="btn btn-danger my-1">{{ __('admin.legacy.cancel') }}</a>
                                </div>
                            </form>


                        </div>

                    </div>
                </div>
            </div>
            <!-- End Row -->
        </div>
        <!-- CONTAINER CLOSED -->

    </div>
@endsection
