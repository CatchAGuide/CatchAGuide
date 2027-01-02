@extends('admin.layouts.app')

{{-- Backoffice › Customers: search, role filter and paging on the server; one delete dialog for all rows. --}}

@section('title', __('admin.page_titles.customers'))

@php
    $t = 'admin.backoffice.lists.customers.';
    $pills = [['key' => null, 'label' => __('admin.backoffice.lists.all'), 'count' => $total]];
    foreach ($roleCounts as $role => $count) {
        $pills[] = ['key' => $role, 'label' => __($t.'role.'.$role), 'count' => $count];
    }
@endphp

@section('content')
<div class="bo-page bo-dlist-page">
    <div class="bo-page__head">
        <div>
            <h1 class="bo-page__title">{{ __('admin.page_titles.customers') }}</h1>
            <p class="bo-page__sub">{{ __($t.'subheading') }}</p>
        </div>
        <button type="button" class="bo-btn bo-btn--primary bo-btn--lg" data-bs-toggle="modal" data-bs-target="#admin-customer-create-modal">+ {{ __('admin.customers.create') }}</button>
    </div>

    @include('backoffice.partials.list.filters', [
        'filters' => $filters,
        'pills' => $pills,
        'placeholder' => __($t.'search_placeholder'),
    ])

    <section class="bo-card bo-card--flush" aria-label="{{ __('admin.page_titles.customers') }}">
        <div class="bo-dtable-wrap">
            <table class="bo-dtable bo-dtable--customers" data-bo-table="plain" data-bo-paginate="off">
                <thead>
                    <tr>
                        <th>{{ __($t.'col_customer') }}</th>
                        <th>{{ __('admin.customers.fields.role') }}</th>
                        <th class="bo-num">{{ __($t.'col_bookings') }}</th>
                        <th>{{ __($t.'col_joined') }}</th>
                        <th class="bo-dtable__actions-h"><span class="visually-hidden">{{ __('admin.legacy.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                @forelse($customers as $customer)
                    @php
                        $role = $customer->isVerifiedGuide() ? 'guide' : ($customer->isPendingGuide() ? 'pending' : ($customer->isProvider() ? 'provider' : 'customer'));
                        $guideAccess = $customer->isVerifiedGuide() || $customer->isPendingGuide();
                        $name = trim((string) $customer->full_name) ?: $customer->email;
                    @endphp
                    <tr>
                        <td class="bo-dtable__who" data-label="{{ __($t.'col_customer') }}">
                            <div class="bo-person">
                                @include('backoffice.partials.avatar', ['name' => $name])
                                <span class="bo-person__body">
                                    <a href="{{ route('admin.customers.edit', $customer) }}" class="bo-strong bo-ellipsis">{{ $name }}</a>
                                    <span class="bo-dtable__sub bo-ellipsis">#{{ $customer->id }} · {{ $customer->email }}</span>
                                </span>
                            </div>
                        </td>
                        <td data-label="{{ __('admin.customers.fields.role') }}">
                            <span class="bo-mini-tag bo-mini-tag--{{ $role }}">{{ __($t.'role.'.$role) }}</span>
                        </td>
                        <td class="bo-num" data-label="{{ __($t.'col_bookings') }}">{{ $customer->bookings_count }}</td>
                        <td class="bo-dtable__date" data-label="{{ __($t.'col_joined') }}">{{ $customer->created_at?->format('d.m.Y') ?? '–' }}</td>
                        <td class="bo-dtable__actions">
                            <div class="btn-group btn-group-sm">
                                <a href="{{ route('admin.customers.edit', $customer) }}" class="btn btn-outline-secondary" title="{{ __($t.'edit') }}" aria-label="{{ __($t.'edit') }}"><i class="fa fa-pen"></i></a>
                                <a href="{{ route('admin.guides.change-status', $customer) }}" data-bo-no-modal
                                   class="btn {{ $guideAccess ? 'btn-outline-danger' : 'btn-outline-success' }}"
                                   title="{{ $guideAccess ? __($t.'guide_off') : __($t.'guide_on') }}" aria-label="{{ $guideAccess ? __($t.'guide_off') : __($t.'guide_on') }}"
                                   onclick="return confirm(@js($guideAccess ? __($t.'guide_off_confirm', ['name' => $name]) : __($t.'guide_on_confirm', ['name' => $name])));">
                                    <i class="fa {{ $guideAccess ? 'fa-user-slash' : 'fa-user-check' }}"></i>
                                </a>
                                <button type="button" class="btn btn-outline-danger js-bo-delete-customer"
                                        data-url="{{ route('admin.customersdelete', $customer->id) }}" data-name="{{ $name }}"
                                        title="{{ __('admin.legacy.delete_customer') }}" aria-label="{{ __('admin.legacy.delete_customer') }}">
                                    <i class="fa fa-trash"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="bo-empty">{{ $filters->hasFilter() ? __('admin.backoffice.lists.no_match') : __('admin.backoffice.lists.empty') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('backoffice.partials.list.foot', ['page' => $customers])
    </section>
</div>

<div class="modal fade" id="bo-delete-customer" tabindex="-1" aria-labelledby="bo-delete-customer-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="bo-delete-customer-title">{{ __('admin.legacy.delete_customer') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('admin.legacy.back') }}"></button>
            </div>
            <div class="modal-body" data-template="{{ __('admin.legacy.delete_customer_confirm', ['name' => '__NAME__']) }}"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('admin.legacy.back') }}</button>
                <a href="#" class="btn btn-danger" data-bo-no-modal>{{ __('admin.legacy.delete') }}</a>
            </div>
        </div>
    </div>
</div>

@include('admin.pages.customers.partials.create-modal')
@endsection

@push('js_after')
    @include('backoffice.partials.list.autosubmit')
    <script>
        (function () {
            var modal = document.getElementById('bo-delete-customer');
            var body = modal.querySelector('.modal-body');
            var confirmLink = modal.querySelector('.modal-footer a');
            document.querySelectorAll('.js-bo-delete-customer').forEach(function (button) {
                button.addEventListener('click', function () {
                    body.textContent = body.dataset.template.replace('__NAME__', button.dataset.name);
                    confirmLink.href = button.dataset.url;
                    bootstrap.Modal.getOrCreateInstance(modal).show();
                });
            });
        })();
    </script>
@endpush
