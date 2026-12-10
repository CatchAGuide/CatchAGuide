@extends('admin.layouts.app')

@section('title', $ticket->number.' · '.$ticket->subject)

@section('content')
<div class="side-app">
    <div class="main-container container-fluid">
        <div class="page-header">
            <div>
                <a href="{{ route('admin.support-tickets.index') }}" class="text-muted small"><i class="fe fe-arrow-left" aria-hidden="true"></i> {{ __('guide_area.support.admin.title') }}</a>
                <h1 class="page-title mt-1">{{ $ticket->subject }}</h1>
                <div class="text-muted small">{{ $ticket->number }} · {{ $ticket->topicLabel() }} · {{ __('guide_area.support.admin.language') }}: {{ strtoupper((string) $ticket->language) }}</div>
                @if ($ticket->reopenedFrom)
                    <div class="small mt-1">{{ __('guide_area.support.admin.follow_up_of') }} <a href="{{ route('admin.support-tickets.show', $ticket->reopenedFrom->id) }}">{{ $ticket->reopenedFrom->number }}</a></div>
                @endif
                @if ($ticket->followUp)
                    <div class="small mt-1">{{ __('guide_area.support.admin.reopened_as') }} <a href="{{ route('admin.support-tickets.show', $ticket->followUp->id) }}">{{ $ticket->followUp->number }}</a></div>
                @endif
            </div>
            <div class="d-flex gap-2 align-items-center">
                <span @class(['badge fs-6', 'bg-warning text-dark' => $ticket->status->value === 'open', 'bg-success' => $ticket->status->value === 'answered', 'bg-secondary' => $ticket->status->value === 'closed'])>{{ $ticket->status->label() }}</span>
                @if ($ticket->isClosed() && ! $ticket->followUp)
                    <form method="post" action="{{ route('admin.support-tickets.reopen', $ticket) }}">@csrf
                        <button type="submit" class="btn btn-sm btn-outline-primary">{{ __('guide_area.support.admin.reopen') }}</button>
                    </form>
                @elseif (! $ticket->isClosed())
                    <form method="post" action="{{ route('admin.support-tickets.close', $ticket) }}">@csrf
                        <button type="submit" class="btn btn-sm btn-outline-secondary">{{ __('guide_area.support.admin.close') }}</button>
                    </form>
                @endif
            </div>
        </div>

        @if (session('message'))
            <div class="alert alert-success">{{ session('message') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
        @endif

        <div class="row">
            <div class="col-lg-8">
                @foreach ($ticket->messages as $entry)
                    <div @class(['card mb-3', 'border-primary' => $entry->fromStaff()])>
                        <div class="card-header d-flex justify-content-between py-2">
                            <strong>
                                @if ($entry->fromStaff())
                                    <i class="fe fe-headphones" aria-hidden="true"></i> {{ $entry->employee?->name ?? __('guide_area.support.from_staff') }}
                                @else
                                    <i class="fe fe-user" aria-hidden="true"></i> {{ trim(($ticket->user?->firstname ?? '').' '.($ticket->user?->lastname ?? '')) }}
                                @endif
                            </strong>
                            <small class="text-muted">{{ $entry->created_at->timezone(config('app.timezone'))->format('d.m.Y H:i') }}</small>
                        </div>
                        <div class="card-body">
                            <div style="white-space: pre-line;">{{ $entry->body }}</div>
                            @if ($entry->attachments->isNotEmpty())
                                <ul class="list-unstyled mt-3 mb-0">
                                    @foreach ($entry->attachments as $file)
                                        <li><i class="fe fe-paperclip" aria-hidden="true"></i>
                                            <a href="{{ route('admin.support-tickets.file', $file) }}">{{ $file->original_name }}</a>
                                            <small class="text-muted">{{ $file->sizeLabel() }}</small>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    </div>
                @endforeach

                @if ($ticket->isClosed())
                    <div class="alert alert-secondary">{{ __('guide_area.support.admin.closed_hint') }}</div>
                @else
                <div class="card">
                    <div class="card-header"><h3 class="card-title">{{ __('guide_area.support.admin.reply_title') }}</h3></div>
                    <div class="card-body">
                        <form method="post" action="{{ route('admin.support-tickets.reply', $ticket) }}" enctype="multipart/form-data">
                            @csrf
                            <div class="mb-3">
                                <textarea name="body" rows="7" class="form-control" required maxlength="10000" placeholder="{{ __('guide_area.support.admin.reply_placeholder', ['language' => strtoupper((string) $ticket->language)]) }}">{{ old('body') }}</textarea>
                            </div>
                            <div class="mb-3">
                                <input type="file" name="files[]" multiple class="form-control" accept="{{ collect(config('guide_area.support.mimes'))->map(fn ($m) => '.'.$m)->join(',') }}">
                                <small class="text-muted">{{ __('guide_area.support.files_help', ['count' => config('guide_area.support.max_files'), 'mb' => (int) round(config('guide_area.support.max_kb') / 1024)]) }}</small>
                            </div>
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" name="close" value="1" id="sup-close">
                                <label class="form-check-label" for="sup-close">{{ __('guide_area.support.admin.reply_and_close') }}</label>
                            </div>
                            <button type="submit" class="btn btn-primary">{{ __('guide_area.support.admin.send_reply') }}</button>
                            <small class="text-muted ms-2">{{ __('guide_area.support.admin.reply_mail_hint') }}</small>
                        </form>
                    </div>
                </div>
                @endif
            </div>
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header"><h3 class="card-title">{{ __('guide_area.support.admin.th_user') }}</h3></div>
                    <div class="card-body">
                        <p class="mb-1 fw-semibold">{{ trim(($ticket->user?->firstname ?? '').' '.($ticket->user?->lastname ?? '')) }}
                            @if ($ticket->user?->is_guide) <span class="badge bg-info">{{ __('guide_area.support.admin.guide') }}</span> @endif
                        </p>
                        <p class="mb-1"><a href="mailto:{{ $ticket->user?->email }}">{{ $ticket->user?->email }}</a></p>
                        @if ($ticket->user?->phone)
                            <p class="mb-1">{{ $ticket->user->phone_country_code }} {{ $ticket->user->phone }}</p>
                        @endif
                        <p class="text-muted small mb-0">{{ __('guide_area.support.admin.opened_on', ['date' => $ticket->created_at->timezone(config('app.timezone'))->format('d.m.Y H:i')]) }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
