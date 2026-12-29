# Anfiteatro Romano Assisi — website

Website for the apartment **Anfiteatro Romano Assisi** (Assisi, Piazza Nova, CIN `IT054001C26E019160`), built from
the platform brief. This is the **design base and structure** (milestones 1–2 of the brief, plus the booking flow
in request mode). Visual language modelled on aurello.framer.website: sage-stone pages, brick-red bands and cream panels (the reference's olive is used here for the actions), one sans for
everything and a roman display face for the name only, square edges, underlined words instead of buttons, fields
that are a label and a line, photographs of unequal size with a lot of air. Only the visual language is taken:
logo, texts, photos and code are this project's own.

### Logo

The client's logo is an emblem (plan of the amphitheatre) with the name "Assisi Anfiteatro Romano" on two lines.
It reached us as a small image (409 × 95 px), so the emblem was redrawn as geometry and the name is set in
EB Garamond, the closest open-licence typeface to the original. If the client has the original vector file or
knows the exact typeface, replace `mark.svg` (and the font) and run the tool again.

- `public/assets/img/brand/mark.svg`: the emblem, the one source. `brand_mark()` in `helpers.php` prints it inline
  (header, menu, opening sheet, preview gate, admin top bar), so it takes the colour of the text around it.
- `node tools/build-brand.cjs` writes every other version: `favicon.svg`, the owner-app icons in `img/app/`
  (192, 512, maskable, Apple touch, one-colour badge), `email-logo.png`, and in `img/brand/` the full logo and
  the emblem alone as transparent PNGs in brick, dark and cream.

### Motion

Motion is one more layer on top of a page that is already complete: with no script, or with "reduce motion" set on
the device, the site is the same and still. Only `transform`, `opacity` and `clip-path` move (no layout jumps).
All rules are at the end of `public/assets/css/site.css` ("Motion" block); the script part is in `site.js`.

- **Opening**: the photograph settles, the sentence rises word by word from behind a mask (`split_text()` in
  `helpers.php`), then the side text and the name.
- **Scrolling**: texts rise in sequence, list rules draw themselves; the opening photograph moves slower than the
  page. Photographs are never hidden while they wait (an empty block filling in as you scroll reads as a slow page):
  they are there from the start, slightly enlarged, and settle to their size as they arrive.
- **Photos on their way**: every photo carries a blurred stand-in of a few hundred bytes (`lqip` in the photo list,
  a 16 px WebP in an SVG blur, made by `Processor::preview()` for shipped and uploaded photos alike), shown behind
  it by `site.js` until the file arrives. Files start loading about a screen and a half ahead (Safari and Firefox
  otherwise wait until a lazy photo is almost on screen); the opening slider fetches only the next photo.
- **Header**: leaves while reading down, returns at the first move up; a hairline shows how far the page has gone.
- **First page of a visit**: a brick sheet with the name ("preloader", `.preloader` in `views/layout.php`), then the
  sheet lifts and the page's own opening starts. Once per tab, decided before the first paint by
  `public/assets/js/intro.js` (two flags in `sessionStorage`, no cookie). It never takes clicks.
- **Page to page**: the same brick sheet travels upwards between two pages. Browsers with View Transitions do it
  alone (CSS only); the others get the same gesture from `site.js` (`leaving` → `arrive`). Back/forward is instant.
- **Opening slider (home)**: same layout as before (sentence left, details right, the name across the foot); the
  photograph behind changes every 7 s among six places (`home.hero`, the house, then `home.slide2`…`home.slide6`,
  views of Assisi), each one chosen in Immagini; the captions are `home.slides` in Testi. The next photo is laid over the
  old one in stepped bands, like the tiers of the amphitheatre (five, four on phones), each a moment after the one
  above, from the side the arrow or swipe points to; the old photo drifts the other way and dims, the photo name and
  number rise into place. The band shape is a clip-path polygon animated from `site.js` (Web Animations API, allowed
  by the CSP: no inline style). It pauses on keyboard focus, off screen and in a hidden tab, has a pause
  button (WCAG 2.2.2), arrows, swipe and keys; never moves by itself under "reduce motion"; without scripts the first
  photo stays and the controls are not shown.
- **Menu, gallery, questions**: animated opening and closing; in the gallery a photo arrives from the side asked for.
- **Details**: underlines that redraw, buttons that answer a press, the field line filling on focus, list rows
  stepping back around the one under the pointer.

### Map (home)

A full-width map of the historic centre after "Il quartiere": streets, buildings, city walls and green areas drawn
in the site's colours, with the street that follows the Roman amphitheatre in brick. It is one self-hosted SVG,
`public/assets/img/map/assisi.svg`, made once by `php tools/build-map.php [extract.osm]` from OpenStreetMap data
(without a file it downloads the area with a single API request). Nothing is loaded from a map service, so no
third party sees the visitors; the ODbL credit "© OpenStreetMap contributors" is shown under the map. The pins are
drawn by `views/partials/map.php` from the `geo` of each place in `content/places.php` (numbered as in the list),
plus three landmarks from `content/map.php`; the house is the pin on a stem over the amphitheatre. On phones the
map keeps its size, scrolls sideways and opens centred on the house.

## Run it locally

```bash
cp .env.example .env
```

```bash
php -S 127.0.0.1:8080 -t public tools/router.php
```

Then open http://127.0.0.1:8080. Needs PHP 8.2+ with GD. No Composer, no database, no build step.

Tests (Node + Playwright, local only). They start their own server with an empty temporary storage folder:

```bash
npm install
```

```bash
npm test
```

The suite loads every page in Italian and English at 320, 390 and 1366 px and checks HTTP status, untranslated
strings, JavaScript errors, third-party requests, horizontal scroll and axe-core (WCAG 2.0–2.2 A/AA + best
practices); then the menu, the lightbox, the contact form, the booking request and the CSRF/404 answers.

## What is built

| Area | State |
| --- | --- |
| Architecture: front controller, kernel, tiny autoloader, `.env` reader, plain PHP views | done |
| Languages: Italian (default) and English, translated slugs, hreflang, canonical; add a language = one file in `content/lang` + one column in `src/I18n/Routes.php` | done |
| Design system: tokens, type scale, buttons, header, full-screen menu, footer, forms, alerts | done |
| Pages: home, apartment, neighbourhood, practical info, contact, booking, privacy, 404, `sitemap.xml`, `robots.txt` | done |
| Admin panel: accounts and roles, dashboard, requests, settings, unit and rates, FAQ, history | done (core) |
| Booking: dates → details → done, as a **request** saved in `storage/data/inbox.json` | done (request mode) |
| Security: strict CSP (no inline scripts or styles), CSRF, honeypot, Post/Redirect/Get, escaped output, locked `storage/` | done |
| Privacy: no third-party requests, one session cookie, requests deleted after 24 months | done |
| Photos: `tools/build-images.php` builds WebP + JPG at two widths from `resources/photos` | done |

## Admin panel (`/admin`)

**Dashboard (Bacheca).** Opens with a brick panel: greeting by time of day, the day in one sentence written
from the real numbers, the photo of slot `home.hero` in an arch with the next arrival as a ticket, and four
ledger figures (to read, stay requests, messages, nights requested) with their trend. Below: the next 30 days
as a ribbon drawn on the server as SVG (`Dashboard::stays()`: one bar per stay from the site's own requests,
requested = hatched, confirmed = solid; scrolls sideways on phones), arrivals, a line chart of what came in,
the latest received, and "Da completare" grouped by the part of the site each value belongs to. Entrance
motion is transform/clip only (text never fades) and is off under reduced motion. The sidebar groups the
sections (every day / the site / settings) with line icons from `admin_icon()` in `helpers.php`.

Two separate accounts, created once with a code set in `.env` (remove the code afterwards):

- owner ("gestore"): `/admin/setup?token=<ADMIN_SETUP_TOKEN>`
- agency (super admin): `/admin/super?token=<SUPERADMIN_SETUP_TOKEN>` — a 404 for anyone without the code

| Section | Who | What |
| --- | --- | --- |
| Bacheca | both | requests to read, 30-day numbers with trend, server-drawn chart (7 days / 6 months), latest requests, arrivals, "Da completare" |
| Richieste | both | inbox with search and status filter; detail, status, delete with confirmation; auto-deleted after 24 months |
| La casa | both | contacts, address, host and legal data, times, minimum stay, tourist tax, house rules (per language) |
| Alloggio e tariffe | both | rooms, beds, bathrooms, size, rate per number of guests; max guests only for the agency |
| Domande frequenti | agency | add, edit, reorder, delete, restore originals |
| Cronologia | agency | last 30 saved versions, one-click restore |
| Account | both | change password; the agency can reset the owner's |

Edits are stored as differences in `storage/data/overrides.json` and layered on `content/`, so a new release never
erases them. Security: hashed passwords (10+ characters), 5 wrong attempts lock the connection for 15 minutes,
sessions end after 2 hours idle or 12 hours, a password change closes other sessions, CSRF on every form,
`no-store` on every page. Light and dark themes.

## Not built (from the brief)

Nothing from the brief's milestones is left out: see the sections below. (The brief's "owner" and "database" groups of `.env` keys have no keys in this project: there is no database.)

## To be confirmed by the client

Every missing value is `null` in `content/settings.php` / `content/rooms.php` and shows on the site as
**[da confermare]** / **[to be confirmed]**. Nothing is guessed.

- Street address, coordinates, final domain
- Phone, WhatsApp, e-mail, Instagram/Facebook; who receives the requests
- Host name; legal name and tax ID; privacy controller
- Max guests, beds, bathrooms, size in m², floor
- Rates per number of guests (and seasons)
- Check-in / check-out times, minimum stay, tourist tax rules, cancellation policy
- Children, pets, smoking, languages spoken, accessibility and stairs, documents asked on arrival
- Walking times to Piazza Matteotti, Rocca Maggiore and Rocca Minore; official transport links
- Reviews to show (score, count, source), payment provider, iCal links
- Photo rights and credits

## Where things are

```
public/     web root: index.php, .htaccess, assets (css, js, fonts, img)
src/        App container, Http (Kernel, Request, Response), Controller, Booking, I18n, Storage, Support, View
views/      layout.php, pages/, partials/
content/    settings.php (the business), rooms.php, places.php, faq.php, gallery.php (alt texts), lang/it.php, lang/en.php
resources/  original photos (not published)
storage/    data, sessions, logs — never deployed, never overwritten
tools/      router.php (local server), build-images.php
tests/      smoke.cjs (public site), admin.cjs (admin panel), server.cjs (temporary test server)
```

Fonts: IBM Plex Sans (text and titles) and EB Garamond (the name, as in the client's logo), both SIL Open Font License, self-hosted in `public/assets/fonts`.

Design tokens (`public/assets/css/site.css`, repeated for the admin in `admin.css` and for e-mails in `src/Mail/Content.php`):
stone `#cbccc2`, cream `#f1f2e6`, brick red `#9c3f2a` for the wide surfaces (bands, footer, hero foot, admin sidebar, icons), deep brick `#6e2a1b` (accent text), olive green `#5e6144` for solid actions (hover `#3d4028`), darkest tone `#3a1b13` (text; there is no black). Small text on brick uses
`#dfe0d1` and on stone `#4a3a34`, both AA. In CSS the two roles are `--band` and `--action`, so swapping them again is two lines. No rounded corners anywhere.
Sections take their colours from `.section--bone` (stone), `.section--paper` (cream) and `.section--ink` (olive): the class
names are older than the palette. Titles are stored in lower case and raised by CSS (`::first-letter`).

## Calendar and channel sync (Booking.com, Airbnb)

Admin → **Calendario** (`/admin/calendario`). One status per night: direct booking (D), Booking.com (B, olive), Airbnb (A, brick), manual block (M). The site is the hub between the two channels, through iCal links only.

- **Channel → site**: paste each channel's iCal export link in its own card. The site reads both (at the same time) at most every 20 minutes, when someone searches dates or opens the calendar, or at once with "Aggiorna ora". https only, 6 s timeout, 2 MB maximum; only dates are stored, never guest names; cancelled events are ignored; if a read fails the last nights read stay valid and the error is shown. A link pasted in the wrong card (an Airbnb link in the Booking.com one) or the site's own calendar link is refused.
- **Site → channel**: each channel has its own secret link to paste in it (Booking.com keeps `/ical/<unit>/<token>.ics`, the link it had before Airbnb; Airbnb gets `/ical/<unit>/airbnb/<token>.ics`). It publishes confirmed requests, paid bookings, manual blocks **and the other channel's bookings** as dates titled "Non disponibile" — no names, no notes — so a booking on Airbnb closes Booking.com and the other way round. A channel never gets its own nights back.
- **Echoes**: a channel may list again in its own calendar the dates it imported from the site. For every night the site keeps since when it has been sending it to each channel and since when that channel has been listing it; a night the site sent first is an echo: it still closes the site (the safe side) but is never passed on to the other channel, so a cancelled booking cannot bounce between the two for ever. A night the channel had already sold stays its booking even if the owner then blocks it too. (Simulated before building: with both channels repeating imported dates and no echo rule a cancelled night stays closed for ever; with the rule it reopens after a few readings, and a booking on one channel always keeps the other closed.)
- **Manual blocks**: first blocked night, departure day, optional private note. When a channel has really sold nights under a block, the page says which one.
- **Public site**: a search over occupied nights only answers "not available". The browser never receives the occupied dates and no alternative dates are suggested.
- A request blocks its nights only once it is **confirmed**; confirming over nights that are already taken is refused.
- **Storage**: `storage/data/channels.json`, one entry per channel per unit. The file of the version before Airbnb (one channel at the top level) is read as Booking.com and rewritten in the new shape at the next change.

Limits to know: the channels re-read the site's links on their own schedule (it can take hours), so iCal sync cannot fully rule out a double booking made on two sides within that window; after a cancellation a night can stay closed on the other channel for a few readings.

Tests: `npm test` runs `tests/smoke.cjs`, `tests/admin.cjs`, `tests/calendar.cjs`, `tests/smtp-check.php`, `tests/mail.cjs`, `tests/payment.cjs`, `tests/push-check.php`, `tests/pwa.cjs`, `tests/content.cjs`, `tests/gate.cjs`, `tests/config.cjs` and `tests/release.cjs` (`tests/fake-channel.php` stands in for Booking.com and Airbnb; `APP_ENV=test` is what allows its http links).

## E-mails

| E-mail | To | When |
| --- | --- | --- |
| New request | recipients | a guest sends a stay request |
| Request received | guest | same moment; says it is not a booking yet |
| Booking confirmed + calendar | guest | the owner sets the request to "Confermata" with the box "invia all'ospite" ticked (on by default) |
| New message | recipients | contact form |
| Test message | recipients | button in Admin → E-mail (one a minute) |

Guest e-mails are in the guest's language and answer to the first recipient; owner e-mails are in Italian and answer to the guest. Every e-mail has a text part and an HTML part in the site's design (`src/Mail/Content.php`, logo `public/assets/img/email-logo.png`, rebuilt with `php tools/build-email-logo.php`). Values the client has not confirmed (check-in times, phone, street) are left out of e-mails, never guessed.

- **Saved first, mailed second**: a request or message is stored before any e-mail leaves. If the mail server fails the guest sees no error; the reason goes to the PHP error log and to Admin → E-mail.
- **Guest calendar**: the confirmation carries a Google Calendar link, a link to `/soggiorno/<ref>/<code>.ics` (code = keyed hash of the reference; 404 unless the booking is confirmed) and the same file attached. Whole-day event until check-in/check-out times are set in "La casa", then the exact times. Never the guest's name.
- **Recipients** (Admin → E-mail, agency only, 404 for the manager): up to 5 addresses; with none saved, `MAIL_TO_ADDRESS` is used.
- **Transports** (`MAIL_TRANSPORT`): `log` writes `.eml` files in `storage/mail` and sends nothing (development); `smtp` (recommended) speaks EHLO / STARTTLS on 587 / TLS on 465 / AUTH LOGIN without libraries; `mail` uses PHP `mail()`. On failure the admin shows the step and the server's exact reply (e.g. `535 authentication failed`). The password is never shown or logged.
- **To go live**: set `MAIL_TRANSPORT=smtp` and the `MAIL_SMTP_*` / `MAIL_FROM_ADDRESS` keys in `.env` (the sender should be the mailbox you log in with), save the recipients, press "Invia un messaggio di prova" and check that it arrives.

Real delivery (spam filters, SPF/DKIM of the final domain) can only be checked with the client's real mailbox.

## Online payment (SumUp Hosted Checkout)

Off by default: with `PAYMENT_PROVIDER` empty the site works in request mode. With `PAYMENT_PROVIDER=sumup` and the keys for the current `PAYMENT_MODE` (`test` or `live`), a guest books and pays the full stay online **when the unit has a rate for that number of guests** (Admin → Alloggio e tariffe). No rate for that many guests = request mode for that search, as before.

- **Price**: computed on the server (`src/Booking/Quote.php`): rate for N guests × nights. The form carries no amount. The tourist tax is shown separately as a worst-case figure and is not charged online.
- **Flow**: details + billing data → booking saved as *pending* → page on this site with a link to SumUp → SumUp → back to the result page. Card data never touches the site. Nobody is e-mailed until the payment is confirmed.
- **Truth comes from SumUp's API**: the return page and the webhook (`POST /pagamenti/sumup`, unsigned) only say which payment to check. The change to *paid* happens under the archive lock, so e-mails go out once.
- **Paid** → owner gets "Prenotazione pagata", guest gets the confirmation with the calendar; the nights are closed on the site and in the exports for Booking.com and Airbnb.
- **To check** (`check`) → amount different from the expected one, or paid on an expired page after the nights were sold to someone else. Owner warned, guest told only "being checked"; the owner confirms by hand or refunds from the SumUp account (refunds are not done from the site).
- **Holds and limits**: an open payment page keeps the nights for 35 minutes (not published to the channels); 5 payment pages per booking; 6 per hour per connection (stored as a daily-rotated hash for one hour).
- **Test mode**: the guest sees a notice, e-mail subjects start with `[TEST]`, the admin shows "Prova". After switching to `live`, test bookings no longer block nights or count in the dashboard.
- **Billing data**: address, postcode, city, country; optional tax code; company name, VAT number and SDI code behind a checkbox (CSS `:has()`). Italian codice fiscale and partita IVA are checked with their check digits. Stored with the booking, never sent to SumUp.
- **Admin**: each booking shows its payment block and "Verifica con SumUp"; unfinished payments are listed but are not counted as requests.

Another provider (Viva Wallet, Stripe Checkout) is one class implementing `src/Payment/HostedCheckout.php`.

**Not verified against the real SumUp.** The suite runs against `tests/fake-sumup.php`; the request and response fields in `src/Payment/SumUpCheckout.php` follow SumUp's checkout API as I know it and must be tried with the client's sandbox keys before going live. No real payment was ever attempted.

## Owner app (PWA) and phone notifications

The admin installs on the phone as an app and notifies the owner. Nothing is added to the public site.

- **Files served without login**: `/admin/manifest.webmanifest`, `/admin/sw.js` (source: `resources/sw.js`), `/admin/offline`. The scope is `/admin` without trailing slash (header `Service-Worker-Allowed`), with a fallback to `/admin/`.
- **Service worker**: shows notifications, sets the number on the app icon, opens the right request when a notification is tapped, shows an offline page. It stores only the offline page, the admin stylesheet and one icon — never admin pages.
- **Install banner**: after login, on phones only. Android/Chrome: "Installa"; iPhone: the three Safari steps. "Non ora" hides it for 14 days on that device.
- **Notifications**: Account → "Notifiche sul telefono" shows this device's state (on, off, blocked, not possible, "install first" on iPhone), the account's devices with "Togli", a test notification, the push service's reply per device when it failed, and the last notification the site sent. Inside the installed app an invitation appears while the device is not subscribed.
- **When**: new stay request, booking paid, payment to check, new contact message — to every device of both accounts, after the page has been sent to the guest. With online payment on, the notification leaves when the payment is confirmed, not when the guest opens the payment page.
- **What travels**: title, dates, number of guests, amount, the page to open and the number to read. No names, contacts or message text.
- **Server** (`src/Push`): VAPID keys created on first use in `storage/data/notifiche.json` with the devices; payload encrypted per RFC 8291 and signed per RFC 8292 with OpenSSL and cURL only (`tests/push-check.php` reproduces the RFC 8291 example byte for byte). Endpoints must be https on Google, Apple, Mozilla or Microsoft push hosts; 10 devices per account, 30 in total; subscriptions answering 404/410 are removed.
- **Icons**: `public/assets/img/app/`, rebuilt with `node tools/build-brand.cjs` (see "Logo").

Needs https in production (service workers and push do not work on plain http, except on localhost). iPhone: iOS 16.4+, notifications only in the installed app, which has its own login.

**Not verified on real phones or against real push services.** The suite uses a fake push service that checks the VAPID signature and lets the test decrypt the message, a stubbed `PushManager`, and emulated Android/iPhone screens. Installing on a real Android and a real iPhone and sending the test notification is the first thing to do on the staging domain.

## Images (`/admin/immagini`) and site texts (`/admin/testi`)

Both are for the agency account; the owner gets a 404 on them and has **Foto dell’appartamento** (`/admin/alloggio/foto`) instead: upload, descriptions, the big photo of the apartment page and the gallery.

### Images
- **Upload pipeline** (`src/Media/Processor.php`, GD): JPG, PNG or WebP up to 15 MB and 60 megapixels; turned upright from EXIF; written again as WebP + JPG at 720 and 1440 px with a weight cap, plus the blurred stand-in shown while the photo loads. Only the pixels survive and the site chooses the file name, so a program hidden in a picture does not. Refusals say what to do: not an image, HEIC from an iPhone, too small (under 1200 × 700), too heavy, too many pixels.
- **Files** go to `public/assets/media/` (own `.htaccess`, not in git, never deleted — an older version in the history may still point to them). Every upload gets a new name, so year-long browser caches never show the old picture. Back this folder up with `storage/`.
- **Where photos appear**: each place (the six photos of the home opening, home presentation, two on the apartment page, the photo beside the story on Il quartiere, booking summary, three in the menu, social preview, apartment opening) chooses a photo from the library; the gallery can be reordered, extended and trimmed.
- **Per photo**: description in each language (required), author (agency only; shown as “Foto di …” in the gallery), a point of interest that stays in view where the photo is cropped, replace the file, restore the original, delete (uploaded photos not in use).
- **Site icon**: a square PNG of 512 px or more becomes the browser icon, the Apple icon and the icons of the owner app. The header mark is typeset, not an image, so there is no logo slot; the logo in e-mails stays `email-logo.png`.
- **Server limit**: `public/.user.ini` asks PHP for 16 MB uploads. Where the host ignores it, set `upload_max_filesize` and `post_max_size` in the hosting panel; the page shows the real limit.

Differences from the brief, on purpose: photos keep their own proportions and are cropped by the page (with the point of interest) instead of one file per ratio; the working size is 2600 px but the largest published file is 1440 px, as for the shipped photos.

### Site texts
- Every sentence of both languages and of the e-mails (about 370 per language), one group at a time, in three families: important, for Google, secondary.
- Only differences from `content/lang/*.php` are saved (`texts.<language>` in the overrides), so a release can add sentences without erasing edits. An emptied field, “Ripristina” on a sentence, or “Ripristina tutti” on a page go back to the original, which is shown next to each changed sentence.
- Protected: `:placeholders` and `[text|page]` link markers must stay; `<` and `>` are refused (texts are shown as written, never as HTML).
- **Preview**: the public page sits in a frame next to the form; the sentence in the focused field is outlined and follows the typing. Nothing reaches the site before saving. Groups without a page (e-mails, Google, errors, payment) have no preview. For this, public pages now allow frames from the same site only (`frame-ancestors 'self'`); admin pages still allow none.
- Every save of images and texts is a version in **Cronologia**.

Not verified: uploads on the real host (PHP limits, GD with WebP, folder permissions), real phone photos (the suite draws its own pictures, including a sideways one with an EXIF note).

## Preview gate (`/admin/accesso`, agency)

While it is on, every public address answers with a page asking for the access code, in the language of the address.

- **On/off and code** in the admin; the code is stored in `storage/data/access.json` and shown there to be passed on (it is a shared code, not a password). `SITE_ACCESS_CODE` in `.env` wins: a value closes the site with that code (not shown in the admin), `off` keeps it open.
- **Not gated**: `/admin`, the payment notice, the calendar link for the channels, the guest's calendar link. Whoever is signed in to the admin sees the site without the code, so the texts preview keeps working.
- **The gate page** carries nothing of the site: its background is `public/assets/img/gate.jpg`, one photo blurred beyond recognition by `php tools/build-gate-image.php`. Answers 200 (422 after a wrong code) with `noindex` and `no-store`; `robots.txt` disallows everything and the sitemap is closed while the gate is on.
- **Codes**: capitals and surrounding spaces are forgiven; ten wrong codes from one connection lock it for 15 minutes; changing the code closes the site again for whoever was inside. A form sent from outside is not processed.
- **Limit**: the gate protects pages. Photos, styles and scripts are plain files served by the web server: whoever knows a photo's exact address can open it.

## Channel switch (`/admin/canali`, agency, test feature)

Disconnects the site from the channels' calendars and reconnects it.

- **Disconnect** (needs a confirmation box): nothing is read from Booking.com or Airbnb any more — not by the public search, not by "Aggiorna ora" — and the nights read before are removed, so they become bookable on the site. The links stay saved. Direct bookings and manual blocks are untouched and listed on the page; the site's own calendar links keep answering.
- **Reconnect**: reads every calendar again at once and says so if a channel does not answer.
- **Warning**: while disconnected, every admin page of both accounts shows it.
- **To remove the feature** delete `src/Booking/ChannelSwitch.php`, `views/admin/channels.php`, the second half of `tests/gate.cjs`, and the lines marked `channel switch` in `src/App.php`, `src/Booking/ExternalCalendars.php`, `src/Controller/AdminController.php` and `views/admin/layout.php`.

## Release build, preflight, deploy guide

### Release build
```bash
php tools/build-release.php --prova=https://prova.example.it --produzione=https://www.example.it
```
- Copies `src/`, `views/`, `content/`, `public/`, `resources/sw.js`, `tools/preflight.php` and an empty `storage/` skeleton into a clean folder, writes `config/versione.php` (date + commit, `+modifiche` if git is dirty) and rebuilds the gate background.
- **Tests the copy, not the working tree**: with no `.env` and no data it requests every page in every language, the 404, robots, sitemap, the first booking step, the admin login, the manifest and the service worker — once at the root of a domain and once inside a sub-folder. It stops on a wrong status, a PHP warning in the log, a static file that is asked for and missing, a link or style-sheet address that would leave the folder, a PHP syntax error anywhere, or a file that must not ship (`.env`, data, uploads, tests, dev tools, original photos).
- Output: `dist/anfiteatro-romano-assisi-<date>-<time>.zip` with `sito/`, `env/prova.env` and `env/produzione.env` (fresh one-time codes, different in each, never printed), `varianti/` (`.htaccess` forcing https; `index.php` for hosts with a fixed `public_html`), `DEPLOY.md`, `LEGGIMI.txt`. `--tieni` keeps the unpacked folder.
- All of `public/assets` ships, not only what the rendered pages reference: any shipped photo can be chosen later in the admin, and the admin's own files are only requested after login.

### Preflight
One list (`src/Support/Preflight.php`), three doors: `php tools/preflight.php [--senza-rete]` (exit 1 on a block), Admin → **Verifica** (agency), and `/preflight/<PREFLIGHT_TOKEN>` as plain text for hosts without a shell (404 unless the token is set and at least 24 characters).

It checks PHP and extensions (GD with WebP, OpenSSL with prime256v1, cURL, mbstring, EXIF), upload limit, writable folders, `.env` (environment, https address, errors hidden), search engines and gate by environment, the two accounts and leftover activation codes, mail transport/sender/recipients, payment keys and mode, channel switch and channel calendars (re-read in the full run), push keys and devices, values still to confirm, and — in the full run on a real server — that `.env`, the data and the code cannot be fetched from outside.

`APP_ENV` decides severity: in `production` missing accounts, leftover codes, mail on `log`, no recipients, disconnected channels, an http address block; in `staging` they are warnings, but a staging site open to Google blocks.

### Deploy guide
`docs/DEPLOY.md` (Italian, for agency and owner): upload layouts (domain on `public/`, or fixed `public_html`), `.env`, permissions, accounts, mail, SumUp test then live, iCal both ways, the app on the phone, preflight, opening the site, updating, backups, troubleshooting. The web root is wherever `index.php` lives (`App::$publicDir`), which is what makes the `public_html` layout work.

Hosting and domains are **not confirmed by the client**, so the guide is generic for Apache/LiteSpeed shared hosting and the procedure **has not been run on a real host**. `tests/release.cjs` builds from a copy of the project, breaks it in five ways to see the build stop, assembles the `public_html` layout and serves it (pages, admin, an upload), and runs the preflight by environment.

## Configuration (.env editor)

Admin → **Configurazione** (agency only; the owner gets 404). Code: `src/Admin/Environment.php`, `views/admin/configuration.php`.

- **Fields**: every key of `.env.example`, grouped (site, bookings, payment, mail, codes), with a plain name, help and the key beside it. Validation per type (address, e-mail, list of e-mails, whole number with limits, allowed values, host name, languages that really have texts); never a newline, never quotes at the ends (the reader would strip them).
- **Secrets** (SMTP password, SumUp keys, activation codes, preflight code, access code) are never sent to the page: only "Impostato, N caratteri". An empty box keeps the value; a checkbox empties it. A secret typed in a refused save is not printed back.
- **Every write asks the agency's password.** Five wrong passwords close the session. The password is checked before anything else.
- **Writing**: only the changed lines are rewritten; comments, commented-out lines and unknown lines stay; new keys go at the end. The file is written beside itself and renamed.
- **Copies**: the file is copied to `storage/config/` before each write; the last 10 are kept; restore (password again) puts back the file of before a change and copies the current one first.
- **Log**: `storage/data/config-log.json`, who changed which keys and when, never a value. The confirmation message names keys only.
- **"Da guardare"**: debug on outside development, production without https, test site visible to Google, payment without keys or live outside production, mail on `log`, SMTP without host or password, leftover activation codes, a preflight code that is too short.
- **Hosting values**: a key set in the hosting environment wins and is shown read-only. If the file (or the copies folder) cannot be written the whole page is read-only and says so.
- `APP_ENV_FILE` (hosting environment only) moves the file elsewhere; the tests use it so the real `.env` is never touched.
- Tests: `node tests/config.cjs`.
