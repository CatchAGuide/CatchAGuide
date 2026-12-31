@extends('admin.layouts.app')

@section('title', __('crm.list.heading'))

@section('content')
<div class="side-app">
    <div class="main-container container-fluid">
        <div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h1 class="page-title mb-1">{{ __('crm.list.heading') }}</h1>
                <p class="text-muted small mb-0">{{ __('crm.list.subheading') }}</p>
            </div>
            <a href="{{ route('backoffice.sales.cases.create') }}" class="btn btn-primary btn-sm"><i class="fe fe-plus me-1"></i>{{ __('crm.menu.add') }}</a>
        </div>

        @include('admin.pages.crm.partials.notices')

        <form method="GET" class="card card-body">
            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-3">
                    <label class="form-label small mb-1" for="crm-q">{{ __('crm.list.search') }}</label>
                    <input id="crm-q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm" placeholder="{{ __('crm.list.search_placeholder') }}">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1" for="crm-product">{{ __('crm.list.product') }}</label>
                    <select id="crm-product" name="product" class="form-select form-select-sm">
                        <option value="">{{ __('crm.list.all') }}</option>
                        @foreach($products as $product)
                            <option value="{{ $product->value }}" @selected(($filters['product'] ?? '') === $product->value)>{{ $product->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1" for="crm-status">{{ __('crm.list.status') }}</label>
                    <select id="crm-status" name="status" class="form-select form-select-sm">
                        <option value="">{{ __('crm.list.all') }}</option>
                        <option value="open" @selected(($filters['status'] ?? '') === 'open')>{{ __('crm.list.open') }}</option>
                        @foreach($statuses as $status)
                            <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1" for="crm-owner">{{ __('crm.list.owner') }}</label>
                    <select id="crm-owner" name="owner" class="form-select form-select-sm">
                        <option value="">{{ __('crm.list.all') }}</option>
                        <option value="me" @selected(($filters['owner'] ?? '') === 'me')>{{ __('crm.list.owner_me') }}</option>
                        <option value="none" @selected(($filters['owner'] ?? '') === 'none')>{{ __('crm.list.owner_none') }}</option>
                        @foreach($employees as $employee)
                            <option value="{{ $employee->id }}" @selected((string) ($filters['owner'] ?? '') === (string) $employee->id)>{{ $employee->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1" for="crm-follow-up">{{ __('crm.list.follow_up') }}</label>
                    <select id="crm-follow-up" name="follow_up" class="form-select form-select-sm">
                        <option value="">{{ __('crm.list.all') }}</option>
                        @foreach($followUpFilters as $key)
                            <option value="{{ $key }}" @selected(($filters['follow_up'] ?? '') === $key)>{{ __('crm.list.follow_up_filter.'.$key) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-1">
                    <button class="btn btn-secondary btn-sm w-100">{{ __('crm.list.filter') }}</button>
                </div>
            </div>
        </form>

        <div class="card">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>{{ __('crm.list.case') }}</th>
                            <th>{{ __('crm.list.customer') }}</th>
                            <th>{{ __('crm.list.product') }}</th>
                            <th>{{ __('crm.list.status') }}</th>
                            <th>{{ __('crm.list.channel') }}</th>
                            <th>{{ __('crm.list.travel') }}</th>
                            <th>{{ __('crm.list.follow_up') }}</th>
                            <th>{{ __('crm.list.owner') }}</th>
                            <th>{{ __('crm.list.created') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($cases as $case)
                            <tr>
                                <td><a href="{{ route('backoffice.sales.cases.show', $case) }}" class="fw-bold">{{ $case->case_number }}</a></td>
                                <td>
                                    <div>{{ $case->customer_name }}</div>
                                    <div class="text-muted small">{{ $case->customer_email ?? $case->customer_phone }}</div>
                                </td>
                                <td>{{ $case->product_type->label() }}</td>
                                <td>@include('admin.pages.crm.partials.status-badge', ['case' => $case])</td>
                                <td>{{ $case->channel->label() }}</td>
                                <td>{{ $case->travel_from?->format('d.m.Y') ?? '–' }}</td>
                                <td>{{ $case->follow_up_date?->format('d.m.Y') ?? '–' }}</td>
                                <td>{{ $case->owner?->name ?? '–' }}</td>
                                <td>{{ $case->created_at?->format('d.m.Y') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="text-center text-muted py-4">{{ __('crm.list.empty') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($cases->hasPages())
                <div class="card-footer">{{ $cases->links() }}</div>
            @endif
        </div>
    </div>
</div>
@endsection
