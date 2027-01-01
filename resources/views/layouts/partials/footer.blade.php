@php
    $footerUser = auth()->user();
    $footerListOffer = ['url' => route('login'), 'modal' => false];
    if (config('guide_onboarding.new_onboarding_enabled')) {
        if ($footerUser) {
            $footerListOffer = ['url' => route('guide.onboarding'), 'modal' => false];
        } else {
            $footerListOffer = ['url' => '#', 'modal' => true];
        }
    }
    $footerTopLink = ['label' => __('homepage.footer_all_experiences'), 'url' => route('offers.index')];
    $footerGroups = [
        [
            'title' => __('homepage.footer_group_tours'),
            'items' => [
                ['label' => __('homepage.footer_by_country'), 'url' => route('guidings.countries')],
                ['label' => __('homepage.footer_by_fish'), 'url' => route('guidings.targets.index')],
                ['label' => __('homepage.footer_by_method'), 'url' => route('guidings.methods')],
                ['label' => __('guidings.voucher_landing.footer_link'), 'url' => route('guidings.voucher')],
            ],
        ],
        [
            'title' => __('homepage.footer_group_vacations'),
            'items' => [
                ['label' => __('homepage.offers_camps_title'), 'url' => route('vacations.camps.index')],
                ['label' => __('homepage.offers_trips_title'), 'url' => route('vacations.trips.index')],
                ['label' => __('homepage.footer_by_country'), 'url' => route('vacations.countries')],
            ],
        ],
        [
            // Cross-type hubs (destination/targets) target the highest-volume generic queries
            // ("angeln in spanien", "zander angeln") but had no internal link path — sitemap
            // presence alone doesn't give Google (or users) a way to discover them (see
            // CLAUDE.md's "SEO / catalog page conventions").
            'title' => __('homepage.footer_group_discover'),
            'items' => [
                ['label' => __('homepage.footer_destinations'), 'url' => route('destination')],
                ['label' => __('homepage.footer_target_species'), 'url' => route('targets.index')],
            ],
        ],
        [
            'title' => __('homepage.footer_group_providers'),
            'items' => [
                [
                    'label' => __('homepage.footer_list_offer'),
                    'url' => $footerListOffer['url'],
                    'modal' => $footerListOffer['modal'],
                ],
                ['label' => __('homepage.footer_become_partner'), 'url' => route('additional.partner')],
                ['label' => __('message.faq'), 'url' => route('law.faq')],
            ],
        ],
        [
            'title' => __('homepage.footer_group_about'),
            'items' => [
                ['label' => __('homepage.filter-magazine'), 'url' => route($blogPrefix.'.index')],
                ['label' => __('message.contact'), 'url' => route('additional.contact')],
                ['label' => __('guest_bookings.find.nav'), 'url' => route('guest-bookings.find')],
                ['label' => __('message.about-us'), 'url' => route('additional.about_us')],
                // Signed-in visitors only: for guests (and crawlers) /profile/settings is a
                // redirect to the login page, so every page linked a 2-hop URL.
                ...($footerUser ? [['label' => __('message.myaccount'), 'url' => route('profile.settings')]] : []),
                ['label' => __('message.for_agents'), 'url' => route('additional.for_agents')],
            ],
        ],
        [
            'title' => __('message.legal'),
            'items' => [
                ['label' => __('message.imprint'), 'url' => route('law.imprint')],
                ['label' => __('message.data-protection'), 'url' => route('law.data-protection')],
                ['label' => __('cookie.settings-link'), 'url' => route('law.cookie-settings')],
                ['label' => __('message.conditions'), 'url' => route('law.agb')],
                ['label' => __('message.notice-takedown'), 'url' => route('law.notice-and-takedown')],
            ],
        ],
    ];
@endphp
<footer class="site-footer cag-footer">
    <div class="site-footer__top">
        <div class="container">
            <div class="cag-footer__grid">
                <div class="cag-footer__brand footer-widget__column footer-widget__about">
                    <div class="footer-widget__about-logo">
                        <a href="{{ route('welcome') }}">
                            <img
                                src="{{ asset('assets/images/logo/CatchAGuide2_Logo_PNG.png') }}"
                                alt="{{ config('app.name') }}"
                                width="220"
                                height="52"
                            >
                        </a>
                    </div>
                    <p class="footer-widget__about-text">@lang('message.listHere')</p>
                    <ul class="footer-widget__about-contact list-unstyled cag-footer__contact cag-footer__contact--brand">
                        <li>
                            <div class="icon"><i class="fas fa-phone-square-alt" aria-hidden="true"></i></div>
                            <div class="text">
                                <a href="tel:+49{{ config('cag.contact_num') }}">+49 (0) {{ config('cag.contact_num') }}</a>
                            </div>
                        </li>
                        <li>
                            <div class="icon"><i class="fas fa-envelope" aria-hidden="true"></i></div>
                            <div class="text">
                                <a href="mailto:contact@catchaguide.com">contact@catchaguide.com</a>
                            </div>
                        </li>
                    </ul>
                </div>

                <nav class="cag-footer__accordion" data-cag-footer-accordion aria-label="{{ __('message.miscellaneous') }}">
                    <a class="cag-footer__top-link" href="{{ $footerTopLink['url'] }}">{{ $footerTopLink['label'] }}</a>
                    @foreach($footerGroups as $group)
                        <div class="cag-footer__group">
                            <button
                                type="button"
                                class="cag-footer__group-title"
                                id="cag-footer-tab-{{ $loop->index }}"
                                aria-expanded="false"
                                aria-controls="cag-footer-panel-{{ $loop->index }}"
                            >
                                <span>{{ $group['title'] }}</span>
                                <span class="cag-footer__group-caret" aria-hidden="true"></span>
                            </button>
                            <div
                                class="cag-footer__group-panel"
                                id="cag-footer-panel-{{ $loop->index }}"
                                role="region"
                                aria-labelledby="cag-footer-tab-{{ $loop->index }}"
                            >
                                <div class="cag-footer__group-panel-inner">
                                    <ul class="cag-footer__group-list list-unstyled">
                                        @foreach($group['items'] as $item)
                                            <li>
                                                <a
                                                    href="{{ $item['url'] }}"
                                                    @if(!empty($item['modal'])) data-bs-toggle="modal" data-bs-target="#guideApplicationModal" @endif
                                                >{{ $item['label'] }}</a>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </nav>

                <div class="cag-footer__contact cag-footer__contact--mobile">
                    <div class="cag-footer__contact-label">{{ __('homepage.footer_contact_label') }}</div>
                    <a href="tel:+49{{ config('cag.contact_num') }}">+49 (0) {{ config('cag.contact_num') }}</a>
                    <a href="mailto:contact@catchaguide.com">contact@catchaguide.com</a>
                </div>

                <div class="cag-footer__newsletter">
                    @include('layouts.partials.newsletterform')
                </div>
            </div>
        </div>
    </div>

    <div class="site-footer__bottom">
        <div class="container">
            <div class="cag-footer__bottom">
                <a href="#" data-target="html" class="scroll-to-target scroll-to-top cag-footer__scroll-top" aria-label="Back to top">
                    <span class="icon-right-arrow" aria-hidden="true"></span>
                </a>
                <form action="{{ route('language.switch') }}" method="POST" class="cag-footer__langs">
                    @csrf
                    <input type="hidden" name="redirect_url" value="{{ url()->current() }}">
                    @foreach(config('app.locales') as $locale)
                        <button
                            type="submit"
                            name="language"
                            value="{{ $locale }}"
                            class="cag-footer__lang{{ app()->getLocale() === $locale ? ' is-active' : '' }}"
                        >{{ strtoupper($locale) }}</button>
                    @endforeach
                </form>
                <div class="footer-widget__social">
                    <a href="https://www.facebook.com/CatchAGuide" target="_blank" rel="noopener noreferrer" aria-label="Facebook">
                        <i class="fab fa-facebook" aria-hidden="true"></i>
                    </a>
                    <a href="https://wa.me/+49{{ config('cag.contact_num') }}" target="_blank" rel="noopener noreferrer" aria-label="WhatsApp">
                        <i class="fab fa-whatsapp" aria-hidden="true"></i>
                    </a>
                    <a href="https://www.instagram.com/catchaguide_official/" target="_blank" rel="noopener noreferrer" aria-label="Instagram">
                        <i class="fab fa-instagram" aria-hidden="true"></i>
                    </a>
                </div>
                <p class="cag-footer__copy">
                    © {{ now()->year }} Catch A Guide
                </p>
            </div>
        </div>
    </div>
</footer>
<script>
(function () {
    var root = document.querySelector('[data-cag-footer-accordion]');
    if (!root) {
        return;
    }

    root.addEventListener('click', function (event) {
        var button = event.target.closest('.cag-footer__group-title');
        if (!button || !root.contains(button)) {
            return;
        }

        var group = button.closest('.cag-footer__group');
        if (!group) {
            return;
        }

        var willOpen = !group.classList.contains('is-open');
        root.querySelectorAll('.cag-footer__group.is-open').forEach(function (openGroup) {
            openGroup.classList.remove('is-open');
            var openButton = openGroup.querySelector('.cag-footer__group-title');
            if (openButton) {
                openButton.setAttribute('aria-expanded', 'false');
            }
        });

        if (willOpen) {
            group.classList.add('is-open');
            button.setAttribute('aria-expanded', 'true');
        }
    });
})();
</script>
