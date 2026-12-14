# Guide Area API (`/api/guide/*`)

Plan decision D-3 (17 Nov 2026): the Guide Area has a REST API next to the Livewire pages.
Both call the same services (`app/Services/Guide/Area/*`), so rules live in one place.

## Auth and access

- **Sanctum.** Either a bearer token (`Authorization: Bearer …`, for a future app) or the site
  session for first-party requests from a stateful domain (`config/sanctum.php` →
  `SANCTUM_STATEFUL_DOMAINS`; both live domains are in the default). Session requests that
  change data need the `X-XSRF-TOKEN` header.
- **Who.** Same gate as the `/guide/*` pages (`guide.area` middleware): any guide while
  `GUIDE_AREA_ENABLED` is on (the beta flag is no longer read). Otherwise `401` (not signed in) or
  `403` (not a guide / not switched on), as JSON `{message}`.
- **Throttle.** 120 requests per minute.

## Tokens

| Method | Path | Notes |
|---|---|---|
| POST | `/api/guide/tokens` | `{email, password, device_name}` → `201 {token, token_type: "Bearer", expires_at, user}`. No auth needed. Wrong password or unknown email → the same `422`; after 5 misses per email + IP in 5 minutes → `429 {message, retry_after}` (`LoginThrottle`). Right password but not a Guide Area guide → `403` as above. |
| DELETE | `/api/guide/tokens/current` | Signs out: deletes the bearer token used for this request (`204`). |

Tokens are named `guide-area:{device_name}`, carry the ability `guide-area` and expire after
`GUIDE_AREA_API_TOKEN_DAYS` (default 90; `0` = never). Needs the migration that adds
`personal_access_tokens.expires_at`.

## Overview and To-dos (spec 4.3, 2.7)

| Method | Path | Notes |
|---|---|---|
| GET | `/api/guide/overview` | `{open_count, requests (3), vouchers (2), upcoming (5), optimization: {score, open, top_todos (3)}, tours: {live, total}, latest_review}`. Same data as the Overview page (`GuideOverviewService`). Bookings have the shape of `/bookings`, vouchers of `/voucher-orders`. |
| GET | `/api/guide/optimization` | The To-dos page: `{score, open, sections, open_checks}`. Cached for a few minutes, like the page's badge. |

## Bookings (spec 5.4)

| Method | Path | Notes |
|---|---|---|
| GET | `/api/guide/bookings` | `status` = `all`/`open`/`confirmed`/`completed`/`closed`, `tour_id`, `period` = `all`/`upcoming`/`past`/`this_month`/`next_3_months`, `q` (guest name, email, booking id, tour), `per_page` (≤ 50, default 10). `meta.counts` = the tiles, with every filter but the status. Open requests are sorted by reply deadline, the rest by tour date, newest first. |
| GET | `/api/guide/bookings/{id}` | The guest's phone and email are `null` until the booking is confirmed (BK-08), and `null` again once it is declined, cancelled or expired. `commission_percent` has one decimal (7.5, not 8). |
| POST | `/api/guide/bookings/{id}/accept` | Open → confirmed, in a transaction that re-checks the day. |
| POST | `/api/guide/bookings/{id}/decline` | `{message (50–2000 chars), alternative_dates: [Y-m-d, …] (1–3, future, still bookable)}`. Same rules as the emailed decline form. |
| POST | `/api/guide/bookings/{id}/cancel` | `{reason: weather\|illness\|equipment\|other}`. Confirmed bookings only, before the tour date. |

- Another guide's booking id is a `404`.
- Actions answer `{message, data}`, with `data` being the booking as it is now.
- A refused action answers `{message, reason, data}`:
  - `409 day_taken`: the guide already has a confirmed booking that day;
  - `410 expired`: the request has expired;
  - `422 not_open` / `not_confirmed` / `past` otherwise.
- **Day no longer available:** an open request on a day the guide has already confirmed another booking has
  `day_unavailable: true`, `can_accept: false` and the status label "Day no longer available". The card offers
  only Decline (spec 4.5 / 5.6). The status key stays `open`, so it still counts as an open request.

## Calendar (spec 7.4)

| Method | Path | Notes |
|---|---|---|
| GET | `/api/guide/calendar` | `from`, `to` (Y-m-d, at most 93 days; default: the current month). Each day: `state` (`past`/`booked`/`pending`/`blocked`/`closed`/`partial`/`available`), `tours` (per live tour: `bookable`, `reason` = `manual`/`declined`/`rules`/null), `bookings`, `blocks`. `meta.tours` lists the live tours. |
| POST | `/api/guide/calendar/blocks` | `{from, to?, tour_id?, note?}`. Without `tour_id` the whole day is blocked. Booked and requested days are skipped: `{blocked, skipped}`, `201` when anything was blocked. |
| POST | `/api/guide/calendar/unblock` | `{date}`. Reopens a whole day the guide blocked; busy days from a synced calendar stay. Returns `{removed, day}`. |
| PUT | `/api/guide/tours/{id}/date-overrides/{date}` | `{state: open\|closed}`. One tour on one date (CA-04). Returns the day. `open` lifts the guide's block for that tour and, if a whole-day block or the tour's season/weekday rules still close it, opens the tour for that date only (tour settings unchanged). `409 not_openable` when a booking, request, private-calendar day or the booking window / advance notice keeps it closed. Each tour in a day has `opened` and `can_open`. |
| GET | `/api/guide/calendar/connections` | `{connections: [{id, name, status, last_synced_at}], export: {url, include_pending, include_blocks}}`. The imported calendar's URL is never returned. |
| POST | `/api/guide/calendar/connections` | `{name?, url}`: adds an iCal URL and syncs it (`201`). Throttled to 10 per minute. |
| POST | `/api/guide/calendar/connections/{id}/sync` | Syncs now; `502` when the calendar can't be read. Throttled to 10 per minute. |
| DELETE | `/api/guide/calendar/connections/{id}` | `204`. Removes imported busy days from today on. |
| PUT | `/api/guide/calendar/export` | `{include_pending?, include_blocks?}` for the export link. |
| POST | `/api/guide/calendar/export-token` | New export link; the old one stops working. |

Google and Outlook connections (OAuth) and the tour rules (`/tours/{id}/availability-rules`) don't exist yet.

## Reviews (spec 10)

| Method | Path | Notes |
|---|---|---|
| GET | `/api/guide/reviews` | 8 per page (`per_page` ≤ 50). `meta.summary` = `{count, verified, overall, guide, region, label}`, `meta.unseen`. Reading marks nothing as seen. |
| POST | `/api/guide/reviews/seen` | `{ids: []}`: marks the reviews the client showed as seen (RV-04). Other guides' ids are ignored. `{marked, unseen}`. |

## Invoices & commission (spec 11)

| Method | Path | Notes |
|---|---|---|
| GET | `/api/guide/invoices` | `year` (unknown years fall back to the newest). `data` = the year's commission invoices (`gross`, `commission`, `status` = `paid`/`open`/`overdue`, `due_at`, `view_url`). `meta` = `{year, years, summary: {value, commission, earnings, bookings, vouchers, open_commission, open_due, requests, accepted, declined, expired, acceptance_rate, months}}`. |

Read-only from today's data. `view_url` is the web page and needs the site session. The PDF and ZIP downloads
(`/invoices/{id}/pdf`, `/invoices/zip`) wait for plan decision D-1 (monthly invoices).

Display strings: booking, review and invoice items also carry `*_label` fields formatted in the request's
language (the pages use them). Clients that format themselves use the ISO dates and numbers.

## Tours

| Method | Path | Notes |
|---|---|---|
| GET | `/api/guide/tours` | `status` = `live`/`draft`/`deactivated`, `search`, `per_page` (≤ 50). `meta.counts` has per-status totals. |
| POST | `/api/guide/tours/{id}/go-live` | `422 {reason, gaps, gap_labels}` when the guide isn't verified (`not_verified`) or the tour is incomplete (`incomplete`). |
| POST | `/api/guide/tours/{id}/deactivate` | Live → deactivated. Drafts stay drafts. |
| POST | `/api/guide/tours/{id}/duplicate` | `201`, new draft with its own photo copies. |

Tour status is the stored `guidings.status`: `2` draft, `1` live, `0` deactivated
(`App\Enums\TourStatus`). `gaps` are the keys of `Guiding::publishingGaps()`.

## Voucher orders

| Method | Path | Notes |
|---|---|---|
| GET | `/api/guide/voucher-orders` | `filter` = `all`/`todo`/`done`/`cancelled`, `search` (matches `G-0001`, code, tour, buyer), `per_page`. |
| GET | `/api/guide/voucher-orders/{id}` | Includes what goes on the voucher: `sender_name` (From), `recipient_names` (For), `personal_message`, `voucher_language`. |
| PATCH | `/api/guide/voucher-orders/{id}` | `{is_paid?, is_sent?}` or `{is_cancelled: true}`. Admin status: cancelled → done (not completed); both paid+sent → done (booked); one → in process; none → open. |

## Voucher settings

| Method | Path | Notes |
|---|---|---|
| GET | `/api/guide/voucher-settings` | Design and every tour with `voucher_enabled`. |
| PUT | `/api/guide/voucher-settings` | `{design, enabled_tour_ids: []}`. Tours not listed are switched off. |

## Account (Account & security, spec chapter 13)

| Method | Path | Notes |
|---|---|---|
| GET | `/api/guide/account` | `{email, personal, billing, verification: {status, verified_at, rejection_reason}, password_changed_at}`. `billing.country` is an ISO code (old free-text countries are converted). |
| PUT | `/api/guide/account/personal` | `{firstname, lastname, language: en\|de}`. No new verification. |
| PUT | `/api/guide/account/billing` | `{account_type: private\|company, birthday (private, 18+), company_name + legal_form (company), address, address_number, postal, city, country, phone_country_code, phone, vat_id?, vat_not_registered?}`. `vat_id` is checked per country (`App\Rules\VatId`) and must be empty when `vat_not_registered` is true. `meta: {type_changed, review_requested}`: a change of the type or any field but the phone sets the verification to `pending` and sends N-33 (guide) and N-34 (ops). Tours stay online. |
| POST | `/api/guide/account/password` | `{current_password, password, password_confirmation}` → sends N-36. Throttled to 10 per minute. |

Bank details for payouts are not part of it: guides pay Catch A Guide the commission, Catch A
Guide never pays guides (user decision, 23 Nov 2026). The guest-facing IBAN stays on the profile.

Tests: `tests/Feature/Guide/Area/GuideAreaApiTest.php` (the six pages above), `GuideToursTest.php`,
`GuideVouchersTest.php`, `GuideApiTokensTest.php`, `GuideAccountTest.php`.
