{{-- Employee sign-in: form on the left, a quiet product panel on the right (hidden on small screens). --}}
@extends('admin.auth.layouts.app')

@section('content')
    <div class="auth">
        <main class="auth__main">
            <a class="auth__logo" href="{{ url('/') }}">
                <img src="{{ asset('assets/images/logo/CatchAGuide_Logo_PNG.png') }}" alt="{{ config('app.name') }}" width="168" height="40">
            </a>

            <div class="auth__form-wrap">
                <h1 class="auth__title">{{ __('admin.auth.heading') }}</h1>
                <p class="auth__lead">{{ __('admin.auth.subtitle') }}</p>

                @if ($errors->any() || session('error'))
                    <div class="auth__alert" role="alert">
                        @foreach ($errors->all() as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                        @if (session('error'))
                            <div>{{ session('error') }}</div>
                        @endif
                    </div>
                @endif

                <form class="auth__form" method="POST" action="{{ route('admin.auth.login') }}" novalidate>
                    @csrf

                    <div class="auth__field">
                        <label class="auth__label" for="admin-email">{{ __('admin.auth.email_label') }}</label>
                        <input id="admin-email" class="auth__input @error('email') is-invalid @enderror" type="email" name="email"
                               value="{{ old('email') }}" placeholder="{{ __('admin.auth.email_placeholder') }}"
                               required autofocus autocomplete="username" @error('email') aria-invalid="true" @enderror>
                    </div>

                    <div class="auth__field">
                        <label class="auth__label" for="admin-password">{{ __('admin.auth.password_label') }}</label>
                        <div class="auth__password">
                            <input id="admin-password" class="auth__input @error('password') is-invalid @enderror" type="password" name="password"
                                   required autocomplete="current-password" @error('password') aria-invalid="true" @enderror>
                            <button type="button" class="auth__toggle" data-auth-toggle aria-controls="admin-password"
                                    data-show="{{ __('admin.auth.show_password') }}" data-hide="{{ __('admin.auth.hide_password') }}">{{ __('admin.auth.show_password') }}</button>
                        </div>
                    </div>

                    <label class="auth__remember">
                        <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
                        <span>{{ __('admin.auth.remember_me') }}</span>
                    </label>

                    <button type="submit" class="auth__submit">{{ __('admin.auth.login_button') }}</button>
                </form>

                <p class="auth__note">{{ __('admin.auth.session_note') }}</p>
            </div>

            <footer class="auth__footer">
                <span>© {{ now()->year }} {{ config('app.name') }}</span>
                <a href="{{ url('/') }}">{{ __('admin.auth.back_to_site') }}</a>
            </footer>
        </main>

        <aside class="auth__aside" aria-hidden="true">
            <div class="auth__aside-inner">
                <p class="auth__eyebrow">{{ __('admin.auth.aside_eyebrow') }}</p>
                <p class="auth__aside-title">{{ __('admin.auth.aside_title') }}</p>
                <ul class="auth__points">
                    <li>{{ __('admin.auth.aside_point_requests') }}</li>
                    <li>{{ __('admin.auth.aside_point_listings') }}</li>
                    <li>{{ __('admin.auth.aside_point_sites') }}</li>
                </ul>

                {{-- An abstract work list (no real data), to hint at the product without numbers. --}}
                <div class="auth__preview">
                    <div class="auth__preview-bar"><span></span><span></span><span></span></div>
                    @foreach (['tour', 'camp', 'trip', 'voucher'] as $kind)
                        <div class="auth__preview-row">
                            <span class="auth__chip auth__chip--{{ $kind }}"></span>
                            <span class="auth__line auth__line--long"></span>
                            <span class="auth__line"></span>
                        </div>
                    @endforeach
                </div>
            </div>
        </aside>
    </div>

    <script>
        document.querySelectorAll('[data-auth-toggle]').forEach(function (button) {
            button.addEventListener('click', function () {
                var input = document.getElementById(button.getAttribute('aria-controls'));
                var show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                button.textContent = show ? button.dataset.hide : button.dataset.show;
                button.setAttribute('aria-pressed', show ? 'true' : 'false');
            });
        });
    </script>
@endsection
