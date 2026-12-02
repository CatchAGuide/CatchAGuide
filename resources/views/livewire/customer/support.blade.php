<div class="ga-page ga-support">
    <header class="ga-page__header">
        <div>
            <h1 class="ga-page__title">{{ __('guide_area.support.title') }}</h1>
            <p class="ga-page__subtitle">{{ __('guide_area.support.subtitle') }}</p>
        </div>
        @if (! $composing)
            <button type="button" class="ga-btn ga-btn--dark" wire:click="compose">
                <i class="fas fa-plus" aria-hidden="true"></i> {{ __('guide_area.support.new_ticket') }}
            </button>
        @endif
    </header>

    @if ($composing)
        <form class="ga-card ga-support__form" wire:submit="submit">
            <h2 class="ga-card__title">{{ __('guide_area.support.new_ticket') }}</h2>
            <p class="ga-card__subtitle">{{ __('guide_area.support.new_intro') }}</p>

            <div class="ga-grid-2">
                <div class="ga-field">
                    <label class="ga-label" for="ga-sup-topic">{{ __('guide_area.support.fields.topic') }} <span class="ga-required" aria-hidden="true">*</span></label>
                    <select id="ga-sup-topic" class="ga-input" wire:model="topic" required>
                        <option value="">{{ __('guide_area.support.choose_topic') }}</option>
                        @foreach ($topics as $key)
                            <option value="{{ $key }}">{{ __('guide_area.support.topics.'.$key) }}</option>
                        @endforeach
                    </select>
                    @error('topic') <p class="ga-error">{{ $message }}</p> @enderror
                </div>
                <div class="ga-field">
                    <label class="ga-label" for="ga-sup-subject">{{ __('guide_area.support.fields.subject') }} <span class="ga-required" aria-hidden="true">*</span></label>
                    <input id="ga-sup-subject" type="text" class="ga-input" wire:model="subject" maxlength="150" required
                           placeholder="{{ __('guide_area.support.subject_placeholder') }}">
                    @error('subject') <p class="ga-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="ga-field">
                <label class="ga-label" for="ga-sup-body">{{ __('guide_area.support.fields.message') }} <span class="ga-required" aria-hidden="true">*</span></label>
                <textarea id="ga-sup-body" class="ga-input" rows="6" wire:model="body" maxlength="5000" required
                          placeholder="{{ __('guide_area.support.message_placeholder') }}"></textarea>
                @error('body') <p class="ga-error">{{ $message }}</p> @enderror
            </div>

            @include('livewire.customer.partials.support-files', ['inputId' => 'ga-sup-files'])

            <div class="ga-inline-form__actions">
                <button type="submit" class="ga-btn ga-btn--dark" wire:loading.attr="disabled" wire:target="submit,files">
                    {{ __('guide_area.support.send') }}
                </button>
                @if ($tickets->total() > 0)
                    <button type="button" class="ga-btn ga-btn--ghost" wire:click="cancel">{{ __('guide_area.common.cancel') }}</button>
                @endif
            </div>
        </form>
    @endif

    @if ($tickets->total() > 0)
        <section class="ga-card ga-support__list" aria-labelledby="ga-sup-list-title">
            <h2 class="ga-card__title" id="ga-sup-list-title">{{ __('guide_area.support.your_tickets') }}</h2>
            <ul class="ga-support__tickets">
                @foreach ($tickets as $ticket)
                    <li wire:key="ticket-{{ $ticket->id }}">
                        <a href="{{ route('profile.support.show', $ticket) }}" class="ga-support__ticket">
                            <span class="ga-support__ticket-main">
                                <span class="ga-support__ticket-subject">{{ $ticket->subject }}</span>
                                <span class="ga-muted">{{ $ticket->number }} · {{ $ticket->topicLabel() }} · {{ ($ticket->last_message_at ?? $ticket->created_at)->locale(app()->getLocale())->diffForHumans() }}</span>
                            </span>
                            <span class="ga-status ga-status--{{ $ticket->status->tone() }}">{{ $ticket->status->label() }}</span>
                            <i class="fas fa-chevron-right ga-muted" aria-hidden="true"></i>
                        </a>
                    </li>
                @endforeach
            </ul>
            {{ $tickets->links('livewire.guide.partials.pager') }}
        </section>
    @endif
</div>
