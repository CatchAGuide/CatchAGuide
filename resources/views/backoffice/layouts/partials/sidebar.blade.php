<nav class="bo-nav" id="bo-nav" aria-label="{{ __('admin.backoffice.main_navigation') }}">
    <a class="bo-nav__brand" href="{{ route('backoffice.index') }}">
        <span class="bo-nav__mark" aria-hidden="true">C</span>
        <span class="bo-nav__wordmark">CATCH A GUIDE</span>
    </a>

    @foreach($backofficeMenu as $group)
        @if($group['label'])
            <div class="bo-nav__section">{{ __('admin.backoffice.menu.group_'.$group['label']) }}</div>
        @endif

        @foreach($group['items'] as $item)
            @if($item['children'] !== [])
                <details class="bo-nav__group" data-bo-collapse @if($item['active']) open @endif>
                    <summary class="bo-nav__item bo-nav__item--parent {{ $item['active'] ? 'is-current-group' : '' }}">
                        <x-backoffice.icon :name="$item['icon']" />
                        <span class="bo-nav__label" title="{{ $item['label'] }}">{{ $item['label'] }}</span>
                        @if($item['isNew'])
                            <span class="bo-nav__new">{{ __('admin.backoffice.new') }}</span>
                        @endif
                        <span class="bo-nav__caret" aria-hidden="true"></span>
                    </summary>
                    <div class="bo-nav__children">
                        @foreach($item['children'] as $child)
                            <a href="{{ $child['url'] }}" class="bo-nav__item bo-nav__item--child {{ $child['active'] ? 'is-active' : '' }}" @if($child['active']) aria-current="page" @endif>
                                <span class="bo-nav__dot" aria-hidden="true"></span>
                                <span class="bo-nav__label" title="{{ $child['label'] }}">{{ $child['label'] }}</span>
                                @if($child['badge'])
                                    <span class="bo-nav__badge">{{ $child['badge'] }}</span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                </details>
            @else
                <a href="{{ $item['url'] }}" class="bo-nav__item {{ $item['active'] ? 'is-active' : '' }}" @if($item['active']) aria-current="page" @endif>
                    <x-backoffice.icon :name="$item['icon']" />
                    <span class="bo-nav__label" title="{{ $item['label'] }}">{{ $item['label'] }}</span>
                    @if($item['badge'])
                        <span class="bo-nav__badge">{{ $item['badge'] }}</span>
                    @endif
                </a>
            @endif
        @endforeach
    @endforeach
</nav>
<div class="bo-nav-backdrop" data-bo-nav-toggle aria-hidden="true"></div>
