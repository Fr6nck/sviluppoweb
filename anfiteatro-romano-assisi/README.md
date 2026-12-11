# Anfiteatro Romano Assisi — website

Website for the apartment **Anfiteatro Romano Assisi** (Assisi, Piazza Nova, CIN `IT054001C26E019160`), built from
the platform brief. This is the **design base and structure** (milestones 1–2 of the brief, plus the booking flow
in request mode). Visual language inspired by nueve.gr: ink and bone palette, large lowercase serif titles, curly-brace
taglines, full-screen menu, marquee, portrait gallery. Logo, texts, photos and code are this project's own.

## Run it locally

```bash
cp .env.example .env
```

```bash
php -S 127.0.0.1:8080 -t public tools/router.php
```

Then open http://127.0.0.1:8080. Needs PHP 8.2+ with GD. No Composer, no database, no build step.

Tests (Node + Playwright, local only), with the server running:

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
| Booking: dates → details → done, as a **request** saved in `storage/data/inbox.json` | done (request mode) |
| Security: strict CSP (no inline scripts or styles), CSRF, honeypot, Post/Redirect/Get, escaped output, locked `storage/` | done |
| Privacy: no third-party requests, one session cookie, requests deleted after 24 months | done |
| Photos: `tools/build-images.php` builds WebP + JPG at two widths from `resources/photos` | done |

## Not built yet (later milestones of the brief)

Admin panel, e-mails (requests are saved but **nobody is notified yet**), availability calendar and rates, iCal
sync with Booking.com/Airbnb, online payment, preview gate, owner app (PWA, push), release zip and preflight,
deploy guide. Until the calendar exists the booking flow does not check availability, and says so to the guest.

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
tests/      smoke.cjs
```

Fonts: Cormorant (display) and Manrope (text), both SIL Open Font License, self-hosted in `public/assets/fonts`.
