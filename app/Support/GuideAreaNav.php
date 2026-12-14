<?php

namespace App\Support;

use App\Models\User;
use App\Services\Guide\Area\GuideBookingService;
use App\Services\Guide\Area\GuideEarningsService;
use App\Services\Guide\Area\GuideOptimizationService;
use App\Services\Guide\Area\GuideReviewService;
use App\Services\Guide\Area\GuideVoucherService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;

/**
 * Sidebar of the Guide Area (/guide/*), same idea as SitePrimaryNav (spec 2.1). Badges: open
 * bookings (requests + voucher orders not yet paid and sent), open to-dos, NEW reviews, and a
 * dot when a commission invoice is overdue. My bookings and Account & security open the
 * customer pages of /profile/*, shown in this sidebar (CustomerAreaNav::forUser).
 */
class GuideAreaNav
{
    /**
     * @return array<int, array{section: ?string, items: array<int, array{key: string, label: string, url: string, icon: string, active: bool, badge: ?int, badge_tone: string, dot: bool, is_new: bool}>}>
     */
    public static function sections(?User $guide = null): array
    {
        $guide ??= auth('web')->user();
        $badges = $guide ? self::badges($guide) : [];

        $item = fn (string $key, string $icon, string $route, string|array|null $activePattern = null) => [
            'key' => $key,
            'label' => __('guide_area.nav.'.$key),
            'url' => Route::has($route) ? route($route) : '#',
            'icon' => $icon,
            'active' => request()->routeIs($activePattern ?? $route),
            'badge' => ($badges[$key] ?? 0) > 0 ? (int) $badges[$key] : null,
            'badge_tone' => $key === 'bookings' ? 'warning' : 'neutral',
            'dot' => $key === 'invoices' && ($badges['invoices_overdue'] ?? false),
            'is_new' => $key === 'booking_terms' && self::bookingTermsIsNew(),
        ];

        return [
            ['section' => null, 'items' => [
                $item('overview', 'fa-home', 'guide.area.overview'),
                $item('bookings', 'fa-inbox', 'guide.area.bookings'),
                $item('todos', 'fa-tasks', 'guide.area.todos'),
                $item('calendar', 'fa-calendar', 'guide.area.calendar'),
            ]],
            ['section' => __('guide_area.nav.section_offers'), 'items' => [
                // Create / edit tour still live at /profile/newguiding and edit_newguiding.
                $item('tours', 'fa-fish', 'guide.area.tours', ['guide.area.tours', 'profile.newguiding', 'guidings.edit_newguiding']),
                // Terms apply to all offers of the guide, so directly below My fishing tours (Trello #1024).
                $item('booking_terms', 'fa-file-contract', 'guide.area.booking-terms'),
                $item('vouchers', 'fa-ticket-alt', 'guide.area.vouchers.settings'),
                $item('reviews', 'fa-star', 'guide.area.reviews'),
            ]],
            ['section' => __('guide_area.nav.section_account'), 'items' => [
                ...(config('guide_area.features.invoices') ? [$item('invoices', 'fa-file-invoice', 'guide.area.invoices', 'guide.area.invoices*')] : []),
                $item('profile', 'fa-user', 'guide.area.profile'),
                // The guide's own bookings as a guest (customer page, same design).
                $item('my_bookings', 'fa-suitcase-rolling', 'profile.my-bookings'),
                $item('favourites', 'fa-heart', 'profile.favoriteguides'),
                $item('account', 'fa-lock', 'profile.settings', ['profile.settings', 'profile.password']),
            ]],
        ];
    }

    /** "NEW" next to Booking terms for the first weeks after launch (config booking_terms.nav_new_until). */
    private static function bookingTermsIsNew(): bool
    {
        $until = (string) config('booking_terms.nav_new_until', '');

        return $until !== '' && now()->lt(Carbon::parse($until)->endOfDay());
    }

    /**
     * Badge counts, also sent to the open page after an action (event guide-area-badges) so the
     * sidebar updates without a reload (spec 2.1).
     *
     * @return array{bookings: int, todos: int, reviews: int, invoices_overdue: bool}
     */
    public static function badges(User $guide): array
    {
        return [
            'bookings' => app(GuideBookingService::class)->openCount($guide) + app(GuideVoucherService::class)->counts($guide)[GuideVoucherService::FILTER_TODO],
            'todos' => app(GuideOptimizationService::class)->evaluate($guide)['open'],
            'reviews' => app(GuideReviewService::class)->unseenCount($guide),
            'invoices_overdue' => config('guide_area.features.invoices') && app(GuideEarningsService::class)->hasOverdue($guide),
        ];
    }
}
