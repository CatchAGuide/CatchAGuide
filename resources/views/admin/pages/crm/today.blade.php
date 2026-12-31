@extends('admin.layouts.app')

@section('title', __('crm.today.heading'))

@section('content')
<div class="side-app">
    <div class="main-container container-fluid">
        <div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h1 class="page-title mb-1">{{ __('crm.today.heading') }}</h1>
                <p class="text-muted small mb-0">{{ __('crm.today.subheading') }}</p>
            </div>
            <a href="{{ route('backoffice.sales.cases.create') }}" class="btn btn-primary btn-sm"><i class="fe fe-plus me-1"></i>{{ __('crm.menu.add') }}</a>
        </div>

        @include('admin.pages.crm.partials.notices')

        <div class="card card-body py-2">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <nav class="btn-group btn-group-sm" aria-label="{{ __('crm.today.heading') }}">
                    @foreach($filters as $key)
                        <a href="{{ route('backoffice.sales.today', array_filter(['filter' => $key === 'all' ? null : $key, 'mine' => $mine ? 1 : null])) }}"
                           class="btn {{ $filter === $key ? 'btn-primary' : 'btn-outline-primary' }}"
                           @if($filter === $key) aria-current="page" @endif>
                            {{ __('crm.today.filter.'.$key) }} <span class="badge bg-light text-dark ms-1">{{ $counts[$key] ?? 0 }}</span>
                        </a>
                    @endforeach
                </nav>
                <a href="{{ route('backoffice.sales.today', array_filter(['filter' => $filter === 'all' ? null : $filter, 'mine' => $mine ? null : 1])) }}"
                   class="btn btn-sm {{ $mine ? 'btn-secondary' : 'btn-outline-secondary' }}" title="{{ __('crm.today.mine_hint') }}" @if($mine) aria-pressed="true" @endif>
                    <i class="fe fe-user me-1"></i>{{ __('crm.today.mine') }}
                </a>
            </div>
        </div>

        <div class="card">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>{{ __('crm.list.case') }}</th>
                            <th>{{ __('crm.list.customer') }}</th>
                            <th>{{ __('crm.list.product') }}</th>
                            <th>{{ __('crm.list.status') }}</th>
                            <th>{{ __('crm.today.task') }}</th>
                            <th>{{ __('crm.list.follow_up') }}</th>
                            <th>{{ __('crm.list.owner') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $row)
                            @php($case = $row['case'])
                            <tr>
                                <td><a href="{{ route('backoffice.sales.cases.show', $case) }}" class="fw-bold">{{ $case->case_number }}</a></td>
                                <td>
                                    <div>{{ $case->customer_name }}</div>
                                    <div class="text-muted small">{{ $case->customer_email ?? $case->customer_phone }}</div>
                                </td>
                                <td>{{ $case->product_type->label() }}</td>
                                <td>@include('admin.pages.crm.partials.status-badge', ['case' => $case])</td>
                                <td>
                                    <span class="badge bg-{{ $row['priority']->badge() }} me-1">{{ $row['priority']->label() }}</span>
                                    {{ $row['task']?->keyword ?? __('crm.today.no_task') }}
                                </td>
                                <td>{{ $case->follow_up_date?->format('d.m.Y') ?? '–' }}</td>
                                <td>{{ $case->owner?->name ?? '–' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">{{ __('crm.today.empty') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
