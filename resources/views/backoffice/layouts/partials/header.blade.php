@use('App\Support\Backoffice\AdminShell')
@use('Illuminate\Support\Str')
<header class="bo-header">
    <div class="bo-header__left">
        <button type="button" class="bo-header__menu" data-bo-nav-toggle aria-controls="bo-nav" aria-expanded="false" aria-label="{{ __('admin.backoffice.open_menu') }}">
            <x-backoffice.icon name="menu" />
        </button>
        <nav class="bo-crumbs" aria-label="{{ __('admin.backoffice.breadcrumb') }}">
            <span class="bo-crumbs__brand">CATCH A GUIDE</span>
            @foreach($backofficeTrail as $crumb)
                <span class="bo-crumbs__sep" aria-hidden="true">/</span>
                <span @if($loop->last) class="bo-crumbs__current" aria-current="page" @endif>{{ $crumb }}</span>
            @endforeach
        </nav>
    </div>

    <div class="bo-header__right">
        <div class="dropdown">
            <button type="button" class="bo-header__icon" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ __('admin.backoffice.notifications') }}">
                <x-backoffice.icon name="bell" />
                @if($adminNotificationCount > 0)
                    <span class="bo-header__dot">{{ $adminNotificationCount > 9 ? '9+' : $adminNotificationCount }}</span>
                @endif
            </button>
            <div class="dropdown-menu dropdown-menu-end bo-menu bo-menu--wide">
                <div class="bo-menu__title">{{ __('admin.backoffice.notifications') }}</div>
                @forelse($adminNotifications as $notification)
                    <a href="{{ $notification->link ?? '#' }}" class="bo-menu__item bo-menu__item--stacked">
                        <span class="bo-menu__strong">{{ $notification->title }}</span>
                        @if($notification->body)
                            <span class="bo-menu__muted">{{ Str::limit($notification->body, 80) }}</span>
                        @endif
                        <span class="bo-menu__muted">{{ $notification->created_at?->diffForHumans() }}</span>
                    </a>
                @empty
                    <div class="bo-menu__empty">{{ __('admin.backoffice.no_notifications') }}</div>
                @endforelse
            </div>
        </div>

        <form action="{{ route('language.switch') }}" method="POST" class="bo-lang">
            @csrf
            @foreach (config('app.locales') as $locale)
                <button type="submit" name="language" value="{{ $locale }}" class="bo-lang__option {{ app()->getLocale() === $locale ? 'is-active' : '' }}" @if(app()->getLocale() === $locale) aria-current="true" @endif>{{ strtoupper($locale) }}</button>
            @endforeach
        </form>

        <div class="dropdown">
            <button type="button" class="bo-header__user" data-bs-toggle="dropdown" aria-expanded="false">
                <span class="bo-avatar" aria-hidden="true">{{ mb_substr($backofficeUser->name ?? 'A', 0, 1) }}</span>
                <span class="bo-header__name">{{ $backofficeUser->name ?? __('admin.backoffice.admin') }}</span>
            </button>
            <div class="dropdown-menu dropdown-menu-end bo-menu">
                <a class="bo-menu__item" href="{{ AdminShell::legacyRoute('admin.index') }}">{{ __('admin.backoffice.switch_to_old') }}</a>
                <a class="bo-menu__item" href="{{ route('welcome') }}" target="_blank" rel="noopener">{{ __('admin.backoffice.view_site') }}</a>
                <form method="POST" action="{{ route('admin.auth.logout') }}">
                    @csrf
                    <button type="submit" class="bo-menu__item">{{ __('admin.backoffice.logout') }}</button>
                </form>
            </div>
        </div>
    </div>
</header>
