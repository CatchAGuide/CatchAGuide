<?php

namespace App\Support;

use App\Repositories\Vacation\VacationDestinationRepository;
use Illuminate\Http\Request;

final class SitePrimaryNav
{
    /**
     * Desktop header links (catalog sections only).
     *
     * @return list<array{key: string, label: string, url: string, active: bool}>
     */
    public static function links(?Request $request = null): array
    {
        $section = static::activeSection($request);

        return [
            [
                'key' => 'offers',
                'label' => __('offers.nav_label'),
                'url' => route('offers.index'),
                'active' => $section === 'offers',
            ],
            [
                'key' => 'tours',
                'label' => __('homepage.filter-fishing-near-me'),
                'url' => route('guidings.landing'),
                'active' => $section === 'tours',
            ],
            [
                'key' => 'vacations',
                'label' => __('homepage.header-vacations'),
                'url' => route('vacations.index'),
                'active' => $section === 'vacations',
            ],
        ];
    }

    /**
     * Burger / mobile browse links: desktop catalog plus Destinations.
     *
     * @return list<array{key: string, label: string, url: string, active: bool, icon: string}>
     */
    public static function browseLinks(?Request $request = null): array
    {
        $section = static::activeSection($request);
        $links = static::links($request);
        $links[] = [
            'key' => 'destinations',
            'label' => __('homepage.footer_destinations'),
            'url' => route('destination'),
            'active' => $section === 'destinations',
        ];

        foreach ($links as $index => $link) {
            $links[$index]['icon'] = static::iconFor($link['key']);
        }

        return $links;
    }

    /**
     * Fixed mobile bottom bar: home, catalog links, and login/profile. Destinations
     * stays in the burger menu (browseLinks()) but is left out of this tab bar.
     *
     * @return list<array{key: string, label: string, url: string, active: bool, icon: string, opens_login: bool}>
     */
    public static function bottomNavLinks(?Request $request = null): array
    {
        $request ??= request();
        $links = [];

        $links[] = [
            'key' => 'home',
            'label' => __('homepage.header-home'),
            'url' => route('welcome'),
            'active' => static::isHomepage($request),
            'icon' => static::iconFor('home'),
            'opens_login' => false,
        ];

        foreach (static::browseLinks($request) as $link) {
            if ($link['key'] === 'destinations') {
                continue;
            }

            $link['opens_login'] = false;
            $links[] = $link;
        }

        $authenticated = auth()->check();
        $links[] = [
            'key' => 'account',
            'label' => $authenticated ? __('homepage.header-profile') : __('homepage.header-login'),
            'url' => $authenticated ? route('profile.index') : '#',
            'active' => $authenticated && $request->routeIs('profile.*'),
            'icon' => static::iconFor('account'),
            'opens_login' => ! $authenticated,
        ];

        return $links;
    }

    public static function activeSection(?Request $request = null): ?string
    {
        $request ??= request();

        if ($request->routeIs('guidings.*') || $request->is('guidings*')) {
            return 'tours';
        }

        if (
            $request->routeIs('vacations.*', 'trips.show', 'trips.index', 'trips.category')
            || $request->is('vacations*', 'trips*', 'vacations-v2*')
        ) {
            return 'vacations';
        }

        if ($request->routeIs('offers.*') || $request->is('offers*')) {
            return 'offers';
        }

        if ($request->routeIs('destination', 'destination.*') || $request->is('destination*')) {
            return 'destinations';
        }

        return null;
    }

    /**
     * Catalog / homepage pages render site-nav inside a hero shell.
     * Layouts must not add a second solid header on these routes.
     */
    public static function usesOverlayHeader(?Request $request = null): bool
    {
        $request ??= request();

        if (static::isHomepage($request)) {
            return true;
        }

        return $request->routeIs(
            'offers.*',
            'vacations.index',
            'vacations.country',
            'vacations.all-offers',
            'vacations.trips.index',
            'vacations.camps.index',
            'vacations.trips.show',
            'vacations.camps.show',
            'vacations.show',
            'vacations.v2',
            'vacations.targets',
            'vacations.targets.index',
            'destination',
            'destination.country',
            'targets.index',
            'targets.show',
            'vacations.countries',
            'vacations.trips.countries',
            'vacations.camps.countries',
            'vacations.trips.targets',
            'vacations.camps.targets',
            'guidings.landing',
            'guidings.voucher',
            'guidings.voucher.thank-you',
            'guidings.index',
            'guidings.destination',
            'guidings.countries',
            'guidings.methods',
            'guidings.methods.show',
            'guidings.targets',
            'guidings.targets.index',
            'guidings.show',
            'trips.show',
            'category.types',
            'category.targets',
            'additional.partner',
        );
    }

    public static function isHomepage(?Request $request = null): bool
    {
        $request ??= request();

        return $request->routeIs('welcome') || $request->is('/');
    }

    /**
     * Solid header in the layout (every public page that does not own an overlay nav).
     */
    public static function usesLayoutNav(?Request $request = null): bool
    {
        return ! static::usesOverlayHeader($request);
    }

    /**
     * Mobile catalog bar on public pages. Product detail and checkout stay clear.
     */
    public static function usesLayoutBottomNav(?Request $request = null): bool
    {
        $request ??= request();

        return ! static::isCheckoutPage($request) && ! static::isProductDetailPage($request);
    }

    public static function isCheckoutPage(?Request $request = null): bool
    {
        $request ??= request();

        // The customer reschedule page and the guide's reject form share the checkout design.
        return $request->routeIs(
            'checkout', 'checkout.*',
            'booking.reschedule', 'booking.reschedule.*',
            'booking.reject', 'booking.rejectsuccess',
        ) || $request->is('checkout*', 'booking/reschedule*', 'booking-reject/*', 'reject/success');
    }

    public static function isProductDetailPage(?Request $request = null): bool
    {
        $request ??= request();

        if ($request->routeIs(
            'guidings.show',
            'guidings.show.legacy',
            'trips.show',
            'vacations.v2',
            'vacations.show',
        )) {
            return true;
        }

        if (! $request->routeIs('vacations.trips.show', 'vacations.camps.show')) {
            return false;
        }

        $slug = strtolower((string) $request->route('slug'));
        if ($slug === '') {
            return true;
        }

        $pillar = $request->routeIs('vacations.camps.show') ? 'camps' : 'trips';

        return ! app(VacationDestinationRepository::class)->isKnownCountrySlug($slug, $pillar);
    }

    /**
     * Inner pages keep a slate title/search band under the overlay nav
     * (the old dark header). Checkout stays a solid bar only.
     */
    public static function usesLayoutPageHeader(?Request $request = null): bool
    {
        $request ??= request();

        return static::usesLayoutNav($request)
            && ! static::isCheckoutPage($request);
    }

    /** Customer pages of /profile/* that use the Guide Area design (ProfileController). */
    public const CUSTOMER_AREA_ROUTES = ['profile.index', 'profile.bookings', 'profile.my-bookings', 'profile.favoriteguides', 'profile.settings', 'profile.password'];

    /**
     * The catalog search band under the page header. The Guide Area and the customer pages in
     * its design are work tools, so they have none.
     */
    public static function usesPageHeaderSearch(?Request $request = null): bool
    {
        $request ??= request();

        // The guest booking pages (one booking, "Find my booking") aren't a place to search from.
        // Support tickets always use the Guide Area design.
        if ($request->routeIs('guide.area.*', 'guest-booking.*', 'guest-bookings.*', 'profile.support', 'profile.support.show')) {
            return false;
        }

        // Become a guide inside the customer area (signed in); visitors get the public page with search.
        if ($request->routeIs('guide.onboarding') && $request->user('web')) {
            return false;
        }

        // Create / edit tour in the Guide Area shell (same work-tool pages as /guide/*).
        if ($request->routeIs('profile.newguiding', 'guidings.edit_newguiding') && $request->user('web')?->usesGuideArea()) {
            return false;
        }

        return ! ($request->routeIs(self::CUSTOMER_AREA_ROUTES) && $request->user('web')?->usesCustomerArea());
    }

    private static function iconFor(string $key): string
    {
        return match ($key) {
            'home' => 'fas fa-home',
            'offers' => 'fas fa-th-large',
            'tours' => 'fas fa-ship',
            'vacations' => 'fas fa-suitcase-rolling',
            'destinations' => 'fas fa-map-marker-alt',
            'account' => 'far fa-user',
            default => 'far fa-circle',
        };
    }
}
