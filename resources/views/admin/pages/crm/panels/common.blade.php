{{-- Facts every product panel shows: listing, commission (D21), terms consent (D41). --}}
@if($panel['listing'] || $panel['commission'] || $case->product_type->value !== 'contact')
    <dl class="bo-facts bo-facts--divided">
        @if($panel['listing'])
            <div class="bo-facts__wide">
                <dt>{{ __('crm.panel.listing') }}</dt>
                <dd class="bo-strong">@if($panel['listing']['url'])<a href="{{ $panel['listing']['url'] }}" target="_blank" rel="noopener">{{ $panel['listing']['title'] }}</a>@else{{ $panel['listing']['title'] }}@endif</dd>
            </div>
        @endif
        @if($panel['commission'])
            <div><dt>{{ __('crm.panel.commission') }}</dt><dd>{{ $panel['commission'] }}</dd></div>
        @endif
        @if($case->product_type->value !== 'contact')
            <div class="bo-facts__wide">
                <dt>{{ __('crm.panel.terms') }}</dt>
                <dd>
                    @if($panel['consent'])
                        <span class="bo-ok">✓</span> {{ __('crm.panel.terms_accepted', ['date' => $panel['consent']->accepted_at->format('d.m.Y H:i'), 'version' => $panel['consent']->terms_version ?? '–']) }}
                    @else
                        <span class="bo-muted">{{ __('crm.panel.terms_none') }}</span>
                    @endif
                </dd>
            </div>
        @endif
    </dl>
@endif
