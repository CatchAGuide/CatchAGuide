@extends('admin.layouts.app')

@section('title', __('admin.legacy.guide_show', ['id' => $guides->id]))

@section('content')

    <div class="side-app">

        <!-- CONTAINER -->
        <div class="main-container container-fluid">

            <!-- PAGE-HEADER -->
            <div class="page-header">
                <h1 class="page-title">@yield('title')</h1>
                <div>
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="#">{{ __('admin.legacy.details') }}</a></li>
                        <li class="breadcrumb-item"><a href="#">Guide</a></li>
                        <li class="breadcrumb-item active" aria-current="page">@yield('title')</li>
                    </ol>
                </div>

            </div>
            <!-- PAGE-HEADER END -->
            <!-- Row -->
            <div class="row">
                <div class="col-xl-12">
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">@yield('title')</h3>
                        </div>
                        <div class="card-body">
                                <div class="row">
                                    <div class="col-lg-6 col-md-12">
                                        <div class="form-group">
                                            <label for="firstname">{{ __('admin.legacy.firstname') }}</label>
                                            <input type="text" class="form-control" id="firstname" name="firstname" placeholder="{{ __('admin.legacy.firstname') }}" disabled value="{{ $guides->firstname }}">
                                        </div>
                                    </div>
                                    <div class="col-lg-6 col-md-12">
                                        <div class="form-group">
                                            <label for="lastname">{{ __('admin.legacy.lastname') }}</label>
                                            <input type="text" class="form-control" id="lastname" name="lastname" placeholder="{{ __('admin.legacy.lastname') }}" disabled value="{{ $guides->lastname }}">
                                        </div>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label for="email">{{ __('admin.legacy.email_address') }}</label>
                                    <input type="email" class="form-control" id="email"  name="email" placeholder="{{ __('admin.legacy.email_address') }}" disabled value="{{ $guides-> email}}">
                                </div>
                            <div class="row row-sm">
                                <div class="col-lg-12">
                                    <div class="card">
                                        <div class="card-body">
                                            <div class="table-responsive">
                                                <table class="table table-bordered text-nowrap border-bottom" id="responsive-datatable">
                                                    <thead>
                                                    <tr>
                                                        <th class="wd-15p border-bottom-0">ID</th>
                                                        <th class="wd-15p border-bottom-0">{{ __('admin.legacy.tour_name') }}</th>
                                                        <th class="wd-15p border-bottom-0">{{ __('admin.legacy.region') }}</th>
                                                        <th class="wd-20p border-bottom-0">{{ __('admin.legacy.recommended_for') }}</th>
                                                        <th class="wd-15p border-bottom-0">{{ __('admin.legacy.max_guests') }}</th>
                                                        <th class="wd-10p border-bottom-0">{{ __('admin.legacy.duration') }}</th>
                                                        <th class="wd-10p border-bottom-0">{{ __('admin.legacy.guide_id') }}</th>
                                                        <th class="wd-10p border-bottom-0">{{ __('admin.legacy.guide_name') }}</th>
                                                        <th class="wd-25p border-bottom-0">{{ __('admin.legacy.required_license') }}</th>
                                                        <th class="wd-25p border-bottom-0">{{ __('admin.legacy.target_fish') }}</th>
                                                        <th class="wd-25p border-bottom-0">{{ __('admin.legacy.water') }}</th>
                                                        <th class="wd-25p border-bottom-0">{{ __('admin.legacy.description') }}</th>
                                                        <th class="wd-25p border-bottom-0"> {{ __('admin.legacy.required_equipment') }}</th>
                                                        <th class="wd-25p border-bottom-0">{{ __('admin.legacy.provided_equipment') }}</th>
                                                        <th class="wd-25p border-bottom-0">{{ __('admin.legacy.additional_info') }}</th>
                                                        <th class="wd-25p border-bottom-0">{{ __('admin.legacy.price_per_person') }}</th>
                                                        <th class="wd-25p border-bottom-0">{{ __('admin.legacy.price_two') }}</th>
                                                        <th class="wd-25p border-bottom-0">{{ __('admin.legacy.price_three') }}</th>
                                                    </tr>
                                                    </thead>
                                                    <tbody>
                                                    @foreach($guides->guidings as $guiding)
                                                        <tr>
                                                            <td>{{$guiding-> id}}</td>
                                                            <td>{{$guiding -> title}}</td>
                                                            <td>{{$guiding -> location}}</td>
                                                            <td>{{$guiding -> recommended_for}}</td>
                                                            <td>{{$guiding -> max_guests}}</td>
                                                            <td>{{$guiding -> duration}}</td>
                                                            <td>{{$guiding -> user->id}}</td>
                                                            <td>{{$guiding -> user->full_name }}</td>
                                                            <td>{{$guiding -> required_special_license}}</td>
                                                            <td>{{$guiding -> fishing_type}}</td>
                                                            <td>{{$guiding -> fishing_from}}</td>
                                                            <td>{{$guiding -> description}}</td>
                                                            <td>{{$guiding -> required_equipment}}</td>
                                                            <td>{{$guiding -> provided_equipment}}</td>
                                                            <td>{{$guiding -> additional_information}}</td>
                                                            <td>{{$guiding -> price}}</td>
                                                            <td>{{$guiding -> price_two_persons}}</td>
                                                            <td>{{$guiding -> price_three_persons}}</td>

                                                        </tr>
                                                    </tbody>
                                                    @endforeach
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </div>

                    </div>
                </div>
            </div>
            <!-- End Row -->
        </div>
        <!-- CONTAINER CLOSED -->

    </div>
@endsection
