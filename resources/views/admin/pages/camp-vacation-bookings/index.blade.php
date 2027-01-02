@use('Illuminate\Support\Str')
@extends('admin.layouts.app')
@use('App\Models\CampVacationBooking')

@section('title', 'Camp/Vacation Booking Requests')

@section('custom_style')
<style>
    /* Bootstrap dropdowns get clipped inside .table-responsive (overflow: auto). Allow overflow on larger screens. */
    @media (min-width: 992px) {
        .table-responsive {
            overflow: visible;
        }
    }
    .dropdown-menu {
        z-index: 2000;
    }

    /* Reuse the same status button styles as contact requests */
    .js-status-dropdown-btn.btn-status-open { background-color: #0d6efd; border-color: #0d6efd; color: #fff; }
    .js-status-dropdown-btn.btn-status-open:hover { background-color: #0b5ed7; border-color: #0a58ca; color: #fff; }
    .js-status-dropdown-btn.btn-status-in_process { background-color: #ffc107; border-color: #ffc107; color: #000; }
    .js-status-dropdown-btn.btn-status-in_process:hover { background-color: #e0a800; border-color: #d39e00; color: #000; }
    .js-status-dropdown-btn.btn-status-done { background-color: #198754; border-color: #198754; color: #fff; }
    .js-status-dropdown-btn.btn-status-done:hover { background-color: #157347; border-color: #146c43; color: #fff; }

    #camp-vacation-bookings-datatable {
        table-layout: fixed;
    }
    #camp-vacation-bookings-datatable thead th {
        font-weight: 600;
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #6c757d;
        border-bottom: 1px solid #dee2e6;
        padding: 0.85rem 1rem;
        white-space: normal;
    }
    #camp-vacation-bookings-datatable tbody td {
        padding: 0.85rem 1rem;
        vertical-align: middle;
        border-bottom: 1px solid #eee;
        font-size: 0.9rem;
        overflow: hidden;
    }
    #camp-vacation-bookings-datatable tbody td.col-status,
    #camp-vacation-bookings-datatable tbody td.col-actions {
        overflow: visible;
    }
    #camp-vacation-bookings-datatable tbody tr:has(.dropdown.show) {
        position: relative;
        z-index: 20;
    }
    #camp-vacation-bookings-datatable tbody tr:hover { background-color: #f8f9fa; }

    /* Column widths sum to 100% and are enforced via table-layout: fixed
       above so cells truncate instead of overflowing the card / page. */
    #camp-vacation-bookings-datatable .col-id { width: 4%; }
    #camp-vacation-bookings-datatable .col-guest { width: 13%; }
    #camp-vacation-bookings-datatable .col-contact { width: 13%; }
    #camp-vacation-bookings-datatable .col-source { width: 24%; }
    #camp-vacation-bookings-datatable .col-preferred-date { width: 9%; }
    #camp-vacation-bookings-datatable .col-persons { width: 6%; }
    #camp-vacation-bookings-datatable .col-created { width: 11%; }
    #camp-vacation-bookings-datatable .col-status { width: 9%; }
    #camp-vacation-bookings-datatable .col-actions { width: 11%; }

    /* Mobile: collapse the table into stacked cards instead of a
       9-column horizontal-scroll table that overlaps surrounding content. */
    @media (max-width: 767.98px) {
        #camp-vacation-bookings-datatable {
            table-layout: auto;
        }
        #camp-vacation-bookings-datatable thead {
            position: absolute;
            width: 1px;
            height: 1px;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            white-space: nowrap;
            border: 0;
        }
        #camp-vacation-bookings-datatable,
        #camp-vacation-bookings-datatable tbody,
        #camp-vacation-bookings-datatable tr,
        #camp-vacation-bookings-datatable td {
            display: block;
            width: 100% !important;
        }
        #camp-vacation-bookings-datatable tr {
            margin-bottom: 1rem;
            border: 1px solid #e9ecef;
            border-radius: 0.5rem;
            padding: 0.5rem 0.75rem;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06);
        }
        #camp-vacation-bookings-datatable td {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.6rem 0.1rem;
            border-bottom: 1px solid #f1f3f5;
            text-align: right;
            overflow: visible;
        }
        #camp-vacation-bookings-datatable tr td:last-child { border-bottom: none; }
        #camp-vacation-bookings-datatable td::before {
            content: attr(data-label);
            flex-shrink: 0;
            font-weight: 600;
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #6c757d;
            text-align: left;
        }
        #camp-vacation-bookings-datatable td.cr-td-source {
            display: block;
            text-align: left;
        }
        #camp-vacation-bookings-datatable td.cr-td-source::before {
            display: block;
            margin-bottom: 0.4rem;
        }
        #camp-vacation-bookings-datatable td.cr-td-actions {
            justify-content: flex-start;
        }
        #camp-vacation-bookings-datatable td.cr-td-actions::before {
            display: none;
        }
    }

    .cr-source-cell { display: flex; align-items: center; gap: 0.75rem; min-height: 3rem; }
    .cr-source-cell__thumb { width: 40px; height: 40px; border-radius: 50%; flex-shrink: 0; background: #e9ecef; }
    .cr-source-cell__thumb--img { object-fit: cover; }
    .cr-source-cell__body { min-width: 0; flex: 1; }
    .cr-source-cell__badge { font-size: 0.65rem; font-weight: 600; padding: 0.1rem 0.35rem; border-radius: 3px; display: inline-block; margin-bottom: 0.2rem; }
    .cr-source-cell__badge--vacation { background: #e8f5e9; color: #2e7d32; }
    .cr-source-cell__badge--camp { background: #fff8e1; color: #f57c00; }
    .cr-source-cell__title { font-size: 0.9rem; font-weight: 600; color: #212529; display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .cr-source-cell__location { font-size: 0.8rem; color: #6c757d; display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; margin-top: 0.1rem; }
    .cr-source-cell__links { display: inline-flex; align-items: center; gap: 0.25rem; flex-shrink: 0; }
    .cr-source-cell__links a { width: 28px; height: 28px; padding: 0; display: inline-flex; align-items: center; justify-content: center; border-radius: 6px; font-size: 0.75rem; color: #495057; border: 1px solid #dee2e6; text-decoration: none; }
    .cr-source-cell__links a:hover { background: #e9ecef; color: #0d6efd; border-color: #adb5bd; }

    .cr-created { white-space: nowrap; font-size: 0.85rem; color: #6c757d; }
    .cr-row-contact { display: block; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .meta-pill { display:inline-flex; align-items:center; gap:.35rem; padding:.2rem .5rem; border:1px solid #dee2e6; border-radius:999px; font-size:.8rem; color:#495057; background:#fff; }
    .meta-pill i { color:#6c757d; }

    /* Dropdown polish for manual creation modal */
    #source-dropdown {
        background: #ffffff;
        border-radius: 0.5rem;
        box-shadow: 0 10px 30px rgba(15, 23, 42, 0.18);
    }

    #source-dropdown .source-card {
        border-radius: 0;
        border-left: none;
        border-right: none;
        box-shadow: none;
        cursor: pointer;
        transition: background-color 120ms ease;
    }

    #source-dropdown #source-dropdown-list .source-card:nth-child(odd) { background: #ffffff; }
    #source-dropdown #source-dropdown-list .source-card:nth-child(even) { background: #f8fafc; }
    #source-dropdown #source-dropdown-list .source-card:hover { background: #eef2ff; }

    #source-dropdown .source-card:first-child {
        border-top-left-radius: 0.5rem;
        border-top-right-radius: 0.5rem;
    }

    #source-dropdown .source-card:last-child {
        border-bottom-left-radius: 0.5rem;
        border-bottom-right-radius: 0.5rem;
        border-bottom: none;
    }
</style>
@endsection

@section('content')
<div class="side-app">
    <div class="main-container container-fluid">
        <div class="page-header">
            <h1 class="page-title">@yield('title')</h1>
            <div>
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('admin.index') }}">Admin</a></li>
                    <li class="breadcrumb-item active" aria-current="page">@yield('title')</li>
                </ol>
            </div>
        </div>

        @php
            $statsOpen = $bookingRequests->where('status', 'new')->count();
            $statsInProcess = $bookingRequests->whereIn('status', ['clarifying', 'offer_sent'])->count();
            $statsDone = $bookingRequests->whereIn('status', ['booked', 'completed', 'closed', 'lost'])->count();
        @endphp

        <div class="row row-sm mb-3">
            <div class="col-12">
                <div class="d-flex flex-wrap gap-3 align-items-center justify-content-between">
                    <div class="d-flex flex-wrap gap-3">
                        <span class="meta-pill"><i class="fa fa-inbox"></i> Total: <strong>{{ $bookingRequests->count() }}</strong></span>
                        <span class="meta-pill"><i class="fa fa-folder-open"></i> {{ __('crm.legacy.stat_new') }}: <strong>{{ $statsOpen }}</strong></span>
                        <span class="meta-pill"><i class="fa fa-spinner"></i> {{ __('crm.legacy.stat_in_progress') }}: <strong>{{ $statsInProcess }}</strong></span>
                        <span class="meta-pill"><i class="fa fa-check-circle"></i> {{ __('crm.legacy.stat_finished') }}: <strong>{{ $statsDone }}</strong> @include('admin.partials.done-split', ['requests' => $bookingRequests])</span>
                    </div>
                    <div class="ms-auto">
                        <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#manualCampVacationBookingModal">
                            <i class="fa fa-plus me-1"></i> Create request
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="row row-sm">
            <div class="col-12">
                <div class="card shadow-sm border-0">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0" id="camp-vacation-bookings-datatable">
                                <thead>
                                    <tr>
                                        <th class="col-id">ID</th>
                                        <th class="col-guest">Guest</th>
                                        <th class="col-contact">Contact</th>
                                        <th class="col-source">Camp/Vacation</th>
                                        <th class="col-preferred-date">Preferred tour date</th>
                                        <th class="col-persons">Persons</th>
                                        <th class="col-created">Request created</th>
                                        <th class="col-status">Status</th>
                                        <th class="col-actions text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($bookingRequests as $request)
                                        @php
                                            $rowStatus = $request->status ?? 'new';
                                            $sourceType = strtolower($request->source_type);
                                            $frontUrl = $request->getSourceFrontUrl();
                                            $thumbUrl = $request->getSourceThumbnailUrl();
                                            $sourceTitle = $request->getSourceTitle();
                                            $sourceLocation = $request->getSourceLocation();
                                            $sourceLabel = CampVacationBooking::sourceTypeLabel($request->source_type);
                                            $preferredDateStr = optional($request->preferred_date)->format('Y-m-d');
                                            $replySubject = 'Re: Booking request';
                                            if (!empty($sourceTitle)) {
                                                $replySubject .= ' – ' . $sourceTitle;
                                            }
                                            if (!empty($preferredDateStr)) {
                                                $replySubject .= ' (' . $preferredDateStr . ')';
                                            }
                                        @endphp
                                        <tr>
                                            <td class="col-id fw-semibold" data-label="ID">#{{ $request->id }}</td>
                                            <td class="col-guest" data-label="Guest">
                                                <span class="cr-row-contact" title="{{ e($request->name) }}">{{ $request->name ?: '—' }}</span>
                                            </td>
                                            <td class="col-contact" data-label="Contact">
                                                <div class="cr-row-contact" title="{{ e($request->email) }}">{{ $request->email ?: '—' }}</div>
                                                <div class="cr-row-contact text-muted" title="{{ e(($request->phone_country_code ?? '') . ' ' . ($request->phone ?? '')) }}">{{ trim(($request->phone_country_code ?? '') . ' ' . ($request->phone ?? '')) ?: '—' }}</div>
                                            </td>
                                            <td class="col-source cr-td-source" data-label="Camp/Vacation">
                                                <div class="cr-source-cell" title="{{ $request->getSourceLabel() }}">
                                                    @if($thumbUrl)
                                                        <img src="{{ $thumbUrl }}" alt="" class="cr-source-cell__thumb cr-source-cell__thumb--img" loading="lazy" onerror="this.style.display='none';">
                                                    @else
                                                        <div class="cr-source-cell__thumb" style="display:flex;align-items:center;justify-content:center;color:#adb5bd;font-size:1rem;"><i class="fa fa-image"></i></div>
                                                    @endif
                                                    <div class="cr-source-cell__body">
                                                        <span class="cr-source-cell__badge cr-source-cell__badge--{{ $sourceType }}">{{ $sourceLabel }} #{{ $request->source_id }}</span>
                                                        @if($sourceTitle)
                                                            <span class="cr-source-cell__title">{{ Str::limit($sourceTitle, 42) }}</span>
                                                        @endif
                                                        @if($sourceLocation)
                                                            <span class="cr-source-cell__location">{{ Str::limit($sourceLocation, 48) }}</span>
                                                        @endif
                                                    </div>
                                                    <span class="cr-source-cell__links">
                                                        @if($frontUrl)
                                                            <a href="{{ $frontUrl }}" target="_blank" rel="noopener" title="View on site"><i class="fa fa-external-link-alt"></i></a>
                                                        @endif
                                                    </span>
                                                </div>
                                            </td>
                                            <td class="col-preferred-date" data-label="Preferred date">{{ optional($request->preferred_date)->format('Y-m-d') ?: '—' }}</td>
                                            <td class="col-persons" data-label="Persons">{{ $request->number_of_persons ?: '—' }}</td>
                                            <td class="col-created cr-created" data-order="{{ optional($request->created_at)->timestamp }}" data-label="Requested">
                                                {{ optional($request->created_at)->format('M j, Y g:i A') }}
                                            </td>
                                            <td class="col-status" data-label="Status">
                                                @include('admin.partials.request-status-dropdown', [
                                                    'item' => $request,
                                                    'updateUrl' => route('admin.camp-vacation-bookings.update-status', $request),
                                                    'historyUrl' => route('admin.camp-vacation-bookings.status-history', $request),
                                                    'summary' => $statusSummaries[$request->id] ?? null,
                                                ])
                                            </td>
                                            <td class="col-actions cr-td-actions text-end text-nowrap" data-label="Actions">
                                                @include('admin.pages.camp-vacation-bookings.partials.row-actions', ['request' => $request, 'offers' => $offers])
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="9" class="text-center py-5 text-muted">
                                                <i class="fa fa-inbox fa-2x mb-2 d-block"></i>
                                                No camp/vacation booking requests found.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@include('admin.pages.camp-vacation-bookings.partials.index-modals')
@endsection

@section('js_after')
@include('admin.pages.camp-vacation-bookings.partials.index-script')
@endsection

