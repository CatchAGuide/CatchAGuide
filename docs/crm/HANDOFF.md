# Sales CRM and the new backoffice: handover (state on 1 Jan 2027)

Branch `feature/crm` (from `origin/feature/guide-area-profile`; upstream unset on purpose, nothing pushed).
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
