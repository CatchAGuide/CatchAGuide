# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

Catch A Guide — a Laravel booking marketplace for fishing guides, vacations (trips/camps/accommodations/rental
boats), and special offers. Laravel 13 / PHP 8.5 / Livewire 3. Served on two live domains sharing one codebase:
`catchaguide.com` (English) and `catchaguide.de` (German) — locale is resolved from the host in
`App\Http\Middleware\SetLocale`, with a `session('locale')` override from the language switcher.

## Commands

Use the pinned Laragon PHP 8.5 binary for all PHP/Artisan/PHPUnit commands — bare `php` on PATH is often 8.1 and
wrong for this repo. Do not run PHP-discovery commands (`Get-ChildItem …\laragon\bin\php`, `where.exe php`,
`Get-Command php*`) or switch to an older Laragon PHP install.

```
E:\Programs\laragon\bin\php\php-8.5.3-Win32-vs17-x64\php.exe
```

```powershell
# Artisan
& "E:\Programs\laragon\bin\php\php-8.5.3-Win32-vs17-x64\php.exe" artisan <command>

# Full test suite (Unit + Feature, PHPUnit 11)
& "E:\Programs\laragon\bin\php\php-8.5.3-Win32-vs17-x64\php.exe" artisan test

# Single test / filtered suite
& "E:\Programs\laragon\bin\php\php-8.5.3-Win32-vs17-x64\php.exe" artisan test --filter=GuideStatus
& "E:\Programs\laragon\bin\php\php-8.5.3-Win32-vs17-x64\php.exe" artisan test tests/Unit/Guide/GuideStatusServiceTest.php

# Frontend assets (Laravel Mix / webpack, not Vite)
npm run dev        # development build
npm run watch       # rebuild on change — needed after any resources/sass edit
npm run prod        # production build

# E2E (Playwright) — critical happy paths only, sparingly
npx playwright test
npx playwright test e2e/smoke.spec.js
npm run test:e2e:ui
```

Test env (`phpunit.xml`): array cache/session/mail, sync queue, `BCRYPT_ROUNDS=4`, Telescope disabled. DB connection
is whatever `.env`/`phpunit.xml` currently has configured (sqlite in-memory lines are present but commented out) —
check before assuming an isolated test DB. Locally that is the real dev database, so any test that deletes or updates
existing rows must `use DatabaseTransactions` — `OfferFilterServiceTest`'s `Target::query()->delete()` once wiped the
whole `targets` table on every full-suite run.

## Architecture

### Domain-per-listing-type services

Vacation-side listing types — `Vacation`, `Trip`, `Camp`, `Accommodation`, `RentalBoat`, `SpecialOffer` — each get
their own service cluster under `app/Services/{Type}/`, typically a `*CacheService`, `*DataProcessor`, and often a
`*SeoService`/`*PricingProcessor`/`*ExtrasProcessor`. When touching one listing type's behavior, check whether the
sibling types need the equivalent change — the pattern is intentionally repeated per type rather than shared through
inheritance.

### Contracts + implementation split

`app/Contracts/` holds interfaces for cross-cutting systems (Assistant, Media, Storage, Sitemap); concrete
implementations live in the matching `app/Services/**` namespace and are bound in `app/Providers/`. Follow this
pattern (interface in `Contracts`, impl in `Services`) when adding a new pluggable system rather than depending on
concrete classes directly.

### Sitemap contributors

`app/Services/Sitemap/Contributors/*` each implement `SitemapContributorInterface` (`key()`, `fileName()`,
`entries()`) and are aggregated by `SitemapGenerator`. Adding a new sitemap section means adding a new contributor,
not branching inside an existing one.

The set follows the Sept 2026 "Sitemap Concept CaG" spec: eight files per language, `sitemap-<area>-<lang>.xml`
(`pages`, `tours`, `holidays`, `facets-global`, `facets-tours`, `geo-tours`, `facets-holidays`, `magazine`), listed by
`/sitemap.xml`. File names are Search Console's per-file history key — don't rename them. Rules every contributor
follows: a URL appears in exactly one file (`SitemapNoDuplicateUrlsTest`); only URLs that serve 200, are indexable
and self-canonical, with no query params; `lastmod` is the newest of the page's own content timestamps
(`SitemapLastmod`) and its listing set (`SitemapListingFreshness`), never the generation time, and is omitted when
unknown; no `changefreq`/`priority`; hreflang alternates are added by
`SitemapGenerator` (set `localized: false` for pages with no counterpart on the other domain).

### Media storage

All listing image uploads flow through `app/Services/Media/` (`ListingImageUploadService`,
`ConfigurableListingMediaStorage`, `ListingMediaPathBuilder`, `MediaUrlResolver`) onto the disk configured in
`config/media_storage.php` (`MEDIA_STORAGE_DISK`, default `do_spaces`) — never write new uploads to
`public/`/`storage/app` directly. `config/media_storage.php` also encodes legacy path migration: `listing_folders`
vs `legacy_listing_folders` vs `sitewide_folders` describe old flat-folder layouts still being migrated to
`{folder}/{entity-id}/{filename}.webp`; read it before writing anything that walks media paths.

### Repositories

`app/Repositories/Vacation/` (`VacationDestinationRepository`, `CampListingRepository`, `TripListingRepository`)
implement `Contracts/ListingRepositoryInterface` and centralize catalog/destination lookups for the vacation pillar.
Route logic that needs to know "is this slug a known country" (see `SitePrimaryNav::isProductDetailPage`) goes
through the repository, not ad hoc queries.

### View models / presenters

`app/Domain/**/ViewModels/` (e.g. `VacationHubViewModel`, `OfferCatalogViewModel`) assemble page-level data for
Blade; `app/Presenters/**` (e.g. `TripCardPresenter`, `TourCardPresenter`) format individual listing cards. Prefer
extending these over building view-shaping logic in controllers or Blade.

### Routing

`routes/web.php` only requires domain files from `routes/web/` in a specific, load-order-sensitive sequence
(documented in the file's header comment): `core` → `bookings` → `profile` → `checkout` → `catalog` → `content` →
`auth` → `admin` → `catch-all`. `profile` must register before catalog's destination catch-alls, and
`catch-all.php` (plus `category.thread`) must stay last. Add new routes to the matching domain file, not to
`web.php` directly, and be careful with ordering if a new route could collide with a catch-all.

### Site nav / layout state

`app/Support/SitePrimaryNav.php` is the single source of truth for header/nav state: which catalog section is
"active" for the current route, whether a route uses the overlay hero header vs. the solid layout header, whether
the mobile bottom nav shows, and whether a route counts as checkout/product-detail. Layout Blade partials read from
here rather than re-deriving `routeIs()`/`is()` checks — extend this class instead of duplicating route-matching
logic in views.

### Livewire

Components live under `app/Http/Livewire/` (not the Livewire-3-default `app/Livewire/`), with views under
`resources/views/livewire/`.

### SEO / catalog page conventions (learned from the Sept 2026 audit — verify before repeating)

Live-verified during the Sept 2026 SEO audit (catchaguide.de/.com); each rule below was confirmed against the
actual site/codebase, not just theorized:

- **Gate facet/combination pages by inventory before they're indexable.** A facet page with too little
  inventory is thin content that drags down the whole site (confirmed: `/vacations/camps/malediven` rendered a
  "we're building our offering here" placeholder and was indexable). `App\Services\Seo\CatalogInventoryGate`
  is the single rule — at least 1 product for country/species/method pages, at least 3 for region/city pages.
  Below it, a page still renders but gets `noindex` (pass `noindex` to the view), drops out of hub rails and is
  left out of every sitemap. New facet or country×species-style pages must go through the gate, not re-derive
  their own threshold.
- **A filter variant that's meant to be a distinct, indexable page gets a real path segment, not a query
  param.** `/vacations/countries?pillar=camps` used to render different content while canonicalizing to the
  param-free page. The pillar variants now live at `/vacations/{camps|trips}/countries` and
  `/vacations/{camps|trips}/targets/{species}`, and the `?pillar=`/`?vacation=` forms 301 there. Follow the same
  pattern for any new filter variant that should rank on its own.
- **Sitemaps must include hub/index pages, not just detail pages.** `/offers`, `/guidings/countries`,
  `/vacations/countries` and `/guidings/targets` were once missing from every sitemap. These are exactly the
  pages that rank for generic head-term queries — when adding a sitemap contributor, include the section's own
  index/hub route, not just its `{slug}` children.
- **Never carry filter/tracking-style query params (`?num_guests=1`, geo params, etc.) into a link that points
  at a single-entity detail page** (an individual guiding/trip/camp offer, a target-fish page). Those params
  belong on listing/search pages. Confirmed live: individual `/guidings/offer/{slug}` pages hit with
  listing-style geo query strings appended (`?place=...&place_types[0]=...&num_guests=1`) both throw 5xx errors
  and pollute Search Console's "crawled — not indexed" bucket with URL-variant duplicates of pages that would
  otherwise index fine. If a template links to a detail page, strip query params from that link, and make sure
  the detail page's own canonical tag points at its clean URL regardless of what query string it was hit with.
- **URL slugs are stored lowercase.** `CategoryEntity` (country/region/city) and `CategoryPage` (species/method)
  lowercase their slugs on save, and uppercase variants 301 to the lowercase URL. Two rows ("Österreich",
  "Äsche") were stored uppercase, so every link built from `$model->slug` pointed at a redirect.
- **Country/region slugs with umlauts must go through `App\Domain\Vacation\CountrySlug::canonicalize()`**, not
  a raw/unnormalized slug — that class exists specifically because uppercase/lowercase and encoded/unencoded
  umlaut variants of the same country (`Österreich` vs `österreich`) are treated as different URLs otherwise.
  `/vacations/{country}` already correctly 301s the uppercase-umlaut form to the canonical lowercase one via
  this — reuse the same canonicalization for any new country-slug-generating code rather than re-deriving it.
- **Cross-type hub pages need real internal links, not just sitemap entries.** The footer
  (`resources/views/layouts/partials/footer.blade.php`) once had no link to `/destination` or `/targets` — the
  two pages that target the highest-volume generic queries (`angeln in spanien`, `zander angeln`, etc.); its
  "Destinations and species" group now links them. When adding a
  new cross-type or facet hub page, add it to primary nav/footer, not just a sitemap — sitemap presence alone
  doesn't give Google (or users) a path to discover it through the site's own link graph.
- **Hreflang only for pages that exist on both domains.** `components/seo/hreflang.blade.php` maps the current
  path to the other domain; for content written per language with unrelated slugs (magazine articles, root guide
  articles) that path doesn't exist, and Google logged the resulting 302s/404s. Add any new per-language page
  type to its exclusion list, and give its sitemap entries `localized: false`.
- **Production's document root is the project root**, and its root `.htaccess` (tracked since Dec 2026, rsync-deployed)
  rewrites internally into `public/`. Any `public/.htaccess` redirect built from `REQUEST_URI` must strip that
  `/public` prefix, or it redirects to `/public/...` and costs a second hop (Search Console "Redirect error").
  The root rewrite must send every request into `public/`, even when a root file of that name exists: the old
  `!-f` condition served `vendor/composer/installed.json`, `phpunit.xml` and ran `vendor/*.php` directly.
- **Never resurrect a static sitemap file under `public/`.** The live site was found serving several
  hand-written/frozen sitemap files years old (`public/de/catchaguideDE.xml`, `public/NewENSitemap.xml`,
  `public/sitemaps/sitemap_category_{en,de}.xml`, `sitemap_routes.xml`, top-level `sitemap_index.xml`) still
  being crawled by Google alongside the real, current ones from `SitemapGenerator`. All sitemap output must come
  from a `SitemapContributorInterface` implementation aggregated by `SitemapGenerator` (see above) — check
  `public/` and `public/sitemaps/` for stray static `.xml` files before assuming that's already true, and check
  Search Console's Sitemaps list on both properties for stale submissions when investigating indexing issues.
- **Listing robots are an allowlist.** `SeoRobotsPolicy` noindexes a guidings/vacations listing when any
  non-empty query parameter other than `page` (and campaign tags like `utm_*`/`gclid`) is present. A denylist of
  filter names silently let unlisted filters (`target_fish[]`, `guide_id`, `fishing_type`, …) become indexable.
- **Destination offers are scoped by geo, not by name.** `/destination/{country}/{region}/{city}` rails and the
  inventory gate use the tours catalog's scope (`DestinationOfferScope` → `OfferCatalogPageService::listingQueries`,
  i.e. the place's stored centroid/bounds). Matching listings' free-text `region`/`city` columns against the page's
  name found nothing for most regions (Rheindelta, Småland, Algarve, Roermond), so those pages showed no offers and
  were noindexed.
- **Hreflang mirrors the canonical.** Page 2+ of a paginated listing declares `?page=N` alternates, not page 1.
- **IndexNow follows the sitemap.** `App\Services\Seo\IndexNow\IndexNowSubmitter` sends Bing only the sitemap
  entries that are new, have a new `lastmod`, or dropped out since its last run (state in
  `storage/app/indexnow/{lang}-{section}.json`). `generate:sitemap` (daily) covers every section and
  `indexnow:submit` (hourly) covers tours, holidays and the magazine. Don't add per-model observers that
  ping IndexNow. A URL that should be pinged belongs in a sitemap contributor, which already applies the
  indexable/canonical rules. Production needs `INDEXNOW_ENABLED=true` and `INDEXNOW_KEY`.
- **Product meta descriptions lead with facts.** `ListingMetaDescriptionBuilder` builds tour/camp/trip
  descriptions as place, species, duration, group size and price, then the listing's prose, cut to 155
  characters. Bing/Copilot and ChatGPT search quote this text. Extend the builder for a new product type
  instead of truncating the description field in Blade.
- **Don't serve pages from stored HTML.** Magazine threads used a DB page cache (`App\Models\Cache`) that kept an old
  `<head>` for a week after deploys and shared one visitor's CSRF token; render per request instead.

### Analytics & tracking (GTM → GA4, Clarity, Google Ads)

The page loads **only** Google Tag Manager. Everything else is set up inside the GTM container. Both domains report
into **one GA4 property and one Clarity project**, because it is one site in two languages. Every hit carries
`site_language` (`en` = catchaguide.com, `de` = catchaguide.de), read from the page's `<html lang>`; split by that or
by GA4's Hostname. Set up 9 Oct 2026 (GTM version 21).

- **Code:** `resources/views/layouts/partials/tag-manager-head.blade.php`, included first in the `<head>` of
  `layouts/app`, `app-v2` and `app-v2-1`. It sets Google Consent Mode v2 defaults from the
  cookie banner's `accept_analytics` / `accept_advertising` cookies, then loads GTM
  (`config('services.google_tag_manager.container_id', 'GTM-K6VGF9NQ')`, env `GTM_CONTAINER_ID`; the default covers a
  production config cache built before the key existed, which once rendered no GTM at all). The cookie popup is
  `layouts/partials/cookie-consent.blade.php`, shared by all three layouts. It has buttons only: Accept all, Accept
  necessary only and Go to settings. The switches are in `layouts/partials/cookie-settings-panel.blade.php`, shown on
  `/cookie-settings` (`law.cookie-settings`, linked in the footer) and in Profile › Settings. Categories: Necessary (always on), Statistics / „Statistik“ (GA4 + Clarity, cookie `accept_analytics`) and
  Marketing (Google Ads, `accept_advertising`). Statistics and Marketing are opt-in and default to `denied` (GDPR / TDDDG §25).
  GA4 was always on from 13 Oct 2026; that was reverted to opt-in in Dec 2026. Don't make it always-on again without
  asking. The banner re-asks anyone without the `cookie_choice_v2` cookie (bump it when categories change). Clarity is
  set up only in GTM: its tags require `analytics_storage` (so they fire only with the Statistics consent) and the
  Clarity tag sends its own `consentv2`. Clarity is listed visibly under Statistics (banner text and settings). The
  page code has no `clarity()` call. Never add `gtag.js` or
  the Clarity snippet to a layout again: that double-counts (`TagManagerHeadTest` guards it). Keep `<html lang>` set
  from the active locale; `site_language` depends on it.
- **IDs, all shared by both domains:** GTM `GTM-K6VGF9NQ` · GA4 `G-SYZ9VBYH3S` (property 404920593, account
  229557358) · Clarity `i9xet5addk` · Google Ads `AW-10963626787` (account 372-117-8641) with the conversions Booking
  Request `z6GgCInkssYZEKPW7uso`, Camp Request `54KmCN6G15UdEKPW7uso` and Trip Request `HZnKCPih2ZUdEKPW7uso`.
  GTM still routes through the lookup variables `LT - GA4 Measurement ID` / `LT - Clarity Project ID` (keyed on Page
  Hostname, all rows the same value), so splitting per domain again is a one-row change. `CJS - Site Language`
  supplies `site_language` to the Google tag (every GA4 event inherits it) and to Clarity (`clarity('set', …)`).
- **Retired, don't use:** GA4 `G-XCZ8HKR8Y5` (property 316114407, the old .com property, kept read-only for history
  up to 9 Oct 2026), Clarity `m5bhfyyk71` and `iof6zfrxm3`, GTM `GTM-P9V22VH`.
- **Container source of truth:** `docs/analytics/gtm-container-GTM-K6VGF9NQ.json`. After any change in GTM,
  re-export it and commit it here, so tracking changes get reviewed like code.
- **Tracking is URL-based on purpose, so it survives template refactors.** `RT - Page Type` (a regex table on Page
  Path) classifies every page: `tour_product`, `camp_product`, `checkout`, `thank_you`, `magazine_article`, etc. It is
  sent as the GA4 `content_group` and as the Clarity tag `page_type`. Conversions fire on thank-you pages:
  `/checkout/thank-you/{id}` (and legacy `/thank-you/{id}`) → `tour_booking_request`;
  `/checkout/camps/{slug}/thank-you/{id}` → `camp_request`; `/checkout/trips/{slug}/thank-you/{id}` → `trip_request`;
  `/booking-request/thank-you` → `search_request`; `/checkout/vouchers/{slug}/thank-you/{id}` → `voucher_purchase`
  (GA4/Clarity only, no Ads conversion yet). The same names go to GA4, Clarity (`clarity('event')`) and Ads.
  Each thank-you page also pushes `{conversion: {product_type, transaction_id, value, currency}, user_data:
  {sha256_email_address}}` (`App\Services\Analytics\ConversionDataLayer`, via the `datalayer` stack that
  `tag-manager-head` renders **before** GTM loads), so the Page View tags read the real booking value, de-duplicate on
  `transaction_id` (`tour-123`, `camp-45`, …) and can send the hashed email for Ads enhanced conversions.
  **When you add or rename a route that one of these rules depends on** (product, checkout or thank-you paths,
  magazine slugs, hub pages), update the regex table / triggers in GTM in the same change.
- **Only a few click triggers depend on markup:** `#reserveButton`/`#reserveButtonMobile`, `#contactSubmitBtn`, the
  tour-page tabs and links (`#nav-*-tab`, `#reviews-link`, `.location-map`, `.js-btn-more-text`, `#personSelect`,
  `.day-item`), `#login-header`/`#signup-header`, `.become-guide-link`/`#become-guide-homepage`, and
  `#newsletter-form`. Renaming any of these silently breaks an event.
- **New custom events:** push `dataLayer.push({event: 'homepage_…' | 'guidings_landing_…' | 'magazine_…', …})` and
  GTM forwards it to GA4 as-is (trigger `CE - Site dataLayer events`, with params `product_type`, `magazine_slug`,
  `magazine_category`, `share_channel`, `search_term`). For a new prefix, extend that trigger's regex.
- **GA4 setup (property 404920593):** key events `tour_booking_request`, `camp_request`, `trip_request`,
  `search_request`, `newsletter_signup` and `contact_message_send`. GA4 can only star a key event after it has received
  it. Event-scoped custom dimensions: `site_language`, `product_type`, `page_type`, `interaction`. The old key events
  `tour_checkout` (a Reserve click, not a booking) and `complete_checkout` (its checkout no longer exists) are retired.
  Cross-domain measurement must list catchaguide.com and catchaguide.de: Google tag `GT-P3N6TXS` → Configure your
  domains. Without it, a language switch splits one visit into two.
- **Access:** GA4 and Clarity are in the "SEO Chrome" browser profile; GTM and Google Ads are in "Work Chrome".

### Listing content translation (cost: keep it free)

Guide-written listing text (guidings, trips, camps, vacations, …) is translated into `en`/`de` and stored in the
`languages` table (`type` = `guidings`, `camps`, …; `content` = hash of the source fields).

- **Automatic paths use only the free Google endpoint** (`FishingCopyGoogleTranslator`, Stichoza; no key, no
  billing). That covers `TranslateListingJob` (queued on save, debounced by `services.translation.dispatch_cooldown_seconds`)
  and its source-language detection. Gemini (`GOOGLE_GEMINI_API_KEY`) is paid; use it only when someone runs it
  explicitly (`--engine=gemini`). Never make it the default for a job, observer, page render or scheduled task.
  The free endpoint answers 429 when hammered, so keep calls cached and skip them when the content hash is unchanged.
- **A guiding's `language` is the language its text is written in, not the domain's.** It defaults to `de`.
  `TranslateListingJob` checks it with Google detection, cached per content version, so a Dutch tour becomes `nl`
  and gets both `de` and `en` translations. Change it only through
  `GuidingTranslationService::changeSourceLanguage()`. That marks the stored translations stale so they are redone,
  and keeps an admin's manual choice until the text changes. Never set it from the request locale.
- Translation rows are one per (`source_id`, `type`, `language`). Don't add other columns to the
  `updateOrCreate` match. Matching on `title` once left duplicate rows, and pages kept showing the stale one.

### UI design system

The homepage is the reference design. `docs/design-system.md` is the spec: type scale, colors, h1/h2/h3 roles,
alignment, components and UI wording. `resources/sass/settings/_tokens.scss` holds the `$cag-*` tokens and
`cag-*` mixins. It emits no CSS, so importing it changes nothing. New or changed public-site SCSS uses those tokens
instead of literals. Font is inherited DM Sans at 400/500/700 only (600 isn't loaded and renders as 700). One `h1`
per page. Migrate a component onto tokens when you touch it, never in bulk. To find drift, use the
`design-sync-audit` skill (`node .claude/skills/design-sync-audit/scripts/design-audit.mjs --changed` for a quick
check). Cursor gets the same rules from `.cursor/rules/design-system.mdc`. If you change a token, update the doc,
`_tokens.scss` and the audit script's constants together.

### Two admin shells: `/admin` (old) and `/backoffice` (new, behind `BACKOFFICE_ENABLED`)

Both shells serve the same controllers and page views: every admin page route lives once in
`routes/web/admin/panel.php`, which `routes/web/admin.php` loads as `admin.*` and `routes/web/backoffice.php` as
`backoffice.*`. Add new admin pages there, not to either shell file. Page views keep
`@extends('admin.layouts.app')`, which picks the layout through `App\Support\Backoffice\AdminShell`: the old
Sash layout (`admin.layouts.legacy`) or the mockup's shell (`backoffice.layouts.app`). Inside the backoffice,
`ShellAwareUrlGenerator` maps `route('admin.x')` (and `redirect()->route()`) to `backoffice.x` when that exists, so
pages stay in the shell they were opened in. Scripts that build URLs by hand use `$adminPath`, never a literal
`/admin/`. The backoffice sidebar is `App\Support\Backoffice\BackofficeMenu` (groups from the CRM mockup, plus
Content/Settings for modules the mockup lacks); a new admin page needs an entry there and in the old
`sticky-sidebar`. Its look is `resources/sass/backoffice/` (mockup tokens), which restyles the shared Bootstrap/Sash
components under `body.bo`, so the old `/admin` is untouched. The CRM exists only in the backoffice. A few pages have their own backoffice markup in the mockup's layout (`bo-*` classes from
`resources/sass/backoffice/_pages.scss`): the dashboard (`backoffice.pages.dashboard`, chosen by
`AdminController@index` through `AdminShell::isBackoffice()`, same figures as the old one) and the CRM pages. The offer
builder is shared by both shells, so its backoffice look is only an override (`resources/sass/backoffice/_sales-builder.scss`,
all under `body.bo`); don't change its Livewire markup for one shell. The old pages' backoffice look (titles, soft row actions, chips, motion) is
`_legacy-pages.scss`, again CSS only. On desktop (≥ 992px) backoffice links to `…/create` and `…/edit` open in a
modal (`backoffice/layouts/partials/form-modal*.blade.php`): an iframe loads the page with `?bo_modal=1`, which the
layout renders without sidebar/header; a success flash reloads the parent page. Links that must not open there get
`data-bo-no-modal`. Pages use the full content width: don't add a max-width to `.bo-page` again. Plain tables in the backoffice get a browser pager (25 rows) and,
under 768px, a card layout from `backoffice/layouts/partials/table-tools-script.blade.php` (CSS in `_legacy-pages.scss`); DataTables
and tables with their own pager are left alone. Opt out with `data-bo-paginate="off"` / `data-bo-table="plain"`.
The booking lists (tours, camps, trips, vouchers), customers and All listings have their own backoffice views
(`backoffice.pages.{bookings,customers,listings}.*`, server-side paging through `App\Services\Backoffice\Lists\*`);
their row buttons, modals and scripts are partials shared with the old views, so change those once for both shells.
The admin WYSIWYG is Jodit (MIT, self-hosted in `public/vendor/jodit/`, loaded only on pages that call
`RichEditor.replace()`) behind `window.RichEditor` (`public/assets/admin/js/rich-editor.js`, CKEditor 4's API:
`RichEditor.replace('id', {height})`, `RichEditor.instances.id.getData()`; copy in `admin.rich_editor.*`). Editor image uploads go through `EditorImageUploadService` to `editor-images/{Y}/{m}/` on the media disk. The link dialog lists our pages from the sitemap contributors (`EditorLinkIndex`, `SitemapEntry::label`), so a new contributor shows up there too. Never load
CKEditor or any editor asset from a CDN again (`RichEditorTest`). Don't write an inline `@php($x = …)` in a view that later has a `@php … @endphp` block: Blade swallows everything between. State and open
items: `docs/crm/HANDOFF.md`. Smoke tests: `AdminShellsSmokeTest` opens every plain admin page in both shells,
`AdminRecordPagesSmokeTest` every record page (newest record, ids from type hints or its explicit list; GET routes
that change data, like `change-status/{id}`, stay out), `Smoke\PublicSiteSmokeTest` the public site in both
languages, and `tests/Feature/CrmOn/` reruns the booking/checkout test classes with the CRM on, failing on any
error the CRM reports. Rebuild
`public/css/backoffice.css` with `npx sass --style=compressed --no-source-map` and update its id in
`public/mix-manifest.json`; `npm run dev` rewrites every compiled asset.

### Sales CRM (Backoffice › Sales, behind `CRM_ENABLED`)

Spec: Jonas's "CRM implementation project plan" v2 (decisions D1–D43) wins over the claude.ai mockup; the
analysis is in `docs/crm/` (PDF 2 = data mapping, PDF 3 = tables and migrations). Legacy tables stay the source
(D1): `crm_cases` points to a legacy record via `source_type`/`source_id`, and a status set in the CRM writes back
to it (D30). Each product phase (3–7) plugs in two classes and touches nothing shared: an adapter implementing
`App\Contracts\Crm\CaseSourceAdapter` (listed in `config('crm.sources')`) and rules implementing
`App\Contracts\Crm\CaseRules` (`config('crm.rules')`, usually extending `SharedCaseRules`). Rules are hard-coded (D12); the Next step box has no action buttons (D11). Sales › Rules & logic
(`backoffice.sales.rules`, Livewire `Admin\Crm\RulesEditor`) edits versions in `crm_rule_sets` (`RuleSetStore`; defaults in
`RuleSetDefaults` = today's coded rules), but nothing in the case flow reads them yet, on purpose (1 Jan 2027). All case changes go through
`App\Services\Crm\CaseWorkflow` so they land in the activity log; legacy → case goes through `CaseSync`, which runs
after the legacy save so a CRM error never blocks a booking. Case numbers: `CaseNumberGenerator` (`CAG-YYMM-XXXX`,
shared with `bookings.booking_number`). Since step 1.6 (27 Dec 2026) camp/trip requests, voucher orders and contact
messages store the CRM step as their `status` (`new` … `lost`, trait `HasCrmStatus`; old history rows keep
`open`/`in_process`/`done`), and the tour expiry job stores `expired`; `cancelled` now only means an accepted tour
cancelled later. Product reports keep `open`/`in_process`/`done`. The CRM goes live as a whole (D43), so keep it switched off in production
until every phase is accepted. `App\Listeners\RestrictMailRecipients` keeps staging (a production copy) from
mailing real guests and guides: outside production it drops recipients not in `MAIL_RECIPIENT_ALLOWLIST`.
Adapters (`app/Services/Crm/Sources/`): `BookingCaseSource` (tours; Requested = `pending`, Lost on a pending
request must go through the guide's decline page, Lost on an accepted tour is a guest cancellation, Closed sets
`is_paid`), `Camp`/`TripRequestCaseSource`, `VoucherCaseSource`, `ContactCaseSource`. `CrmServiceProvider` syncs
on every `eloquent.saved` of an adapter's model, only while `CRM_ENABLED` is on. With the CRM on, every contact form
message becomes a contact case first (D29; date and party size go into its text), and offers are made only from a
case (`admin.sales.offers.create` redirects, D31). A hand-made case gets its legacy row with its first offer
(`CaseOfferStarter`) or voucher order (`VoucherRequestConverter::convertCase`). `crm:daily` (01:40) completes
travelled Booked cases. Checkouts write `terms_consents` through `TermsConsentRecorder` (D41).

### Guide status

`app/Enums/GuideStatus.php` + `app/Services/Guide/GuideStatusService.php` (with a `HasGuideStatus` trait) model the
guide lifecycle; see `tests/Unit/Guide/` for the expected transitions before changing this.

## Project-specific conventions (from `.cursor/rules/`)

These apply to all new/changed code in this repo, not just Cursor sessions.

- **Laravel/SOLID**: thin controllers — no business rules, queries, or formatting in them; extract Services/Actions/
  Traits. Prefer Eloquent (relationships, scopes, eager `with()`) over `DB::`/raw SQL; justify raw SQL when used.
  Search for an existing Service/Trait/scope/Livewire component/Blade partial before adding a new one.
- **Imports, never inline namespaces**: every class is imported with `use` at the top of the file and used by its
  short name, including global ones (`use Exception;`, `use Throwable;`) and facades
  (`use Illuminate\Support\Facades\Log;`, not `\Log::`). Never write `\App\Models\X::...`, `new \Foo\Bar`,
  `catch (\Exception $e)` inline. In Blade put `@use('App\Models\X')` at the top of the view (or `use` inside an
  existing top `@php` block). If the short name clashes, import with an alias (`use App\Models\Cache as
  CacheModel;`). Enforced by `tests/Unit/Architecture/CodeConventionsTest.php`.
- **Config, never env() in code**: `env()` is called only inside `config/*.php`. Every setting (keys, URLs,
  feature flags, limits, service credentials) gets a key in the matching config file (a new file for a new
  system, e.g. `config/crm.php`), read with `config('file.key')`. No `env()` fallbacks in code either:
  `config('cag.en_app_url', env(...))` is wrong, put the default in the config file. `env()` returns null once the
  config is cached in production. Also enforced by `CodeConventionsTest`.
- **i18n**: locales are `resources/lang/{en,de}/`. Never hardcode user-facing text (Blade, Livewire, controllers,
  validation messages, flashes, emails) — use `__('file.key')` / `@lang` / `trans()`. Adding a copy key means adding
  it to **both** `en` and `de`. Prefer extending an existing lang file over creating a new one.
- **Styles**: only edit SCSS under `resources/sass/`. Never edit compiled `public/css/*.css` (e.g. `app.css`,
  `maps.css`) — it's regenerated/overwritten by `npm run dev`/Mix and edits there are lost. New partials get
  `@import`ed from the relevant entry (usually `resources/sass/app.scss`); reuse existing variables/breakpoints from
  `resources/sass/settings/` instead of hardcoding values.
- **Security/cost**: never hardcode secrets — read via `.env`/`config()` only, never expose to frontend/logs, never
  dump config/env/request payloads that may contain credentials. Treat Maps/Translate/SMS/email/storage APIs as
  cost-sensitive — avoid unbounded loops/retries/bulk calls; call out any change likely to increase paid API volume.
- **Testing/definition of done**: every meaningful change needs PHPUnit coverage (Unit for
  services/traits/pure logic, Feature for HTTP/Livewire/auth flows) — run the relevant filtered suite and fix
  failures before calling something done. Use Playwright E2E sparingly, only for critical happy paths. New
  user-facing copy needs both `en` and `de` keys. Watch for N+1s and unbounded payloads (page-speed regressions).
- **Browser checks (DO/SiteGround)**: when checking or changing DigitalOcean (Spaces, CDN, droplets, etc.) or
  SiteGround (DNS, hosting panel) config via Chrome browser automation, use the connected Chrome instance named
  **"Work Chrome"** (logged in as `info.catchaguide@gmail.com`) — not the personal/default browser. If no browser
  is named "Work Chrome" yet, use `switch_browser` and ask the user to connect the right one and name it that.
  Never enter a DigitalOcean/SiteGround password on the user's behalf.
- When requirements, edge cases, or the correct reuse target are unclear, ask before implementing rather than
  guessing.
