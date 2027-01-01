@extends('admin.layouts.app')

@section('title', __('admin.page_titles.customers'))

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
                        <li class="breadcrumb-item active" aria-current="page">@yield('title')</li>
                    </ol>
                </div>

            </div>
            <!-- PAGE-HEADER END -->
            <!-- Row -->
            <div class="row row-sm">
                <div class="col-lg-12">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h3 class="card-title mb-0">@yield('title')</h3>
                            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#admin-customer-create-modal">
                                <i class="fa fa-plus"></i> {{ __('admin.customers.create') }}
                            </button>
                        </div>
                        <div class="card-body">
                            @if(session('success'))
                                <div class="alert alert-success alert-dismissible fade show" role="alert">
                                    {{ session('success') }}
                                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                </div>
                            @endif
                            <div class="table-responsive">
                                <table class="table table-bordered text-nowrap border-bottom" id="responsive-datatable">
                                    <thead>
                                    <tr>
                                        <th class="wd-15p border-bottom-0">ID</th>
                                        <th class="wd-15p border-bottom-0">Name</th>
                                        <th class="wd-20p border-bottom-0">{{ __('admin.legacy.email_address') }}</th>
                                        <th class="wd-25p border-bottom-0 text-center">{{ __('admin.customers.fields.role') }}</th>
                                        <th class="wd-25p border-bottom-0 text-center">{{ __('admin.legacy.actions') }}</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($customers as $customer)
                                            <tr>
                                                <td>{{ $customer->id }}</td>
                                                <td>{{ $customer->full_name }}</td>
                                                <td>{{ $customer->email }}</td>
                                                <td class="text-center">
                                                    @if($customer->isVerifiedGuide())
                                                        <span class="badge badge-success-light">{{ __('admin.customers.role_guide') }}</span>
                                                    @elseif($customer->isProvider())
                                                        <span class="badge badge-primary-light">{{ __('admin.customers.role_provider') }}</span>
                                                    @else
                                                        <span class="badge badge-secondary-light">{{ __('admin.customers.role_customer') }}</span>
                                                    @endif
                                                </td>
                                                <td class="text-center">
                                                    <div class="btn-group">
                                                        @if($customer->isVerifiedGuide() || $customer->isPendingGuide())
                                                            <a href="{{ route('admin.guides.change-status', $customer) }}" title="Deaktiviere Guidezugang" class="btn btn-sm btn-danger"><i class="fa fa-times"></i></a>
                                                        @else
                                                            <a href="{{ route('admin.guides.change-status', $customer) }}" title="Guide Zugang aktivieren" class="btn btn-sm btn-success"><i class="fa fa-check"></i></a>
                                                        @endif
                                                        <a title="Kunden ansehen" href="{{ route('admin.customers.edit', $customer) }}" class="btn btn-sm btn-secondary"><i class="fa fa-pen"></i></a>
                                                        <a title="{{ __('admin.legacy.delete_customer') }}" class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#deletemodal{{$customer->id}}">
                                                            <i style="color:white;" class="fa fa-trash"></i>
                                                        </a>

                                                        <!-- Modal -->
                                                        <div class="modal fade" id="deletemodal{{$customer->id}}" tabindex="-1" aria-labelledby="exampleModalLabel" aria-hidden="true">
                                                            <div class="modal-dialog modal-dialog-centered">
                                                                <div class="modal-content">
                                                                    <div class="modal-header">
                                                                        <h5 class="modal-title" id="exampleModalLabel">{{ __('admin.legacy.delete_customer') }}</h5>
                                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                                    </div>
                                                                    <div class="modal-body">
                                                                    {{ __('admin.legacy.delete_customer_confirm', ['name' => $customer->firstname.' '.$customer->lastname]) }}
                                                                    </div>
                                                                    <div class="modal-footer">
                                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('admin.legacy.back') }}</button>
                                                                        <a href="{{route('admin.customersdelete', $customer->id)}}">
                                                                            <button type="button" class="btn btn-danger">{{ __('admin.legacy.delete') }}</button>
                                                                        </a>

                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>

                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- End Row -->
        </div>
        <!-- CONTAINER CLOSED -->

    </div>

    @include('admin.pages.customers.partials.create-modal')
@endsection
