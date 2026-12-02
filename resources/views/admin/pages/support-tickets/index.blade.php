@extends('admin.layouts.app')

@section('title', __('guide_area.support.admin.title'))

@section('content')
<div class="side-app">
    <div class="main-container container-fluid">
        <div class="page-header">
            <h1 class="page-title">{{ __('guide_area.support.admin.title') }}</h1>
            <span class="badge bg-warning text-dark">{{ __('guide_area.support.admin.open_count', ['count' => (int) ($counts['open'] ?? 0)]) }}</span>
        </div>

        @if (session('message'))
            <div class="alert alert-success">{{ session('message') }}</div>
        @endif

        <div class="card">
            <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
                <div class="btn-group" role="group">
                    @foreach (['open', 'answered', 'closed', 'all'] as $filter)
                        <a href="{{ route('admin.support-tickets.index', array_filter(['status' => $filter, 'q' => $q])) }}"
                           @class(['btn btn-sm', 'btn-primary' => $status === $filter, 'btn-outline-primary' => $status !== $filter])>
                            {{ __('guide_area.support.admin.filter.'.$filter) }}
                            @if ($filter !== 'all')
                                <span class="badge bg-light text-dark ms-1">{{ (int) ($counts[$filter] ?? 0) }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>
                <form method="get" action="{{ route('admin.support-tickets.index') }}" class="d-flex gap-2">
                    <input type="hidden" name="status" value="{{ $status }}">
                    <input type="search" name="q" value="{{ $q }}" class="form-control form-control-sm" placeholder="{{ __('guide_area.support.admin.search') }}">
                    <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="fe fe-search" aria-hidden="true"></i></button>
                </form>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-hover mb-0">
                        <thead>
                        <tr>
                            <th>{{ __('guide_area.support.admin.th_ticket') }}</th>
                            <th>{{ __('guide_area.support.admin.th_user') }}</th>
                            <th>{{ __('guide_area.support.fields.topic') }}</th>
                            <th>{{ __('guide_area.support.admin.th_status') }}</th>
                            <th>{{ __('guide_area.support.admin.th_last') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse ($tickets as $ticket)
                            <tr>
                                <td>
                                    <a href="{{ route('admin.support-tickets.show', $ticket) }}" class="fw-semibold">{{ $ticket->subject }}</a><br>
                                    <small class="text-muted">{{ $ticket->number }} · {{ trans_choice('guide_area.support.admin.messages_count', $ticket->messages_count, ['count' => $ticket->messages_count]) }}</small>
                                </td>
                                <td>
                                    {{ trim(($ticket->user?->firstname ?? '').' '.($ticket->user?->lastname ?? '')) }}
                                    @if ($ticket->user?->is_guide) <span class="badge bg-info">{{ __('guide_area.support.admin.guide') }}</span> @endif
                                    <br><small class="text-muted">{{ $ticket->user?->email }}</small>
                                </td>
                                <td>{{ $ticket->topicLabel() }}</td>
                                <td>
                                    <span @class(['badge', 'bg-warning text-dark' => $ticket->status->value === 'open', 'bg-success' => $ticket->status->value === 'answered', 'bg-secondary' => $ticket->status->value === 'closed'])>{{ $ticket->status->label() }}</span>
                                </td>
                                <td>{{ ($ticket->last_message_at ?? $ticket->created_at)->timezone(config('app.timezone'))->format('d.m.Y H:i') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-4">{{ __('guide_area.support.admin.empty') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="mt-3">{{ $tickets->links() }}</div>
            </div>
        </div>
    </div>
</div>
@endsection
