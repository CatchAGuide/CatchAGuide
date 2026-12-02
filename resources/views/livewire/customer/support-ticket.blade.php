<div class="ga-page ga-support">
    <a href="{{ route('profile.support') }}" class="ga-back">
        <i class="fas fa-arrow-left" aria-hidden="true"></i> {{ __('guide_area.support.back') }}
    </a>

    <header class="ga-page__header">
        <div>
            <p class="ga-eyebrow">{{ $ticket->number }} · {{ $ticket->topicLabel() }}</p>
            <h1 class="ga-page__title">{{ $ticket->subject }}</h1>
        </div>
        <span class="ga-status ga-status--{{ $ticket->status->tone() }}">{{ $ticket->status->label() }}</span>
    </header>

    @if (session('support_created'))
        <div class="ga-note ga-note--success" role="status">
            {{ __('guide_area.support.created', ['number' => session('support_created')]) }}
        </div>
    @endif

    <ol class="ga-support__thread">
        @foreach ($ticket->messages as $entry)
            <li @class(['ga-support__msg', 'ga-support__msg--staff' => $entry->fromStaff()]) wire:key="msg-{{ $entry->id }}">
                <div class="ga-support__msg-head">
                    <strong>{{ $entry->fromStaff() ? __('guide_area.support.from_staff') : __('guide_area.support.from_you') }}</strong>
                    <time class="ga-muted" datetime="{{ $entry->created_at->toIso8601String() }}">{{ $entry->created_at->timezone(config('app.timezone'))->format('d.m.Y H:i') }}</time>
                </div>
                <div class="ga-support__msg-body">{{ $entry->body }}</div>
                @if ($entry->attachments->isNotEmpty())
                    <ul class="ga-support__files">
                        @foreach ($entry->attachments as $file)
                            <li>
                                <i class="fas fa-paperclip" aria-hidden="true"></i>
                                <a href="{{ route('profile.support.file', $file) }}" class="ga-support__file-name">{{ $file->original_name }}</a>
                                <span class="ga-muted">{{ $file->sizeLabel() }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </li>
        @endforeach
    </ol>

    <form class="ga-card ga-support__form" wire:submit="reply">
        <h2 class="ga-card__title">{{ $ticket->isClosed() ? __('guide_area.support.reopen_title') : __('guide_area.support.reply_title') }}</h2>
        @if ($ticket->isClosed())
            <p class="ga-card__subtitle">{{ __('guide_area.support.closed_hint') }}</p>
        @endif

        <div class="ga-field">
            <label class="ga-label" for="ga-sup-reply">{{ __('guide_area.support.fields.message') }}</label>
            <textarea id="ga-sup-reply" class="ga-input" rows="5" wire:model="body" maxlength="5000" required></textarea>
            @error('body') <p class="ga-error">{{ $message }}</p> @enderror
        </div>

        @include('livewire.customer.partials.support-files', ['inputId' => 'ga-sup-reply-files'])

        <div class="ga-inline-form__actions">
            <button type="submit" class="ga-btn ga-btn--dark" wire:loading.attr="disabled" wire:target="reply,files">
                {{ __('guide_area.support.send_reply') }}
            </button>
            @unless ($ticket->isClosed())
                <button type="button" class="ga-btn ga-btn--ghost" wire:click="close" wire:confirm="{{ __('guide_area.support.close_confirm') }}">
                    {{ __('guide_area.support.close') }}
                </button>
            @endunless
        </div>
    </form>
</div>
