<?php

namespace App\Support\Backoffice;

use App\Enums\LegalPage;
use App\Models\Employee;
use App\Services\Admin\ListingAttributeRegistry;
use App\Services\Crm\TodayQuery;
use Illuminate\Support\Facades\Cache;

/**
 * The backoffice sidebar. Groups follow the CRM mockup's navigation (Sales, Operations, Catalog,
 * Communications, Team); modules the mockup does not show (content, SEO pages, settings) get
 * groups of their own in the same design. Every page of the old admin sidebar is here.
 *
 * Route names and active patterns are shell-relative ("bookings.index" = backoffice.bookings.index).
 */
final class BackofficeMenu
{
    private const TODAY_BADGE_SECONDS = 60;

    /**
     * @return list<array{label: ?string, items: list<array<string, mixed>>}>
     */
    public function groups(?Employee $employee): array
    {
        $groups = [
            ['label' => null, 'items' => [
                $this->item('dashboard', 'home', 'index', ['index']),
            ]],
            ['label' => null, 'items' => [
                $this->sales($employee),
            ]],
            ['label' => 'operations', 'items' => [
                $this->item('customers', 'users', 'customers.index', ['customers.*', 'customersdelete']),
                $this->parent('guides', 'anchor', [
                    $this->item('guides_all', null, 'guides.index', ['guides.*']),
                    $this->item('guide_requests', null, 'guide-requests.index', ['guide-requests.*']),
                    $this->item('guide_certificates', null, 'guide-certificates.index', ['guide-certificates.*']),
                    $this->item('guide_billing', null, 'guide-billing.index', ['guide-billing.*']),
                    $this->item('guide_analytics', null, 'guide-analytics.index', ['guide-analytics.*']),
                ]),
                $this->parent('bookings', 'calendar', [
                    $this->item('bookings_tours', null, 'bookings.index', ['bookings.*', 'guest-booking-links.*']),
                    $this->item('bookings_camps', null, 'camp-vacation-bookings.index', ['camp-vacation-bookings.*']),
                    $this->item('bookings_trips', null, 'trip-bookings.index', ['trip-bookings.*']),
                    $this->item('bookings_vouchers', null, 'voucher-orders.index', ['voucher-orders.*']),
                ]),
                $this->parent('finance', 'chart', [
                    $this->item('finance_tracking', null, 'financial.dashboard', ['financial.*']),
                    $this->item('finance_analytics', null, 'finance.analytics', ['finance.analytics']),
                    $this->item('finance_invoices', null, 'finance.invoices', ['finance.invoices', 'payments.*']),
                    $this->item('finance_strategy', null, 'strategy.supply-gaps', ['strategy.*']),
                ]),
            ]],
            ['label' => 'catalog', 'items' => [
                $this->parent('listings', 'package', [
                    $this->item('listings_all', null, 'listings.consolidated.index', ['listings.*']),
                    $this->item('listings_guidings', null, 'guidings.index', ['guidings.*']),
                    $this->item('listings_rental_boats', null, 'rental-boats.index', ['rental-boats.*']),
                    $this->item('listings_accommodations', null, 'accommodations.index', ['accommodations.*']),
                    $this->item('listings_special_offers', null, 'special-offers.index', ['special-offers.*']),
                    $this->item('listings_camps', null, 'camps.index', ['camps.*']),
                    $this->item('listings_trips', null, 'trips.index', ['trips.*', 'vacations.*']),
                ]),
                $this->parent('category_pages', 'map', [
                    $this->item('category_hub', null, 'category.hub', ['category.hub']),
                    $this->item('category_destination_hub', null, 'category.destination-hub.edit', ['category.destination-hub.*']),
                    $this->item('category_target_fish', null, 'category.target-fish.index', ['category.target-fish.*']),
                    $this->item('category_methods', null, 'category.methods.index', ['category.methods.*']),
                    $this->item('category_countries', null, 'category.country.index', ['category.country.*']),
                    $this->item('category_regions', null, 'category.region.index', ['category.region.*']),
                    $this->item('category_cities', null, 'category.city.index', ['category.city.*']),
                ]),
                $this->parent('page_attributes', 'layout', [
                    $this->item('page_attributes_en', null, 'page-attribute.en', ['page-attribute.en']),
                    $this->item('page_attributes_de', null, 'page-attribute.de', ['page-attribute.de']),
                ]),
            ]],
            ['label' => 'communications', 'items' => [
                $this->parent('reviews', 'star', [
                    $this->item('reviews_tours', null, 'reviews.index', ['reviews.*']),
                    $this->item('reviews_vacations', null, 'vacation-reviews.index', ['vacation-reviews.*'], [], fn () => request('tab') !== 'open'),
                    $this->item('reviews_open', null, 'vacation-reviews.index', ['vacation-reviews.index'], ['tab' => 'open'], fn () => request('tab') === 'open'),
                    $this->item('reviews_testimonials', null, 'vacation-testimonials.index', ['vacation-testimonials.*']),
                ]),
                $this->item('support_tickets', 'lifebuoy', 'support-tickets.index', ['support-tickets.*']),
                $this->item('contact_requests', 'inbox', 'contact-requests.index', ['contact-requests.*']),
                $this->item('product_reports', 'flag', 'product-reports.index', ['product-reports.*']),
                $this->item('newsletter', 'send', 'newsletter-subscribers.index', ['newsletter-subscribers.*']),
                $this->parent('email', 'mail', [
                    $this->item('email_templates', null, 'settings.emailmaintenance', ['settings.emailmaintenance', 'settings.email.preview*']),
                    $this->item('email_logs', null, 'email-logs.index', ['email-logs.*']),
                ]),
            ]],
            ['label' => 'content', 'items' => [
                $this->parent('blog', 'book', [
                    $this->item('blog_posts', null, 'blog.threads.index', ['blog.threads.*']),
                    $this->item('blog_categories', null, 'blog.categories.index', ['blog.categories.*']),
                ]),
                $this->item('monthly_highlights', 'sun', 'monthly-highlights.index', ['monthly-highlights.*']),
                $this->parent('faq', 'help', [
                    $this->item('faq_home', null, 'faq.home', ['faq.home']),
                    $this->item('faq_vacations', null, 'faq.vacations', ['faq.vacations']),
                    $this->item('faq_vacation_trips', null, 'faq.vacation-trips', ['faq.vacation-trips']),
                    $this->item('faq_vacation_camps', null, 'faq.vacation-camps', ['faq.vacation-camps']),
                    $this->item('faq_offers', null, 'faq.offers', ['faq.offers']),
                    $this->item('faq_gift_voucher', null, 'faq.gift-voucher', ['faq.gift-voucher']),
                ]),
                $this->parent('legal_pages', 'file', $this->legalPages()),
            ]],
            ['label' => 'settings', 'items' => [
                ...$this->attributeGroups(),
                $this->item('scheduled_tasks', 'clock', 'settings.scheduled-tasks.index', ['settings.scheduled-tasks.*']),
            ]],
            ['label' => 'team', 'items' => [
                $this->item('employees', 'user', 'employees.index', ['employees.*']),
                $this->item('security', 'shield', 'security.threats', ['security.*']),
            ]],
        ];

        return array_map(fn (array $group) => $group + ['items' => []], $groups);
    }

    /** Title of the menu entry the current page belongs to, for the header breadcrumb. */
    public function trail(array $groups): array
    {
        foreach ($groups as $group) {
            foreach ($group['items'] as $item) {
                foreach ($item['children'] as $child) {
                    if ($child['active']) {
                        return array_values(array_filter([$item['label'], $child['label']]));
                    }
                }
                if ($item['active']) {
                    return [$item['label']];
                }
            }
        }

        return [];
    }

    private function sales(?Employee $employee): array
    {
        $children = [];
        if (config('crm.enabled')) {
            $children[] = $this->item('sales_today', null, 'sales.today', ['sales.today'], [], null, $this->todayCount($employee));
            // Add case has no menu entry (not in the mockup's nav): its button sits on Today and All requests.
            $children[] = $this->item('sales_cases', null, 'sales.cases.index', ['sales.cases.index', 'sales.cases.show', 'sales.cases.create']);
            $children[] = $this->item('sales_rules', null, 'sales.rules', ['sales.rules']);
        }
        $children[] = $this->item('sales_offers', null, 'sales.offers.index', ['sales.offers.*', 'offer-sendout.*']);
        $children[] = $this->item('sales_texts', null, 'sales.texts.index', ['sales.texts.*']);

        return $this->parent('sales', 'trend', $children) + ['isNew' => (bool) config('crm.enabled')];
    }

    private function legalPages(): array
    {
        $current = request()->route('legalPage') ?? request()->route('termsSection')?->page?->value;

        return array_map(fn (LegalPage $page) => $this->labelled($this->item(
            null, null, 'terms.index', ['terms.*'], ['legalPage' => $page->value],
            fn () => $current === $page->value,
        ), $page->adminLabel()), LegalPage::cases());
    }

    private function attributeGroups(): array
    {
        $type = request()->route('type');

        return array_map(function (string $group) use ($type) {
            $children = [];
            foreach (ListingAttributeRegistry::forGroup($group) as $slug => $config) {
                $children[] = $this->labelled($this->item(null, null, 'settings.attributes.index', ['settings.attributes.*'], ['type' => $slug], fn () => $type === $slug),
                    __('admin.listing_attributes.types.'.$config['label_key']));
            }

            $icon = ['guiding' => 'anchor', 'accommodation' => 'home', 'camp' => 'map', 'rental_boat' => 'sun'][$group] ?? 'settings';

            return $this->labelled($this->parent(null, $icon, $children), __('admin.listing_attributes.groups.'.$group));
        }, ListingAttributeRegistry::groups());
    }

    private function todayCount(?Employee $employee): ?int
    {
        if ($employee === null) {
            return null;
        }

        return Cache::remember('backoffice:today-count:'.$employee->getKey(), self::TODAY_BADGE_SECONDS,
            fn () => (int) (app(TodayQuery::class)->get($employee)['counts']['all'] ?? 0));
    }

    /**
     * An entry whose label is not a menu lang key. (Not "$item + ['label' => …]": array union keeps
     * the existing null label, which left these entries blank.)
     */
    private function labelled(array $item, string $label): array
    {
        return array_replace($item, ['label' => $label]);
    }

    private function parent(?string $key, string $icon, array $children): array
    {
        $item = $this->item($key, $icon, null, []);
        $item['children'] = $children;
        $item['active'] = in_array(true, array_column($children, 'active'), true);

        return $item;
    }

    private function item(?string $key, ?string $icon, ?string $route, array $active, array $params = [], ?callable $when = null, ?int $badge = null): array
    {
        $isActive = $active !== [] && AdminShell::routeIs(...$active) && ($when === null || $when());

        return [
            'label' => $key !== null ? __('admin.backoffice.menu.'.$key) : null,
            'icon' => $icon,
            'url' => $route !== null ? route(AdminShell::BACKOFFICE.'.'.$route, $params) : null,
            'active' => $isActive,
            'badge' => $badge ?: null,
            'children' => [],
            'isNew' => false,
        ];
    }
}
