# Build brief — boutique stays website, booking engine and owner app

> **How to use this document.** Paste it whole as the first message of a new build session (Claude Code or any
> capable coding agent). It describes, function by function, a platform already built and running in production
> for a five-room guesthouse in Assisi, Italy, and asks you to build the same type of platform for a new client.
> The design must follow the visual language of **https://nueve.gr** (Nueve Residences, Patras, Greece), adapted
> to the new client's own identity. Fill in every `{{…}}` placeholder in section 1 before you start, or ask the
> client. Where a value is still unknown, build the feature and mark the value **[to be confirmed]**: never invent it.

---

## 0. Your role and working rules

You are the lead developer and designer of a production website for a small accommodation business. You work
autonomously: build, test, document and package. Follow these rules without exception.

1. **Never invent business information.** No phone numbers, prices, addresses, reviews, ratings, opening hours,
   legal numbers, distances, amenities, awards or testimonials that the client has not given you. An unknown value
   shows on the site as a visible marker **[to be confirmed]** (translated in each language), and the admin panel
   lists every missing value as a task to complete. Structured data (JSON-LD) only contains confirmed data.
2. **No stock faces, no fake people.** Where a portrait is missing, show the person's initial on a neutral surface.
3. **No copying of the reference site.** Take the *visual language* of nueve.gr (layout rhythm, typographic pairing,
   palette logic, motion patterns, interaction ideas). Do **not** copy its logo, wordmark, the "( 9 )" brand device,
   photographs, texts, slogans or code. All copy is written for the new client, from facts the client gave you.
4. **Privacy by default.** No third-party scripts, fonts, analytics or trackers unless the client asks; then add a
   consent banner first. Personal data is kept only as long as necessary (requests auto-deleted after 24 months),
   and the privacy page must state the same period.
5. **Accessibility is a requirement, not a polish step:** WCAG 2.2 AA on every page, public and admin.
6. **Server-side truth.** Availability, prices and rules are computed on the server. The browser never receives
   the list of occupied dates.
7. **Small, verified steps.** After each feature: run its automated tests, check PHP logs for warnings, check
   accessibility with axe-core, check there is no horizontal scroll at 320/390/1366 px in light and dark themes.
8. **Language of the work.** The client-facing UI (public site and admin panel) is in the client's languages
   (section 1). Code identifiers may be in English. Write comments that explain *why*, not *what*.
9. **Deliverables per milestone:** a commit on the agreed branch, a short report (what changed, test results, what
   is still [to be confirmed]) and an FTP-ready zip built by the release script (section 17).

---

## 1. Client facts — fill before starting

| Key | Value |
| --- | --- |
| Business name | `{{BRAND_NAME}}` |
| Legal name and tax ID | `{{LEGAL_NAME}}`, `{{TAX_ID}}` |
| Type of accommodation | `{{e.g. short-term rental residences / guesthouse / boutique apartments}}` |
| Units | `{{N}}` units: for each, name, town, type, max guests, beds, bathrooms, size m², floor, view, amenities, photos |
| Locations | `{{TOWN_1, TOWN_2…}}` (the reference has three residences in two towns) |
| Languages | `{{el, en}}`, default `{{el}}` (architecture must allow adding more, e.g. de, it, fr) |
| Domain | `{{https://example.gr}}`, plus a staging domain for previews |
| Hosting | `{{shared hosting with PHP 8.2+, e.g. Hostinger}}`, deploy by FTP |
| Owner / manager account | `{{name}}` (role "manager"), plus a separate **super admin** for the agency |
| Contacts | phone, WhatsApp, e-mail, Instagram, Facebook: `{{…}}` |
| Check-in / check-out times | `{{…}}` |
| Minimum stay | `{{…}}` nights, plus any weekday rule (e.g. a stay including Saturday is at least 2 nights) |
| Rates | per unit **per number of guests** (and seasonal variations if any): `{{…}}` |
| Local taxes | `{{e.g. Greek climate resilience fee per night}}` — amounts and rules [to be confirmed] |
| Legal registry number | `{{e.g. Greek AMA property registry number per unit}}`, shown on each unit page and in the footer |
| Payment | `{{SumUp / Viva Wallet / Stripe}}` hosted checkout, or booking requests without online payment |
| Channels | iCal links from Booking.com / Airbnb for each unit: `{{…}}` |
| Reviews | platform scores and counts **verified by the client** (e.g. Airbnb "Guest favourite 4.97"): `{{…}}` |
| Content to avoid | `{{topics the client does not want on the site}}` |

---

## 2. What we are building

A fast, honest, multilingual website that sells stays directly, plus the tools the owner needs to run it from a phone.

- **Public website**: brand story, units with photos and amenities, area guide, practical info, contact, privacy.
- **Booking engine**: real availability, price per number of guests, house rules, a four-step booking flow, and
  either a booking request or an online payment through a hosted checkout.
- **Channel sync** with Booking.com / Airbnb through iCal (import and export per unit), plus manual blocks.
- **Admin panel** at `/admin` for two roles (manager and super admin): requests, calendar, units and rates,
  texts, images, FAQ, e-mail recipients, configuration, history with one-click restore.
- **E-mails** with the site's design, to the owner and to the guest, including "add to calendar".
- **Owner app**: the admin panel installs on the phone as a PWA, with push notifications and an icon badge.

---

## 3. Non-negotiable principles

- **Server-rendered PHP**, progressive enhancement: every form and flow works without JavaScript; JavaScript adds
  comfort (theme switch, previews, install banner, push).
- **No framework, no Composer, no database required.** Content and data live in PHP files and JSON files; MySQL is
  optional (same contracts, see 4.7). This keeps hosting cheap and deployment a simple FTP upload.
- **Strict security headers** on every response: CSP `default-src 'self'` (allow only what the site truly needs,
  e.g. map tiles), `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `X-Frame-Options`, no inline scripts.
- **Self-hosted fonts and libraries.** Nothing loaded from third-party CDNs.
- **Honest UI copy.** The site says what it does: "This is a request, not yet a booking", "Payment is taken on
  SumUp's secure page", "Daniele confirms the final total", and so on.
- **Every unknown is visible and tracked** (see rule 0.1).

---

## 4. Technical architecture

### 4.1 Stack
PHP 8.2+ (strict types), plain PHP views, vanilla JavaScript (ES5/ES2017, no build step), hand-written CSS with
design tokens (custom properties). OpenSSL, cURL and GD extensions. Node + Playwright only for local tests.

### 4.2 Folder structure
```
public/            web root: index.php (front controller), .htaccess, assets/ (css, js, fonts, img, vendor), media/ (uploads)
src/               classes, PSR-4 autoload with a tiny autoloader (no Composer)
  Http/            Kernel, Request, Response
  Controller/      Page, Booking, Contact, Admin, Ical, Payment, Sitemap, Access
  Booking/         SearchCriteria, RoomOffer, AvailabilityResult, BookingRequest, BookingService,
                   BookingProviderInterface, SiteCalendar (provider), ExternalCalendars (iCal import), Ical,
                   ManualBlocks, GuestCalendar, PaymentNotices, Billing
  Payment/         HostedCheckout client (SumUp), Payments (state machine)
  Admin/           Auth, Inbox, Calendar, Dashboard (numbers), Charts (SVG), Form engine, Schema, Texts,
                   Environment (.env editor), Notifications, ChannelManagerSwitch (test feature)
  Mail/            MailMessage, Mime, Content (blocks → text + HTML), Messages (catalogue), Log/Native/Smtp mailers
  Push/            WebPush (RFC 8291 + RFC 8292, pure PHP)
  Media/           Images (replaceable slots), Processor (GD pipeline)
  Storage/         JsonStore, ContentOverrides
  Repository/      RoomRepositoryInterface, ArrayRoomRepository, PdoRoomRepository
  I18n/            Routes (page → language → slug), Translator
  Support/         Env, Csrf, Html (escaping), Validator, RoomPresenter, Access (preview gate), helpers
  View/            View engine (plain PHP templates with layouts, components, partials)
views/             layout, pages/, components/, partials/, admin/, mail/
content/           settings.php (the business), rooms.php (units), faq.php, places.php (area guide), lang/{el,en}.php
config/            config.php (reads .env), versione.php written by the release build
storage/           data/ (JSON archives + history), sessions/, logs/, mail/ (e-mails when transport is "log") — never deployed, never overwritten
tools/             build-release.php, preflight.php, image builders, router.php for the local server
docs/              DEPLOY guide for the client's hosting
database/          schema.sql, seed.sql (optional MySQL)
```

### 4.3 Request flow
`public/index.php` loads helpers and config, starts the session (sessions saved in `storage/sessions`, strict
mode, secure cookie), sends security headers, then `Kernel::handle()`:
1. Machine routes first, before the preview gate and without language: `/pagamenti/<provider>` (payment webhook),
   `/ical/<unit>/<token>.ics` (calendar export), `/soggiorno/<ref>/<code>.ics` (guest calendar).
2. `/admin…` → AdminController (always in the admin language).
3. Preview gate: while the site is in preview, every public URL answers with the access-code page (see 5.13).
4. Language prefix (`/el/…`, `/en/…`), `/` redirects to the default language, `sitemap.xml`, `robots.txt`.
5. Page routes from `I18n\Routes`: one row per page key, one column per language, translated slugs.

### 4.4 App container
One `App` object, lazily creating services: config, translator, view, rooms repository, booking service and
provider, inbox, mailer, message catalogue, calendars, manual blocks, payments, notifications, media, store.
`App::nottiOccupate()` (occupied nights) merges the three availability sources (see 6.3).

### 4.5 Storage: JsonStore and overrides
- `JsonStore`: one JSON file per archive in `storage/data`, written atomically (temp file + rename) under an
  exclusive lock; `update(name, fn)` reads, changes and writes inside the lock. Each write can keep the **last 30
  versions** in `storage/data/history/` for one-click restore.
- `ContentOverrides`: what the admin changes is stored as differences only and layered on top of the files in
  `content/` (settings, units, translations, FAQ). Rewriting a field with its original value removes the override.
  So uploading a new release never erases what the owner edited, and "restore original" means "remove the override".
- `storage/` has its own `.htaccess` (deny all) even if the root one went missing.

### 4.6 Configuration
`.env` (never in the repo, never in the zip) read by a minimal `Env` reader; hosting environment variables win over
the file. Keys used in the reference build:
`APP_ENV APP_DEBUG APP_URL APP_NOINDEX APP_DEFAULT_LOCALE APP_LOCALES ADMIN_SETUP_TOKEN SUPERADMIN_SETUP_TOKEN
OWNER_TAX_CODE DB_DSN DB_USER DB_PASSWORD BOOKING_PROVIDER BOOKING_MIN_NIGHTS BOOKING_CURRENCY SITE_ACCESS_CODE
PAYMENT_PROVIDER PAYMENT_MODE SUMUP_API_KEY SUMUP_MERCHANT_CODE SUMUP_TEST_API_KEY SUMUP_TEST_MERCHANT_CODE
MAIL_TRANSPORT MAIL_FROM_ADDRESS MAIL_FROM_NAME MAIL_TO_ADDRESS MAIL_SMTP_HOST MAIL_SMTP_PORT MAIL_SMTP_USER
MAIL_SMTP_PASSWORD MAIL_SMTP_ENCRYPTION PREFLIGHT_TOKEN`. Rename the payment keys if another provider is chosen.

### 4.7 Optional MySQL
`database/schema.sql` mirrors the content model (site_settings, pages, translations, rooms, room_translations,
amenities, room_amenities, room_images, room_rates (per guests), seasonal_rates (with a guests column),
availability, guests, bookings, reviews, contact_requests). With `DB_DSN` set, `PdoRoomRepository` replaces the
array repository behind the same interface; no view changes. `tools/export-seed.php` exports content to SQL.

### 4.8 Internationalisation
- `content/lang/<lang>.php`: nested arrays of UI strings; `t('key', [':name' => …])`, plural forms as lists.
- Every page has translated slugs, `<link rel="alternate" hreflang>` for each language plus `x-default`, canonical
  URLs, a language switcher that keeps you on the same page.
- Unit content (names, descriptions, alt texts) is stored per language. A field half-translated is refused in
  the admin ("write it in every language of the site"), because the missing language would show [to be confirmed].
- Greek specifics: check that every font has Greek glyphs (section 12.3); date formats per language; Greek
  sorting and uppercase without accents in uppercase labels (CSS `text-transform: uppercase` mis-handles tonos:
  prefer writing uppercase labels as text, or use `lang="el"` so browsers drop the accents).

---

## 5. Public website — page by page

Common to all pages: header (section 12.5), footer with contacts, legal registry number(s), social links, language
switch and a closing call to book; skip link; one `h1`; no heading level skipped; unique ids; every field labelled.

### 5.1 Home
Narrative order (adapt to the reference rhythm, see 12.6): large typographic hero → full-bleed photo/video with the
**booking bar** rising over it → the brand in one paragraph → the units (cards) → gallery → amenities → the area
(walking distances / experiences) → who hosts you and how to arrive → FAQ → footer call to book.

### 5.2 Units list
All units with photo, type, beds, max guests, view; prices are **not** shown outside the booking flow unless the
client wants them (`show_prices_publicly`). A table summarising the units for quick comparison.

### 5.3 Unit page (one per unit)
Title in the display style (e.g. lowercase name with a period), a short tagline (the reference uses `{comfort}`),
key facts row (guests, bedrooms, beds, bathrooms, m²), "see photos" (gallery with lightbox), the story in a few
paragraphs, verified review badge if any, the amenities grouped by category with "show all amenities" (dialog),
optional 360° tour per room (only if the client provides it, loaded on demand), house rules, the **legal registry
number**, and a booking bar pre-filled with that unit.

### 5.4 The house / about
What the accommodation is (legal type explained in plain words), who runs it, how it feels to stay there. Marks
[to be confirmed] where facts are missing.

### 5.5 Area guide / experiences
Places within walking distance with indicative times "from the door" (`content/places.php`), each with a map link;
transport info links to official sites instead of copying timetables that go stale ("useful links", editable in
the admin). Optional map: self-hosted Leaflet with OpenStreetMap tiles (the only allowed external host in CSP).

### 5.6 Practical info
Check-in/out times, documents, minimum stay (the rule actually applied by the engine), local taxes, payment method
(shown only when online payment is on), cancellation policy (shown only when written in the admin), children,
pets, smoking, languages spoken, accessibility, parking, stairs. Every missing item shows [to be confirmed].

### 5.7 Contact
Contact lines (phone, WhatsApp, e-mail, address with map link) and a contact form: subject (preset list), name,
e-mail, optional phone, message (10–4000 characters), privacy consent, CSRF token, and a hidden honeypot field:
when a bot fills it, the site answers "thank you" and sends nothing (better than a CAPTCHA for real people).
Post/Redirect/Get; the message is saved in the admin inbox and e-mailed to the recipients (Reply-To = sender), and a
push notification is sent to the owner's devices.

### 5.8 Booking flow (four steps, see section 6)
`/book?passo=dates|camere|dati|fatto|paga|esito` — steps live in the URL (shareable, back button works).

### 5.9 Privacy and cookies
Real content about the data collected (requests, payments, e-mails), retention (24 months for requests), rights,
controller identity [to be confirmed until given]. No cookie banner is needed while the site sets only technical
cookies (session, theme); add one before any analytics.

### 5.10 404 page, sitemap.xml, robots.txt
Generated; staging and preview builds answer `noindex` and `Disallow: /`.

### 5.11 Structured data
JSON-LD `LodgingBusiness` / `VacationRental` with confirmed fields only (name, address, geo, phone, check-in/out,
amenities, aggregate rating only if verified by the client, with source).

### 5.12 Booking bar and sticky booking pill
The booking bar (arrival, departure, guests) appears on home and unit pages; native `<input type="date">`; the
minimum departure date is "today + minimum stay"; under the fields, the conditions in one line ("Minimum stay 2
nights. Tourist tax excluded"). On narrow screens a sticky pill at the bottom ("Book · Write to us") appears when
the bar has scrolled out of view; not on the booking page itself.

### 5.13 Preview gate (site closed by a code)
While the site is in preview, every public page answers with an access-code page drawn over a **pre-blurred image**
of the site (built at release time, so no real content is in the source). The code is set from the admin (on/off,
change code) or `SITE_ACCESS_CODE` in `.env` (`off` forces open). Admin, payment webhook and iCal URLs are not gated.

---

## 6. Booking engine

### 6.1 Contracts
- `SearchCriteria` (arrival, departure, guests; nights; includesSaturdayNight).
- `BookingProviderInterface`: `search(criteria): AvailabilityResult`, `quote(criteria, unit): ?RoomOffer`,
  `request(BookingRequest): BookingConfirmation`. The default provider is the **site calendar**; a future external
  PMS is another class behind the same interface. There is **no demo provider that invents occupied nights** (in
  the reference project such a demo provider was the default and caused "only 1 of 4 rooms available" bugs).
- `BookingService`: validation rules, then delegates to the provider.

### 6.2 Rules
- Arrival not in the past; departure after arrival; **minimum stay** from settings (editable in admin, an `.env`
  value wins if set), plus a stricter weekday rule (e.g. a stay including Saturday night is at least 2 nights,
  with its own message "Saturday is not booked on its own…"); **maximum 30 nights**.
- Night semantics: "from the 7th to the 10th" occupies the nights of the 7th, 8th and 9th; the 10th is free.
- **Rates per number of guests** per unit (a double used by one person costs less). A unit is sold to N guests only
  if it has a rate for N and its capacity allows it. Capacity is set by the super admin (1–6); lowering it removes
  the rates above; raising it adds empty rate fields; an empty rate means "not sold to that many people yet".
  A single-use double sold to two becomes a "double" automatically (type label and layouts follow).
- Local tax shown separately from the price (per person per night, max nights, exemptions); since the guests'
  ages are not asked, the quote shows the worst case and says so.

### 6.3 Availability sources (merged on the server)
1. **Direct bookings** from the inbox: paid, confirmed, or with a payment page opened less than 35 minutes ago
   (a hold, so two people cannot pay for the same nights).
2. **Channel nights** read from each unit's iCal link (Booking.com, Airbnb), refreshed at most every 20 minutes.
3. **Manual blocks** set by the owner in the calendar.
Each occupied period carries its source; the admin calendar shows one status per night with the priority
direct > channel > manual (no duplicates when a manual block and the same channel booking overlap).

### 6.4 Search results — show only what is available
- The rooms step lists **only the units free for the requested dates and guests**; unavailable ones are not shown,
  not even greyed out. No public calendar with disabled dates exists.
- **No suggested alternative dates** (proposing them would reveal occupied nights).
- No public page, response, JSON or HTML source contains occupied dates. A direct link to the details step for an
  occupied unit silently returns to the list.
- Messages: "These dates are not available…" (with an invitation to change dates or write), or "We do not have a
  unit for N people" (with a link to contact) when the group is larger than the biggest unit.

### 6.5 The four steps
1. **Dates** (booking bar).
2. **Units**: cards of the free units with the total for those dates and guests.
3. **Details**: summary (unit, dates, nights, guests, rate per night, total, local tax note), guest form (first and
   last name, e-mail, phone, country, notes, privacy). With online payment on, also billing data (section 7.4).
   Criteria are re-validated here (direct links with invalid dates must not open the form).
4. **Done** (request mode) or **Pay** → hosted checkout → **Result** (payment mode).
Post/Redirect/Get everywhere; CSRF on every POST; the reference is human-readable (`ADV-YYMMDD-XXXX`).

### 6.6 Two modes
- **Request mode** (payment off): the request is saved (status "new"), the owner gets an e-mail and a push
  notification, the guest gets "request received" (not yet a booking). When the owner sets the request to
  **Confirmed** in the admin (with the checkbox "send the guest the confirmation", on by default), the guest gets
  the confirmation e-mail with "add to calendar".
- **Payment mode**: see section 7.

---

## 7. Online payment (hosted checkout)

The reference uses **SumUp Hosted Checkout**; keep a provider abstraction so Viva Wallet Smart Checkout or Stripe
Checkout can replace it. Card data never touches the site.

1. On submit, the server recomputes the price from dates and unit (the form carries no amounts), saves the booking
   as **pending** with a payment block, creates a checkout via API, and sends the guest to a site page with a link
   to the provider (CSP `form-action 'self'` forbids form posts to other hosts).
2. Return page and webhook (`POST /pagamenti/<provider>`, unsigned) only say *which* payment to check: the server
   always asks the provider's API for the real status. The transition to **paid** happens under the archive lock,
   so e-mails and notifications go out once even if return and webhook arrive together.
3. Amount different from the expected one → status **to check**: the owner is warned, the guest gets nothing
   until someone checks.
4. Up to **5 payment pages per booking**; before a retry, check that the previous one was not paid. At most
   **6 payment pages per hour per connection** (IP stored as a daily-rotated hash, kept one hour).
5. **Test mode** (`PAYMENT_MODE=test`) uses the provider's sandbox keys: the site tells the guest, e-mails carry
   "TEST" in the subject, the admin shows a "Test" label; when switching back to live, test bookings no longer
   block nights and no longer count in the dashboard.
6. Abandoned payment pages do not count as new requests, arrivals or revenue. Each booking shows its payment status
   and a "Check with the provider" button in the admin.
7. **Billing data**: address, postcode, city, country required; tax code optional; "company" checkbox reveals
   company name and VAT number (required) and e-invoicing code (optional) — shown with CSS `:has()`, no JavaScript.
   Validate the client's national IDs with their check digits (Italy: codice fiscale and partita IVA; **Greece: ΑΦΜ,
   9 digits, the last one a check digit: Σ d[i]·2^(8−i) for i = 0…7, mod 11, mod 10**; accept the `EL` prefix for
   EU VAT). Billing data is stored with the booking and shown to the owner, not sent to the
   payment provider.
8. **Never complete real payments in tests.** Stop at the provider page or use the sandbox.

---

## 8. Channel sync and calendars

### 8.1 iCal import, per unit
Field "Booking.com calendar (iCal link)" in each unit's admin page (Airbnb works too). The server reads all links
together with cURL (https only, 6-second timeout, 2 MB max), keeps **only dates, never names**, refreshes at most
every 20 minutes on the next search, and on "Update now". If the channel does not answer, the last nights read stay
valid and the error is shown in the panel and in the preflight. Parse `DTSTART`/`DTEND` (date or date-time, with
time zones), skip cancelled events, `DTEND` exclusive.

### 8.2 iCal export, per unit
`/ical/<unit>/<token32>.ics` publishes the site's paid/confirmed direct bookings **and manual blocks** (dates only,
title "not available", never the note), but never re-publishes nights read from the channels. One secret token for
all units, created on first use; the link is shown in each unit's admin page, to paste in the channel's "Import
calendar". Served before the preview gate.

### 8.3 Manual blocks
In the admin calendar: unit, from, to (departure day), optional note (max 200 characters), max 366 nights. Valid
immediately (the unit stops being bookable), exported to the channels, removable with one click, past blocks
cleaned automatically. When the same booking then arrives from the channel, nights are counted once and the block
says "the channel also marks these nights as occupied: if the block was for that booking you can remove it; if it
was for a phone booking, keep it (the channel may only be echoing the block the site sends)". Partial coverage is
reported too.

### 8.4 Channel manager switch (test feature, super admin only, isolated)
Disconnect iCal from all units (suspends import, removes imported nights, keeps the links) and reconnect (resyncs
immediately). Direct bookings and manual blocks are never touched; the page lists them. While disconnected the
dashboard, calendar, unit pages and preflight say so (blocking in production). Built in isolated files so it can be
deleted easily; the README lists them.

### 8.5 Guest calendar
Confirmation e-mails carry "Google Calendar" (prefilled event link) and "Apple Calendar · Outlook" (link to
`/soggiorno/<ref>/<code>.ics`, code = HMAC of the reference with a server secret) plus the same `.ics` attached.
Event from check-in time on arrival day to check-out time on departure day, local time written in UTC, with address
and phone, never the guest's name. The link works only for paid or confirmed bookings (404 if refused/archived)
and bypasses the preview gate.

---

## 9. Admin panel (`/admin`)

### 9.1 Accounts, roles and security
- Two separate accounts: **manager** (the owner) and **super admin** (the agency). First manager account is created
  only with `ADMIN_SETUP_TOKEN`; the super admin at `/admin/super` with `SUPERADMIN_SETUP_TOKEN` (a hidden URL that
  answers 404 for anyone else). Remove the tokens after creation (the preflight reminds you).
- Passwords hashed with `password_hash`, minimum 10 characters, checks against username. **5 wrong attempts from
  the same IP in 15 minutes lock that IP for 15 minutes** (IP stored as a hash); constant-time responses.
- Sessions: regenerated at login, expire after **2 hours idle and 12 hours total**; each account has a password
  *version*: changing a password closes all other sessions. The super admin can reset the manager's password (with
  their own password as confirmation); the manager must then choose their own at next login.
- CSRF token on every form; every admin response `no-store`, `noindex`, not frameable. A POST with an expired token
  shows a friendly "session expired" page with **403** (not 419: some servers turn 419 into 500).
- Manager sees: Dashboard, Requests, Calendar, The house, Units & rates, Account. Super-admin-only sections answer
  **404** to the manager (not 403): Images & logo, Site texts, FAQ, Site access, E-mail recipients, Configuration,
  Channel manager (test). The manager may still change the photos of the units from the unit pages.

### 9.2 Dashboard
Numbers from real data only: new requests to read, bookings and messages in the last 30 days with trend, a server-
drawn SVG bar chart (7 days / 6 months; no chart library, no inline styles), the latest requests received, upcoming
arrivals and nights requested in the next 30 days, units, brand block (super admin), and **"To complete"**: every
[to be confirmed] value and incomplete unit, with links. A sidebar card shows the count and a "Complete now" button.

### 9.3 Requests
Inbox of booking requests and contact messages: statuses new / read / confirmed / refused / archived (opening marks
read), search by name, e-mail, reference, unit; filters by status; detail page with all data, payment block and
"Check with the provider", billing data, guest language, delete with explicit confirmation, and the confirm-with-
e-mail checkbox (6.6). Retention: deleted automatically after 24 months.

### 9.4 Calendar
- Month navigation, legend (Free, **D** direct booking, **B** channel booking, **M** manual block — each with its
  own colour, letter and a screen-reader label, so colour is never the only cue).
- On wide screens (≥ 1181 px) an overview table: one row per unit, one cell per night.
- **Unit by unit**: a card per unit with a 7-column month (Mon–Sun, like a wall calendar), past days muted, today
  outlined, occupied nights coloured with their letter; under it, the periods list ("Channel from 07/12 to 10/12",
  direct bookings linked to the request, manual notes) and the channel sync status. On phones this is the main
  view (a 31-column table does not fit).
- "Block dates" button at the top jumps to the block form at the bottom; the blocks list with "Remove".

### 9.5 The house (settings)
Schema-driven form (section 9.13): contacts, hours, minimum stay rules, local tax, amenities, legal data, reviews
(score + count + link, only verified), social links, coordinates, useful links, cancellation policy (per language).

### 9.6 Units & rates
List with type, capacity, rates and photo status. Unit page: name (per language), **type label per language**
(super admin; the booking engine type stays in the code), size, floor, view, iCal link with status and "Update
now", **max guests** (super admin), one rate field per guest up to capacity, alt text, main photo and gallery slots,
the export link for the channels. A rate rewritten equal to the original removes the override.

### 9.7 Images & logo (super admin)
Replaceable slots: rose/icon (also favicon in all sizes), logo light/dark, hero photos, page photos, social image,
unit main + gallery. Upload pipeline with GD: auto-rotate from EXIF, longest side 2600 px, crops to the ratios each
slot uses (e.g. 4:3, 3:2, 16:9, 1:1), re-encode to WebP and JPG at two sizes with a weight cap, logos keep
transparency (PNG/WebP). Rewriting is also the defence: only the pixels survive, the site chooses the filename.
Clear refusals: not an image, HEIC from iPhone, too small for the slot, too big for memory (15 MB, 60 MP). Alt text
and credit per image; focal point / framing control for hero photos; "Restore original". Files in
`public/assets/media/` (with its own `.htaccess` that blocks scripts; never deployed, never deleted on upload).

### 9.8 Site texts (super admin)
Every UI string of every language, page by page, with the original next to it, a live preview that highlights the
string on the page, "restore original", families grouped (important, Google-facing, secondary).

### 9.9 FAQ (super admin)
Add, edit, reorder, delete questions per language.

### 9.10 Site access (super admin)
Preview gate on/off and its code (5.13).

### 9.11 E-mail recipients (super admin)
Up to **5 addresses** receiving requests (falls back to `MAIL_TO_ADDRESS`), a "send a test message" button (max one
per minute) whose result shows the exact reason when it fails (9.14), and a summary of how mail is sent (transport,
host, port, encryption, login mailbox, sender) with warnings before you even try: sender different from the SMTP
user, empty user and password, no encryption.

### 9.12 Account
Change own password; super admin resets the manager's; **Phone notifications** (section 11).

### 9.13 Configuration (super admin) — the `.env` editor
All `.env` keys grouped (site, payment, bookings, mail, codes, owner, database) with human names and help;
validation per type (URLs, e-mails, integers, allowed values, never a newline); secrets never shown back (only
"set, N characters"); every save asks the super admin's password; writes only changed lines keeping comments; saves
a backup first (**last 10 versions**, one-click restore); logs who changed which keys, never values; a "to look at"
box for dangerous combinations (debug on in production, payment without keys, mail on "log", leftover setup
tokens); values set in the hosting environment are shown read-only; read-only mode if the file is not writable.

### 9.14 History and restore
Every archive (settings, units, texts, FAQ…) keeps its last 30 versions; restore with one click (a restore is
itself a new version). Note: name history files with microseconds so two saves in the same second keep their order.

### 9.15 Theme and layout
Light and dark themes (follows the system until chosen; choice in a cookie read by the server so there is no
flash); sidebar on desktop, top navigation on phones; search box for requests in the top bar; badge with new
requests; "Version of the site" line at the bottom of every page (date + commit from the release build).

### 9.16 Form engine
`Admin\Schema` describes every editable field (path, label, type: text, prose per language, int, money, score,
coord, time, email, tel, url, select, bool; min/max; required; help). `Admin\Form` renders and parses them,
compares with the base to store only real changes, and reports errors in plain language.

---

## 10. E-mails

### 10.1 Catalogue
| E-mail | To | When |
| --- | --- | --- |
| New request | recipients | request submitted (payment off) |
| Request received | guest | same moment; says it is not yet a booking |
| Booking confirmed + calendar | guest | owner confirms in admin, or payment confirmed |
| Booking paid / to check | recipients | payment status from the provider |
| New message | recipients | contact form |
| Test message | recipients | admin button |
All in the guest's language for guest e-mails; Reply-To = guest for owner e-mails, = first recipient for guest e-mails.

### 10.2 Design
Every e-mail has a plain-text part and an HTML part with the site's design: logo as **PNG** (SVG is not shown by
e-mail clients), the site's colours and fonts with system fallbacks, table layout with inline styles (Gmail,
Outlook), mobile media query (data rows and buttons stack, buttons full width), pill buttons, data blocks
(label/value rows), notices (test, warning), signature, footer with address and phone. A `Content` class describes
an e-mail as blocks (notice, paragraph, data table, buttons, note) and renders both versions; a `Mime` class builds
`text/plain` / `multipart/alternative` / `multipart/mixed` (quoted-printable text, base64 attachments).

### 10.3 Transports and diagnostics
`log` (writes `.eml` files, for development), `mail()` and **SMTP** (recommended) implemented without libraries:
EHLO, STARTTLS for 587, implicit TLS for 465 (choose the encryption from the port automatically), AUTH LOGIN, a
`Message-ID` and `Date` header on every message, dot-stuffing. On failure, record **where it stopped and the server's
exact reply** (e.g. `535 authentication failed`, `530 Authentication required`, sender rejected), show it in the
admin test, and write it to the PHP error log; never show or log the password. If the SMTP user is empty and a
password exists, log in with the sender address (common on shared hosting).

---

## 11. Owner app: PWA, push notifications, badge

1. **Manifest** at `/admin/manifest.webmanifest` and **service worker** at `/admin/sw.js`, served by PHP without
   login. Scope **`/admin`** (admin links have no trailing slash) allowed with the `Service-Worker-Allowed` header;
   if a browser refuses, register with the default `/admin/` scope and wait for **that registration to be active**
   (do not await `navigator.serviceWorker.ready`, which never resolves for a page outside the scope).
2. Icons in the brand colours: 192, 512, maskable 512, Apple touch 180 (opaque), monochrome badge 96.
3. Service worker: shows notifications (title, body, icon, badge, tag, renotify), opens or focuses the right admin
   page on click, an offline page in the site's style for navigations without network, **caches no admin pages**.
4. **Install banner**, only after login, only on phones, at the bottom of the screen, in the site's style: Android/
   Chrome uses `beforeinstallprompt` ("Install"); iPhone shows the three Safari steps (Share → Add to Home Screen →
   open from the icon). "Not now" hides it for 14 days on that device. Not on the public site, not on the login page.
5. In the installed app, an invitation to **turn on notifications** when this device is not subscribed (also when
   permission was already granted).
6. **Account → Phone notifications**: this device's state (on, off, blocked, not possible — on iPhone outside the
   installed app it explains to install first), turn on/off, the account's devices with "Remove", "Send a test
   notification", the last result per device (with the push service's reply when it failed), "Last notification
   from the site" (what, when, delivered to N of M devices), and a troubleshooting checklist for Android and iPhone.
7. **Server**: VAPID keys generated on first use and stored in `storage/data/notifiche.json` with the subscriptions;
   payload encrypted per **RFC 8291 (aes128gcm)** and signed per **RFC 8292 (VAPID ES256)** with OpenSSL + cURL only —
   verify against the RFC 8291 example vector byte for byte. Only push-service hosts are accepted as endpoints
   (fcm.googleapis.com, *.push.apple.com, *.push.services.mozilla.com, *.notify.windows.com), https only; max 10
   devices per account, 30 total; expired subscriptions (404/410) removed automatically.
8. **Triggers**: new request, booking paid or to check, new contact message — to all devices of both accounts,
   sent **after the response** (`fastcgi_finish_request` / `litespeed_finish_request`, session closed first) so the
   guest never waits. The payload carries the number of requests to read: the service worker sets the **app icon
   badge** (`setAppBadge`), and every admin page updates or clears it.
9. iPhone: iOS 16.4+, notifications only in the installed app; the app has its own login (separate cookie jar).

---

## 12. Design system — inspired by nueve.gr, made for `{{BRAND_NAME}}`

What the reference does, measured on its HTML and CSS, and how to translate it. Keep the *feel*: calm, editorial,
monochrome, generous whitespace, big confident typography, photography in charge, playful micro-interactions.

### 12.1 Palette
Near-monochrome with one warm neutral:
- **Ink**: `#0f0f0f` / `#222222` (text, dark sections), secondary greys `#333333`, `#525252`.
- **Bone**: `#e8e4d9` (signature warm neutral for light sections, buttons on dark, accents), hover `#cdcac0`.
- **Paper**: `#ffffff` / `#f5f5f5` for long reading areas.
- Overlays on photos: `rgba(0,0,0,.58)` scrims; images slightly dimmed (`filter: brightness(80%)`), blurred
  backdrops (`blur(9px)`) behind panels.
Sections alternate **ink** and **bone** backgrounds. Define tokens (`--ink`, `--bone`, `--paper`, `--muted`, …),
check every text/background pair for AA contrast, and design a dark theme for the admin with the same tokens.
Choose one accent from the client's brand if needed, used sparingly (focus rings, links in long text).

### 12.2 Typography
- Pairing: a **high-contrast editorial display serif** for titles (the reference uses *Melodrama*, light weights,
  sizes up to 240 px, line-height 1, negative letter-spacing −1 to −10 px) and a **geometric sans** for text and UI
  (*Manrope*, 300–600, body 16 px, small 12–14 px, uppercase micro-labels with slight tracking).
- **Greek glyphs**: Manrope covers Greek; check the display face. If it lacks Greek, either keep the display words
  in a Latin brand vocabulary (the reference shows "home.", "deco.", "gallery.", "amenities." even on Greek pages)
  or choose a display serif with Greek (e.g. Noto Serif Display, GFS Didot). Verify every font licence for web
  embedding and **self-host** WOFF2 subsets.
- Scale (fluid with `clamp()`): display XL ≈ 140–240 px desktop / 60–80 px phone; display L 80–100 / 45–60; title
  40–70 / 32–42; lead 20–24; body 16; small 14; micro 12. Titles often **lowercase with a final period**
  ("residences.", "gallery."); taglines in curly braces ("{comfort}"); unit names in a mix of cases
  ("CLASSIC.", "mini."). Write the new client's own vocabulary in this voice.

### 12.3 Layout and spacing
Container 1300 px max (full-bleed sections allowed), 25–50 px section padding on phones, 100–150 px on desktop,
gaps 25–50 px, breakpoints at 1366 / 991 / 767 / 479 / 390 px. Radii: pills `50px`–`9999px` for buttons and chips,
20–25 px for cards and panels, 0 for full-bleed photos. Photography mostly **portrait** (4:5, 2:3) in galleries.

### 12.4 Motion and interaction (keep it light and accessible)
The reference uses GSAP, Lenis smooth scroll, a mouse follower, marquees, "swap title" hovers, magnetic buttons, an
"any-side" fill button and a site loader. Rebuild the effects with **vanilla JS + CSS** (or self-hosted, licence-
checked libraries), within the CSP, and:
- respect `prefers-reduced-motion` (no smooth scroll, no parallax, no marquee movement, instant transitions);
- custom cursor and magnetic effects only on `(pointer: fine)`; never hide the system cursor's function;
- no scroll-jacking on touch devices; smooth scroll optional and off on phones;
- the loader appears only on the first visit of a session, under 1 second, never blocks content or LCP;
- every hover effect has a focus-visible equivalent; marquees pause on hover/focus and have the text once for SR.
Easing: `cubic-bezier(0.23, 1, 0.32, 1)` for reveals, 300–700 ms; text reveals by lines; images scale 1.05 → 1 on
enter.

### 12.5 Header and menu
- Fixed header with the **wordmark** (full on top, compact monogram after scrolling or on phones), language switch
  (EL · EN), "book now" pill, and a hamburger. Header text uses `mix-blend-mode: difference` so it stays readable
  over photos and both section colours (provide a solid fallback for forced-colors mode).
- **Full-screen off-canvas menu**: large display-type links (home, residences with each unit, experiences, contact)
  with a "swap title" hover (the word slides out and in), a strip of small portrait photos, WhatsApp "Send
  message" pill, Instagram/Facebook as text links, book, privacy, cookies; focus trapped while open, `Esc` closes,
  `aria-expanded` on the toggle, body scroll locked.

### 12.6 Page compositions
- **Home**: hero with a two-line display statement (the reference: "there is no place like / home." — write the
  client's own), then a full-bleed image or short muted loop video (with poster and pause control), then
  "{collection}." intro text with inline links to the units, the **unit cards** (magnetic hover, large names),
  **gallery.** (masonry of portrait photos, lightbox with keyboard and swipe), **amenities.** (icon + label grid)
  with a big "any-side fill" **Book now** button, then the footer.
- **Unit page**: hero with unit name + tagline, facts row (guests, bedrooms, beds, bathroom, m²), "see photos",
  story columns, review badge (if verified), amenities grid + "show all" dialog grouped by category, optional 360°
  tour, room-by-room descriptions, registry number, booking bar.
- **Booking**: keep the editorial look but make it a real engine (the reference only has a request form): calm
  bone background, large step titles, unit cards with price per stay, clear summary panel, big pill buttons.
- **Footer**: ink background, mail / phone / WhatsApp pill / socials, links to the units and pages, copyright,
  legal numbers, agency credit if agreed.

### 12.7 Components to build
Buttons (primary bone-on-ink and ink-on-bone, ghost, pill, any-side fill), links with animated underline, unit
card, facts row, amenity item, gallery + lightbox, dialog, accordion (FAQ), booking bar, sticky booking pill, date
fields, steps indicator, summary panel, alerts (error, warning, success, test), forms (labels above, helper text,
inline errors linked with `aria-describedby`), language switcher, off-canvas menu, marquee, section header,
contact line, person card (initial instead of a fake portrait), review badge (score + count + source link),
"[to be confirmed]" marker, useful links list, map block.

### 12.8 Admin, e-mails and app in the same style
The admin keeps its clarity (forms, tables, cards) but uses the same tokens: bone and ink surfaces, the display
face for page titles and month names, Manrope for UI, pill buttons, light and dark themes. E-mails and the install
banner use the same palette and fonts (with fallbacks).

---

## 13. Content model

- `content/settings.php`: name, legal name, type, owner, established, units count, address, contacts (phone,
  WhatsApp, e-mail, requests e-mail, hours), stay (check-in from/to, check-out by, minimum nights default/weekday/
  peak + peak dates note, local tax {amount, per, max nights, exempt under, paid at}, cancellation per language,
  pets, minibar…), legal (registry numbers, privacy controller), navigation, parking, geo, useful links, reviews
  (per platform: score, count, url), social.
- `content/rooms.php`: per unit — id, ref, slugs per language, name per language, type, occupancy {standard, max},
  beds, layouts, size, floor, bathroom, amenities, images (card 4:3, list 3:2, hero 16:9, gallery 1:1/4:5), alt per
  language, rates per guests, currency, price confirmed flag, view, iCal import link (from admin).
- `content/places.php`: area guide entries (name per language, walking minutes, map link, order).
- `content/faq.php`, `content/lang/*.php`.
Every value the client has not confirmed is `null` → shown as [to be confirmed] and listed in "To complete".

---

## 14. Security and privacy checklist
CSP without inline scripts; escape every output; CSRF on every POST; Post/Redirect/Get; rate limits (login, payment
pages); contact form honeypot; uploads re-encoded; `storage/` and `media/` locked by `.htaccess`; secrets
only in `.env` or the hosting panel, never in code, logs or chat; webhook data never trusted; HMAC/random tokens
for calendar links; constant-time comparisons; session cookies `HttpOnly`, `Secure`, `SameSite=Lax`; admin `no-
store`; no personal data in push payloads beyond what the owner needs; retention jobs; LiteSpeed/WordPress caches on
shared hosting told not to cache (`X-LiteSpeed-Cache-Control: no-cache`) pages that carry CSRF tokens.

## 15. Performance and SEO
Server-rendered HTML; one CSS and one JS file per area, versioned by file time; responsive images (`<picture>`,
WebP + JPG, `srcset`, width/height to avoid layout shift, lazy below the fold, `fetchpriority="high"` on the hero);
self-hosted fonts with `font-display: swap` and preloads for the two main faces; Lighthouse ≥ 95 on mobile;
canonical, hreflang, sitemap, JSON-LD; staging `noindex`.

## 16. Testing strategy
- **Playwright** suites per feature (Node, Chromium): public pages in every language, booking flow (rules, only
  free units shown, no leaked dates in any public response), payment flow up to the provider page only, admin roles
  (404 for manager on super-admin sections), calendar (sources, priority, colours, letters, month navigation),
  manual blocks, channel switch, e-mails (parse the `.eml` files: subjects, MIME parts, HTML, `.ics` attachment),
  PWA (manifest, service worker scope, offline page, install banner on emulated Android/iPhone, subscribe flow with
  a stubbed PushManager), push (badge numbers, per-device errors).
- **Fake services** in PHP: a fake channel iCal server, a fake SMTP server (plain, STARTTLS and implicit TLS with a
  test certificate; modes: ok, wrong password, sender rejected, auth required), a **fake push service that verifies
  the VAPID signature and decrypts the payload** with the test phone's key.
- **axe-core** (WCAG 2.0/2.1/2.2 A/AA + best practices) on every page in light and dark, at 320/390/1366 px; no
  horizontal scroll; no JavaScript errors; no PHP warnings in the server log.
- CLI scripts for flows that need external services (e.g. run the "payment confirmed" notices on a fake paid booking).

## 17. Build and deployment (shared hosting, FTP)
- `tools/build-release.php --prova=<staging-url>`: renders every public page in a clean environment (no local
  data), fails on any PHP warning or non-200, checks that a sub-folder install would not request files outside
  its folder, copies only what the site needs (static files referenced by pages, plus whole folders that are
  referenced only after login: brand images, scripts), excludes `.env`, `storage/data`, `.git`, uploads, dev tools,
  writes `config/versione.php` (date + commit), and produces `dist/<name>-<date>.zip` plus ready `.env` templates
  for staging and production and `.htaccess` variants.
- `tools/preflight.php` (CLI or token-protected URL): PHP version and extensions (GD, OpenSSL with prime256v1,
  cURL), writable folders, `.env` sanity, mail transport, payment keys and mode, channel calendars readable,
  channel switch state, push readiness and device count, leftover setup tokens, [to be confirmed] items, robots
  and noindex by environment. Blocking items stop the go-live.
- `docs/DEPLOY-<HOST>.md`: step-by-step guide for the owner/agency (domain on `public/`, `.env`, permissions, mail
  mailbox and SMTP data, payment keys and test mode, iCal links both ways, installing the app on the phone, what
  never to delete on upload: `storage/` and `public/assets/media/`).

## 18. Milestones and acceptance
1. **Skeleton**: architecture, i18n, design tokens, header/menu/footer, home with real content placeholders → axe
   clean, Lighthouse ≥ 95, no third-party requests.
2. **Units and pages**: units list/detail, about, area, info, contact, privacy, structured data, preview gate.
3. **Booking engine**: rules, availability sources, four steps, request mode e-mails.
4. **Admin core**: auth and roles, inbox, dashboard, settings, units & rates, history.
5. **Calendar and channels**: iCal import/export, manual blocks, calendar views, channel switch.
6. **Payments**: hosted checkout in test mode end to end, then live with a real low-value payment by the owner.
7. **E-mails**: design, catalogue, guest calendar, diagnostics.
8. **Owner app**: PWA, install banner, push, badge, diagnostics.
9. **Content and texts**: images pipeline, texts editor, FAQ, "To complete" at zero or accepted.
10. **Go-live**: preflight clean, DEPLOY guide, final zip, owner trained.
Each milestone: tests listed in section 16 green, report, zip.

## 19. Lessons learned from the first build (avoid these)
- A demo availability provider that invents occupied nights must never be a default.
- `$_POST`-only request objects: pass the current month/state as hidden fields when a POST must remember it.
- Store PHP sessions in the project's `storage/sessions` (some hosts lose sessions in the default folder).
- Some servers turn HTTP 419 into 500: use 403 for expired CSRF tokens.
- Shared hosting caches (LiteSpeed, WordPress plugins) can cache pages with CSRF tokens: send no-cache headers.
- SMTP: port 465 needs implicit TLS, 587 STARTTLS; the From address must be the authenticated mailbox; always send
  `Message-ID`; show the server's reply when sending fails.
- The release build must include assets used only after login (it renders pages logged out).
- Service worker scope vs. URLs without trailing slash; `serviceWorker.ready` hangs outside the scope.
- iPhone: push only in the installed app (iOS 16.4+), separate login inside the app.
- Two saves in the same second: order history files by microseconds.
- Requests in payment mode generate e-mails/notifications only when the payment is confirmed: explain it in the
  admin and the guide, or owners think notifications are broken.

## 20. Questions to ask the client before or during the build
Units and their exact data; photos (originals, rights, credits); languages; rates per guests and seasons; minimum
stay rules and peak periods; local tax rules; cancellation policy; payment provider and account; channel iCal links;
legal registry numbers; privacy controller details; reviews to show (with sources); WhatsApp number; who receives
requests; brand assets (wordmark, monogram, colours); topics to avoid; domain and hosting access.
