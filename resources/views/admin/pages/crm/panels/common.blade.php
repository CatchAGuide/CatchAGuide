{{-- Facts every product panel shows: listing, commission (D21), terms consent (D41). --}}
<dl class="row small mb-0 mt-3 border-top pt-2">
    @if($panel['listing'])
        <dt class="col-sm-4">{{ __('crm.panel.listing') }}</dt>
        <dd class="col-sm-8">@if($panel['listing']['url'])<a href="{{ $panel['listing']['url'] }}" target="_blank" rel="noopener">{{ $panel['listing']['title'] }}</a>@else{{ $panel['listing']['title'] }}@endif</dd>
    @endif
    @if($panel['commission'])
        <dt class="col-sm-4">{{ __('crm.panel.commission') }}</dt><dd class="col-sm-8">{{ $panel['commission'] }}</dd>
    @endif
    @if($case->product_type->value !== 'contact')
        <dt class="col-sm-4">{{ __('crm.panel.terms') }}</dt>
        <dd class="col-sm-8">
            @if($panel['consent'])
                {{ __('crm.panel.terms_accepted', ['date' => $panel['consent']->accepted_at->format('d.m.Y H:i'), 'version' => $panel['consent']->terms_version ?? '–']) }}
            @else
                {{ __('crm.panel.terms_none') }}
            @endif
        </dd>
    @endif
</dl>
