# Sales CRM and the new backoffice: handover (state on 2 Jan 2027)

Branch `feature/guide-area-crm` (`feature/crm` + `feature/guide-area-profile`, dev merged in), pushed. Release PRs, not to be merged yet: #562 (→ dev) and #563 (dev → main).
Read this first when picking the work up in a new session. The durable rules are in `CLAUDE.md`
("Two admin shells" and "Sales CRM"); this file is the state, the decisions and what is still open.

## Sources

- **Spec:** Jonas's "CRM implementation project plan v2" (decisions D1–D43). **The plan wins over the mockup.**
  Analysis PDFs in this folder: 1 discussion pack, 2 data mapping, 3 database, plus the build plan.
- **Mockup:** claude.ai artifact `5orTRSYxU8xHyMKSd4jTas` (design canvas; the `En*.dc.html` files are the
  English screens: EnNav, EnToday, EnRequests, EnTour, EnCamp, EnVoucher, …). Reading it needs
  `read_shared_artifact` (asks the user each call); `list_files` is refused.

## What exists

| Area | State |
|---|---|
| Phases 2–7 + step 1.6 | Done: case frame, adapters + rules per product (tour, camp, trip, voucher, contact), legacy statuses = CRM steps, Write email (D38), terms consents (D41), `crm:daily`, D40 reminder (hourly while the CRM is on). |
| `/backoffice` shell | Mockup shell for every admin page (same routes as `/admin`, `routes/web/admin/panel.php`). Old `/admin` unchanged. Sidebar = `BackofficeMenu`. |
| Mockup pages | Dashboard, case page, All requests, Add case, To do today, offer builder restyle (CSS only). |
| Old pages in the new look | `_legacy-pages.scss` (CSS only, under `body.bo`). All old-page text goes through `admin.legacy.*` (en + de). |
| Desktop form modal | Add/edit links (`/backoffice/**/create`, `/**/edit`) open in a `<dialog>` with an iframe on screens ≥ 992px; below that they open as a full page. See below. |
| Full width | `.bo-page`, `.bo-case` and the offer builder (`.sb`) have no max-width any more; old pages' fixed `.container` and the narrow monthly-highlights column stretch in the backoffice. |

### Built on 1 Jan 2027 (gap scan against mockup + plan)

1. **To do today** rebuilt in the mockup layout: accent card, filter chips with counts (overdue count red),
   "Mine only", the dashboard's work rows (`backoffice.partials.today-row`, which now also shows the
   request text under the product).
2. **Wrap-up filter** in All requests, shown only with status Completed: invoice not created yet /
   invoice sent (D20: sending the invoice is the done `create_invoice` task; payment = set Closed).
   `CaseListQuery::WRAP_UP_FILTERS`, `wrapUpCounts()`. The task counts only when done after the case
   became Completed (same rule as `CaseWorkflow::doneTaskKeysFor`).
3. **Tour price breakdown** on the tour panel: tour line + each booked extra, price and CaG commission per
   line (the booking stores one commission, split at its effective rate), total, guide share.
   `CaseProductPanel::tourBreakdown()`.
4. **Camp/trip booking details + offers list**: host (listing, link, location), requested on, arrival,
   departure, nights, guests, service chips, total / 10 % commission / provider share of the confirmed
   (else newest open) offer (D37), estimate from the request, the guest's wish. Offers rows: version
   (v1, v2 …), status, travel, total, commission, valid until, viewed (`viewed_at`), Open, Preview (public
   offer page), Duplicate (new route `backoffice.sales.cases.offers.duplicate`).
   **Fix:** `SalesDocumentDuplicator` now keeps `source_type`/`source_id`, so a duplicate stays in the same
   case ("a duplicated offer stays in the same case"); before, the copy lost its request link.

### Checked in the browser and fixed on 1 Jan 2027 (second session)

The admin session was live again, so the 1 Jan work was checked in Chrome: Today, the Wrap-up select,
a tour case (price breakdown), a trip case with an offer, and the modal on a customer edit page
(validation error stays in the modal, a save closes it and the list reloads with the flash). Fixed:

- **Money in the case panels** followed German formatting in English (`380,00 €` next to the task's
  `€38.00`). Tour, voucher and offers panels now use `SalesFormat::money()` in the admin's locale.
- **Arrival / departure / nights** of a camp/trip case came from the guest's wish window even after an
  offer fixed the dates (a trip showed departure 06.03. for an offer 06.–12.02.). They now come from the
  priced offer (confirmed, else newest open) and fall back to the wish window, which still shows
  under Customer & request.
- **Silent validation failures:** many old pages (customer edit, …) print no validation errors, so
  a failed save just reloaded the form. The backoffice layout now lists the errors the page doesn't print
  itself (`bo-flash--errors`, checked against the rendered content, so pages with their own list don't
  show it twice). Same for `session('message')`, which neither layout showed. Old `/admin` unchanged.
- **Controller flashes** (~120 in 30 admin controllers, German and English mixed) go through
  `admin.flash.*` (en + de): generic `:item created/updated/deleted/...` with `admin.flash.items.*`,
  plus reply/status/login/payment messages. Names in flashes are escaped (flashes are printed raw).
- The activity form's type select had the label "Note"; now `crm.case.note_type`.

Tests: `Backoffice/BackofficeFlashMessagesTest`, `Crm/VacationRequestCaseTest::test_arrival_and_departure_follow_the_offer_and_money_follows_the_admin_language`.

Not checked: the modal at < 992px (Chrome wouldn't resize the window; the script returns early
when `innerWidth < 992`). Seen and left as is: an overdue New case shows "No open step" in Today (New has no
task, D10); the old customer edit form doesn't refill `old()` input after an error.

### Mobile pass and flash messages (1 Jan 2027, third session)

- Every backoffice menu page plus five case pages was loaded in a 390px frame and checked for cut-off
  content. Fixed: All requests and the To do today list become cards below 760px / 1000px (no sideways
  table), the header keeps its icons (crumbs give way, brand hidden below 576px), two filters per row on
  phones, process labels wrap, `.bo-grid` columns no longer stretch to a wide table (dashboard), old
  pages' tables without `.table-responsive` scroll inside their card, button groups wrap.
  Still seen, left: the voucher orders search button sits at the right edge at 390px.
- `crm_notice`, `crm_error`, `sales_notice` and `sales_error` are now printed by the backoffice layout as
  `bo-flash` (skipped when the page prints them itself, like the sales list). Before, "offer duplicated"
  was never shown and the D31 note after Sales › Offers › New offer was used up inside the modal's iframe,
  so the user landed on All requests without an explanation. Test: `BackofficeFlashMessagesTest`.
- Mockup gaps found then: Waiting on others on Today (left out, user decision), Rules & logic, the listing
  title in the All requests product column, counts in the filter selects, "Add case" in the sidebar and
  "New offer" on the offers list. All but Waiting on others are built now (see 2 Jan below).

### Desktop form modal (how it works)

- `backoffice/layouts/partials/form-modal.blade.php` (dialog) and `form-modal-script.blade.php` (logic),
  included by `backoffice/layouts/app.blade.php`. Styles: `resources/sass/backoffice/_modal.scss`.
- The frame loads the page with `?bo_modal=1`; the layout then renders "framed" (`body.bo-framed`, no
  sidebar, header or nested dialog).
- After a submit: success flash and no validation errors → the flash is carried (sessionStorage) and the
  parent page reloads; errors → they stay in the modal. A link out of the form navigates the whole window.
- Opt out per link with `data-bo-no-modal`; links with `target`, `download`, `data-bs-toggle`, modified
  clicks are left alone. "Open as full page" link in the modal bar.

## Left out on purpose (plan, or user decision)

Separate "System e-mails" section (they are in the activity timeline), Record reply (replies are notes,
D19), action buttons in the Next step box (D11), Mark as accepted (D35), Change product, Waiting on others,
known-contact hint, rule editor (D12). Tour guests/date/price are edited inside the CRM (user decision).

## Still to verify / open

- Browser check of the 1 Jan work: done (see above), except the modal at mobile width.
- Width scan: 74 of 102 plain pages were measured before the logout (all mockup pages sat at the 1680px
  cap, two old pages inside a `.container`/narrow column; fixed). The settings pages, strategy, trips,
  special offers, support tickets and a few others were found only by reading the markup, not measured.
- Playwright: `npx playwright test e2e/smoke.spec.js --workers=1` passes (18/18); with parallel workers the
  local server overloads. Offered, not done: `workers: 1` locally in `playwright.config.js`.
- CRM stays off in production until every phase is accepted (D43). Open points with Jonas are in the
  memory file `crm-plan-dec-2026.md`.

## Commands and tests

```bash
PHP=/e/Programs/laragon/bin/php/php-8.5.3-Win32-vs17-x64/php.exe
$PHP -d memory_limit=4G vendor/bin/phpunit tests/Feature/Crm tests/Feature/Backoffice tests/Feature/CrmOn tests/Feature/Smoke
# backoffice CSS (never npm run dev):
npx sass --style=compressed --no-source-map resources/sass/backoffice/backoffice.scss public/css/backoffice.css
id=$(md5sum public/css/backoffice.css | cut -c1-32) && sed -i "s#\"/css/backoffice.css?id=[0-9a-f]*\"#\"/css/backoffice.css?id=$id\"#" public/mix-manifest.json
```

Key tests: `Crm/*` (workflow, panels, Today, wrap-up, duplicate), `Backoffice/BackofficeFormModalTest`,
`Backoffice/AdminShellsSmokeTest` + `AdminRecordPagesSmokeTest` (every admin page in both shells),
`Backoffice/AdminLegacyPagesLanguageTest`, `Smoke/PublicSiteSmokeTest`, `CrmOn/*` (booking/checkout tests
rerun with the CRM on). The test DB is the real local MySQL: use `DatabaseTransactions`.

## Pagination, phone tables, Rules & logic, sidebar (1 Jan 2027, fourth session)

- **Pagination:** `backoffice/layouts/partials/table-tools-script.blade.php` (backoffice layout only) pages every
  plain table longer than 25 rows in the browser: camp/trip/voucher requests, supply gaps, category countries/
  cities/methods, page attributes, open vacation reviews, guide analytics, etc. Tables with DataTables (it steps
  aside on `preInit.dt`) or a server pager in the same card are left alone. Opt out: `data-bo-paginate="off"`.
  Server-side pagination for the big ones (camp requests 147 rows, all loaded) is still a possible improvement.
- **Phone tables:** the same script labels every cell with its column title; under 768px `body.bo table.bo-stack-table`
  renders each row as a card (title above value). Works for the old pages and DataTables pages without changing
  their views, so `/admin` is untouched. Opt out: `data-bo-table="plain"`. No page got its own backoffice view in
  this pass. Candidates if a page needs more than cards: the booking lists (tours/camps/trips/vouchers),
  customers, guides, contact requests (the dashboard pattern: `AdminShell::isBackoffice()` picks a `backoffice.pages.*` view).
- **Rules & logic** (`/backoffice/sales/rules`, mockup EnRules): 7 product flows × 7 steps, with use/skip, entry text,
  start step, follow-up (n, unit, reference, note), prioritised tasks (marker, condition, keyword, text; add/
  move/delete), the 2 general switches and the change log. Save stores a version in `crm_rule_sets` (migration
  `2027_01_01_100000`); defaults (`RuleSetDefaults`) write out the coded rules. **Not connected**: CaseWorkflow,
  TodayQuery and the rule classes don't read it (`RulesEditorTest::test_saved_rules_do_not_change_the_case_flow_yet`).
  The condition texts are descriptions only; connecting them needs a fixed list of condition keys per product.
- **Sidebar:** Sales = To do today, All requests, Rules & logic (mockup order), then Offers and Offer texts (in the
  plan: offer builder, D31; texts for case emails). "Add case" is no longer a menu entry (not in the mockup nav);
  its buttons on Today/All requests remain, and the page highlights All requests. Kept although not in the mockup,
  because they're still used: Support tickets, Contact requests, Product reports, Newsletter, Content, Settings,
  Security, the category/page-attribute SEO pages. The old `/admin` sidebar is unchanged.

## Rebuilt lists and UI audit of every backoffice page (1 Jan 2027, fifth session)

- **Own backoffice views** (controller `index()` picks them with `AdminShell::isBackoffice()`; `/admin` renders its
  old view, byte-identical apart from the CSRF token, checked by rendering both before and after):
  `backoffice.pages.bookings.tours` (Bookings › Tours), `…bookings.requests` (camps and trips, `$kind`),
  `…bookings.vouchers`, `backoffice.pages.customers.index`, `backoffice.pages.listings.index` (All listings).
  Server-side paging (25/50/100), status pills with counts, search and selects: `App\Services\Backoffice\Lists\*`
  (`ListRequest` validates the query, `TourBookingList`, `VacationRequestList`, `CustomerList`; `CollectionPage`
  pages All listings, which is built in PHP from four tables). Shared partials in `backoffice/partials/list/`
  (filters, foot, autosubmit). Tables are `.bo-dtable` (`_lists.scss`): a table from 1100px, a card per row below.
- **Shared with /admin through partials** (so both shells keep the same buttons, modals and scripts):
  `admin/pages/bookings/partials/{row-actions,index-tools}`, `camp-vacation-bookings|trip-bookings/partials/
  {row-actions,index-modals,index-script}`, `voucher-orders/partials/{row-actions,index-modals,index-script}`.
  The scripts bind status dropdowns by wrapper id, so the backoffice views keep `camp-vacation-bookings-datatable`,
  `trip-bookings-datatable` and `voucher-orders-table`. `CampVacationBooking`/`TripBooking::getSourceModel()` now
  caches per instance (it ran one query per helper call).
- **Bugs fixed in both shells:** finance dashboard and analytics loaded a second Alpine from a CDN next to
  Livewire's, so every `x-for` rendered twice (doubled KPI cards, price tiers, country pills) and the CDN script
  threw "Script error."; FAQ list had `</tbody>` inside the loop (DataTables counted 1 of 1) and showed raw HTML
  answers cut mid-umlaut (`Faq::limitanswer()`); Camps and Trips pages were titled "Title" (`camps.title` is a form label).
- **Backoffice-only CSS fixes:** reviews panel styles (were under `.admin-shell` only; now the mixin
  `admin/_reviews-panel.scss`, included by both), page attribute column widths, contact requests and open-for-review
  overflow, DataTables that are still too wide scroll inside their card, `bg-opacity-*` tints (not in Bootstrap 5.0.2:
  the icon squares were solid and hid their icon), icons marked `text-white` on soft buttons, the email catalogue title,
  bare icon actions on the attribute lists, the pager running off the screen on phones (it now wraps and drops the
  "x–y of z" text under 576px).
- **Bugs found in the rebuilt lists themselves (fixed):** phone numbers showed the country code twice ("+49 +49 …")
  when the stored number already started with `+`; All listings' status select showed a raw key (an `array_filter`
  kept the empty `''` key); the action buttons stacked one per row and pushed the tables past the card at 1280–1440px
  (fixed with a min-width on the actions cell, the guide/CaG share split over two lines, tighter padding under 1440px
  and the card layout from 1100px instead of 860px).
- **Cosmetic, left as is:** Guide requests rows use Bootstrap's `table-danger` pink; Country / Region / City pages
  have singular titles.
- **Test changed:** `AdminCreateLinksAndTitlesTest` expected "All bookings" on `/backoffice/bookings`, which is now
  titled "Tour bookings"; it checks the old title on `/admin/bookings` and the new one on the backoffice.
- **Not fixed, needs a decision or data work:** (the CKEditor 4 CDN banner is fixed, see "WYSIWYG editor" below.) Stored data: guide billing
  address "StraÃŸe" (double-encoded), Strategy supply gaps lists the same country under several spellings
  (Germany/Deutschland/deutschland). Finance › Invoices has 12 columns and scrolls sideways inside its card.
- **Blade gotcha:** an inline `@php($x = …)` followed later in the same view by a `@php … @endphp` block swallows
  everything in between (the vouchers view crashed with "Undefined variable $order"). Use block `@php` in new views.
- Tests: `tests/Feature/Backoffice/BackofficeListPagesTest.php`.

## All requests: listing titles and option counts; no New offer with the CRM on (2 Jan 2027)

- **Product column:** the product chip is followed by the listing title (tour, camp or trip, as in the mockup's
  "Product / offer"); the request text stays as the hover text, and cases without a listing show it as before.
  `App\Services\Crm\CaseListingTitles` loads the titles with one query per listing type for the page.
- **Counts in the selects** (product, travel period, source, owner, follow-up): `CaseListQuery::optionCounts()`, each
  under every other filter and the status pills, but not its own select (mockup rule). Wrap-up already had counts.
  Travel and follow-up are one count query per option (5 + 4), product/source/owner one grouped query each.
- **Sales › Offers:** the "New offer" button is hidden while `CRM_ENABLED` is on (D31: offers start from a case; the
  create route still redirects). Shown as before with the CRM off.
- Tests: `Crm/CrmPagesTest::test_list_shows_the_listing_title_and_counts_per_filter_option`,
  `::test_offers_list_has_no_new_offer_button_while_the_crm_is_on`. Not checked in the browser.
- The case search now also looks at listing titles and the request text (see the search audit below).

## Search audit of the backoffice (2 Jan 2027)

Every backoffice menu page (88) was loaded in Chrome and each search box was tried with a word from its first row
and with a nonsense word. Server-side searches were checked against real local rows (scratch test). Fixed:

- **Sales › All requests:** also searches listing titles (tour/camp/trip) and the request text of hand-made cases
  (`CrmCase::scopeSearch`; listing models now come from `ProductType::listingModel()`).
- **Bookings › Tours:** a full name ("Mia Demo") for guest or guide found nothing (first and last name were matched
  separately). `TourBookingList::personLike()`.
- **Bookings › Camps / Trips:** the camp, vacation or trip title is searched; full name too. `VacationRequestList`.
- **Bookings › Vouchers:** `CONCAT(first, ' ', last)` is NULL when the last name is missing, so buyers stored with
  the whole name in the first-name field couldn't be found at all; now `CONCAT_WS`, plus the phone, LIKE escaped.
- **Support tickets:** first name and full name were not searched (last name only). Moved to `SupportTicket::scopeSearch`.
- **All listings:** `strtolower` doesn't lower Ä/Ö/Ü, so "österreich" never matched "Österreich" (and the backoffice
  passed an `mb_strtolower` term against a `strtolower` text). Both sides `mb_strtolower` now, both shells.
- **Page attributes (en/de):** `new DataTable(...)` threw (the loaded DataTables 1.10 has no global constructor), so
  the 64-row table had no search. Now `$('#…').DataTable()`; same fix in the unrouted old settings views, guarded by
  `BackofficeSearchTest::test_admin_views_set_up_data_tables_through_jquery`.

Working as is: every DataTables search (guides, guidings, rental boats, accommodations, special offers, camps, trips,
reviews, contact requests, product reports, email logs, blog, FAQ, settings attributes, invoices), offers, customers,
newsletter, guide analytics, email catalogue. Pages with no search at all: destination hub, vacation reviews/testimonials, monthly highlights, guide certificates/billing, guide
requests, finance dashboards, terms. Not checked: guide analytics' second search ("Guides needing attention", in a
tab that wasn't open), the security IP lookup (no data), FAQ offers / gift voucher and fishing equipment (empty tables).
The old `/admin` header's mobile search box does nothing (no handler); the backoffice header has none.
Tests: `tests/Feature/Backoffice/BackofficeSearchTest.php`, `Crm/CrmPagesTest::test_search_finds_cases_by_listing_title_and_request_text`.

**Category search (2 Jan 2027, later):** Category › Countries, Regions, Cities, Methods and Target fish have a
server-side search (`?q=`, kept through the pager): countries/regions/cities by name, slug, country code or the
country/region they belong to (`CategoryEntity::scopeSearch`), methods and target fish by German or English name
(`App\Traits\SearchableByName`). Form: `admin/pages/category/partials/list-search.blade.php`, both shells.
Test: `BackofficeSearchTest::test_category_lists_search_by_name_slug_and_parent`.

## WYSIWYG editor: CKEditor 4 → Jodit (2 Jan 2027)

- **Why:** CKEditor 4.17.1 from `cdn.ckeditor.com` showed a "this version is not secure" banner in every admin
  editor (4.x LTS needs a paid licence; CKEditor 5 and TinyMCE 7 are GPL with a licence key and premium upsells).
  **Jodit 4** (MIT, `jodit@4.22.5`, exact pin in `package.json`) is free without a key.
- **Self-hosted, loaded on demand:** `public/vendor/jodit/jodit.fat.min.{js,css}` (all plugins and languages; `mix.copy`
  in `webpack.mix.js` refreshes them on a Mix build). Every admin page loads only the small adapter
  `public/assets/admin/js/rich-editor.js` (`admin.layouts.includes.scripts`, with the asset URLs and the
  `admin.rich_editor.*` copy as `data-*` attributes); Jodit (~860 kB) is fetched on the first `RichEditor.replace()`.
  Nothing comes from a CDN at run time: the source view is a plain textarea (Jodit's default loads Ace from cdnjs) and
  its HTML formatter is ours (Jodit's default loads js-beautify from cdnjs).
- **Adapter classes:** `AssetLoader` (one load per page), `Messages` (server copy), `HtmlFormatter` (stored HTML like
  CKEditor wrote it: one block per line, list items/rows indented, `<pre>` untouched; empty editor → `''`; removes
  Jodit's temporary wrappers and attribute-less `<span>`s; hooked into Jodit's `afterGetValueFromEditor`, so the
  textarea Jodit keeps in sync already holds the clean HTML), `EditorConfig` (CKEditor 4 standard toolbar and
  `removeButtons` names), `StylesControl` (CKEditor's Styles dropdown), `PasteTextControl`, `WordListCleaner`,
  `ContentCheck`, `DraftStore`, `TypingShortcuts` (see "Beyond CKEditor" below), `RichEditorInstance`, `RichEditorRegistry` (`window.RichEditor`:
  CKEditor 4's `replace/instances/on('instanceReady')`). Before Jodit has loaded an instance answers from its
  textarea and queues `setData()`/`on()`, so page scripts never wait. A `required` textarea is validated by the
  adapter (the hidden textarea would block the submit without a message).
- **Parity with CKEditor 4 standard (checked in the 4.17.1 build itself):** its 29 controls: cut, copy, paste,
  paste as plain text, paste from Word (automatic in Jodit, no button), undo/redo, spell check (SCAYT → browser spell
  check), link, unlink, anchor, image, table, horizontal line, special character, maximize, source, bold, italic,
  strike, remove format, numbered/bulleted list, indent/outdent, block quote (in Format as "Quote"), Styles, Format,
  About (dropped). Format = CKEditor's `format_tags` `p;h1;h2;h3;h4;h5;h6;pre;address;div` with the same labels
  (Normal, Heading 1–6, Formatted, Address, Normal (DIV)) plus Quote, shown as a text box with the current value and
  a preview list. Styles = CKEditor's default set (Italic Title, Subtitle, Special Container, Marker, Big, Small,
  Typewriter, Computer Code, Keyboard Phrase, Sample Text, Variable, Deleted Text, Inserted Text, Cited Work, Inline
  Quotation); the magazine uses Inserted Text (22 articles), Formatted (54) and anchors (55). Extra in Jodit:
  underline, sub/superscript, alignment, find, word count, nofollow / new-tab in the link dialog, table cell
  merge/split popups, image properties (alt text). Writing area height = CKEditor's (default 200px, `height` option
  means the same). The writing area gets neutral typography (CKEditor edited in an iframe with its own CSS).
- **Beyond CKEditor (added later on 2 Jan 2027), all in the browser, no server or paid service:**
  - **Content check** (`ContentCheck`, status bar): heading outline, reading time (from 150 words), and "n hints" that
    open a list; a click on a hint selects the element. Hints: H1 in the content, skipped heading level, image without
    alt text, link without address, `http://` link, link to our own site with `?parameters` (the SEO rule in
    `CLAUDE.md`), vague link text ("hier", "click here", "mehr" …). On real content it found internal links with
    `?parameters` in a magazine article and three "hier" links in the terms. Never blocks saving.
  - **Draft recovery** (`DraftStore`): unsent text is kept in the browser's localStorage per page path + field; the
    next visit shows "Unsaved text from … was found" with Restore / Discard (never restores by itself). Cleared on
    submit or when the text equals what the page loaded; dropped after 7 days. Off inside pop-ups (the reply modals
    are reused for different people) and once a page script loads other content with `setData()` (category locale
    switch, vacation edit). Option `draft: false` turns it off for one editor.
  - **Typing shortcuts** (`TypingShortcuts`) at the start of a paragraph: `#`–`######` + space → Heading 1–6,
    `-`/`*` → bullet list, `1.` → numbered list, `>` → quote. Ctrl+Z undoes.
  - **Web / Google Docs paste** (`defaultActionOnPaste: 'insert_clear_html'`): keeps headings, lists, bold, links,
    tables; drops fonts, sizes, colours, classes (as CKEditor's content filter did). Google Docs test: CKEditor
    `h2 p strong a ul li`, Jodit the same.
  - **Starts when visible:** editors in closed pop-ups, hidden tabs or far down the page mount when they come into
    view (IntersectionObserver, 600px margin); before that the textarea answers. Checked: the contact reply editor
    mounts on opening the modal, with the exact 260px height.
  - Jodit's own find box also replaces (CKEditor standard had no find at all).
  - **Image upload** (`ImageUpload` in the adapter → `POST {admin|backoffice}/editor/images`,
    `EditorImageController` → `EditorImageUploadService`): the image dialog's Upload tab, drag & drop and pasting
    an image file. JPEG/PNG/WebP only (GIF would lose its animation, SVG can carry scripts), max 10 MB and 10 files,
    60 requests a minute. Stored as WebP (quality 82, scaled down to 1600px wide, never up) on the upload storage
    (DO Spaces in production) at `editor-images/{Y}/{m}/{readable-name}-{random}.webp`; the readable name comes
    from the file name ("Äsche Schweden.JPG" → `aesche-schweden-…`), for image search. Inserted with
    `width`/`height` (no layout jump), `loading="lazy"`, `max-width:100%; height:auto` and `alt=""`; the image
    properties open at once for the alt text, and the content check keeps counting images without it. Errors
    (wrong type, too big, expired session/CSRF) show in the editor and nothing is inserted; never base64 in the
    content. Settings in `config('media_storage.editor_images')`. Not a `sitewide_folders` entry on purpose: the
    orphan image scan doesn't read HTML content and would delete them. Deleting an image from the text leaves the
    file on Spaces (no cleanup yet). Checked in a bench with a stub endpoint (paste, drop, Upload tab, GIF refused,
    419); PHPUnit `EditorImageUploadTest` covers the server with fake storage. **Not checked: a real upload from
    cag.local**, because the local `.env` writes into the production bucket prefix.
  - **Our pages in the link dialog** (`LinkList` → `GET {admin|backoffice}/editor/links`, `EditorLinkController` →
    `EditorLinkIndex`): Jodit's own link dialog (Jodit 4.22 `link.list` + `suggestFromText`). The URL field's
    dropdown lists our pages with their type in grey (Tour, Camp, Reiseziel, Touren · Land, Magazin …), filters as
    you type, and "Suggested" / the hint under the field offer the pages that share words with the selected text
    (German filler words like "hier", "mehr", "über" ignored). The pages are exactly the sitemap's: the index runs
    the sitemap contributors (`SitemapEntry` got an optional `label`, never written to the XML), so only
    indexable, canonical, parameter-free, inventory-gated URLs are offered, plus contact/AGB/privacy/imprint.
    Pages on both domains are linked by path (`/guidings/offer/…`, works in DE and EN text); magazine and guide
    articles of one domain only get their full address and show the domain. Labels follow the admin language.
    About 1,120 pages; cached with `Cache::flexible` (fresh 1 h, served stale up to a day while rebuilding; cold
    build ~3 s locally), browser-cached 5 min, loaded once per page view when a link dialog first opens. Checked in
    the local backoffice: "pike fishing in Sweden" suggested a Swedish camp and tours; picking one wrote
    `<a href="/guidings/offer/…">pike fishing in Sweden</a>`, content check clean.
  - The adapter and Jodit script tags now carry `?v={filemtime}`: without it staff kept the old editor after a
    deploy (seen locally: the browser ran the cached adapter).
- **SEO hint:** the status bar lists the headings (`Headings: H2 × 3, H3 × 5`) and warns in plain words when the
  content has an H1 (the page title is already the H1, see the design system) or skips a level (H2 → H4). H1 stays
  available in Format, as in CKEditor; the hint never blocks saving.
- **Side-by-side smoke test** (scratch page with CKEditor 4.17.1 from its CDN next to Jodit through the adapter, real
  content from the local DB):
  | Check | CKEditor 4.17.1 | Jodit + RichEditor |
  |---|---|---|
  | Load, cold cache | 9 requests to cdn.ckeditor.com, ready ≈ 415 ms | 2 local files (≈ 1 MB, gzip less), ready ≈ 135 ms |
  | Load, warm cache | ready ≈ 75 ms | ready ≈ 110 ms |
  | Terms section (21 kB) round trip | text, tags, attributes unchanged; 42 ms | unchanged; 8–34 ms |
  | Magazine article (8.6 kB, pre/ins/anchors) | unchanged; 38 ms | unchanged; 5–10 ms |
  | Word paste (bold, fake bullets, italics) | `p strong ul li li p em` | same structure (Jodit's "Clean" action + bullet-glyph cleanup) |
  | Pasted `onerror`, `<script>`, `onclick`, `javascript:` link, `javascript:` iframe | handlers/script removed, **`javascript:` href kept** | all removed, `javascript:` href neutralised; no handler ran in either |
  | Empty editor value | `''` | `''` |
  | Undo, H2 via Format, Inserted Text style | ✓ | ✓ |
  | "Not secure" banner | shown | none |
- **Checked in the real admin (Chrome):** FAQ create, contact-request reply modal (link dialog inside the modal; empty
  required reply stops with "Please fill in this field." and the page's own submit handler doesn't run), methods
  editor (two instances, autosave bound before Jodit loaded, no autosave POST from clicks), terms section 2 round
  trip, vacations add modal (opened twice: one editor), a page without editors (customers) fetches no Jodit.
  Not checked in the browser: the vacations modal's dynamic `.ckeditor-dynamic` rows, trip form step 4, camp/trip
  reply modals, blog/newblog threads, category dynamic-form/form, a real save of any form, the German admin UI
  (the copy is covered by `RichEditorTest`).
- Removed: the CKEditor 5 v34 CDN tag on blog/newblog edit (loaded, never used). The unrouted `backend/forms/*` views
  load the adapter themselves. The guide-side Trix editor (`livewire/*edit-guiding`, Trix 1.3.1 from cdnjs) is
  separate and unchanged.
- Test: `tests/Feature/Backoffice/RichEditorTest.php` (no CKEditor anywhere, files self-hosted, no CDN URLs in the
  adapter, lazy loading in both shells, copy in en + de with the same keys).
