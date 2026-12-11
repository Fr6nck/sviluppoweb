// Smoke suite: every public page in every language, at three widths.
// Checks: HTTP status, no untranslated keys, no JS errors, no third-party requests,
// no horizontal scroll, axe-core (WCAG 2.0/2.1/2.2 A/AA + best practices), then the
// menu, the lightbox, the contact form and the booking request flow.
// Starts its own server with a temporary storage folder:  npm test
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const startServer = require('./server.cjs');
let BASE = '';
const SHOTS = process.env.SHOTS_DIR || '';
const axeSource = fs.readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');
const pages = ['/it/', '/it/appartamento', '/it/quartiere', '/it/informazioni', '/it/contatti', '/it/prenota', '/it/privacy',
  '/en/', '/en/apartment', '/en/neighbourhood', '/en/practical-info', '/en/contact', '/en/book', '/en/privacy'];
const widths = [320, 390, 1366];
const failures = [];
const fail = (msg) => { failures.push(msg); console.log('  ✗ ' + msg); };

async function audit(page, label) {
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  if (overflow > 0) fail(`${label}: horizontal scroll (${overflow}px)`);
  await page.evaluate(axeSource); // through the debugger, so the site's strict CSP stays on
  const result = await page.evaluate(() => axe.run(document, { runOnly: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'] }));
  for (const v of result.violations) fail(`${label}: axe ${v.id} — ${v.nodes.length} node(s): ${v.nodes[0].target.join(' ')}`);
}

(async () => {
  const server = await startServer(8091);
  BASE = server.base;
  const browser = await chromium.launch();
  for (const width of widths) {
    const context = await browser.newContext({ viewport: { width, height: 800 }, reducedMotion: 'reduce' });
    const page = await context.newPage();
    page.on('pageerror', (e) => fail(`JS error: ${e.message}`));
    page.on('console', (m) => { if (m.type() === 'error') fail(`console: ${m.text()}`); });
    page.on('request', (r) => { if (!r.url().startsWith(BASE) && !r.url().startsWith('data:')) fail(`third-party request: ${r.url()}`); });
    for (const url of pages) {
      const response = await page.goto(BASE + url, { waitUntil: 'load' });
      const label = `${url} @${width}`;
      if (response.status() !== 200) fail(`${label}: HTTP ${response.status()}`);
      const text = await page.evaluate(() => document.body.innerText);
      const key = text.match(/\b(common|home|unit|area|info|contact|form|errors|booking|footer|privacy|nav|meta|amenities)\.[a-z_]+(\.[a-z_0-9]+)*\b/);
      if (key) fail(`${label}: untranslated key ${key[0]}`);
      if ((await page.locator('h1').count()) !== 1) fail(`${label}: expected exactly one h1`);
      await audit(page, label);
    }
    console.log(`pages checked at ${width}px`);
    await context.close();
  }

  const context = await browser.newContext({ viewport: { width: 1366, height: 850 } });
  const page = await context.newPage();
  page.on('pageerror', (e) => fail(`JS error: ${e.message}`));

  // Menu: opens as a modal dialog, Esc closes it and focus returns to the toggle.
  await page.goto(BASE + '/it/');
  await page.click('[data-menu-open]');
  if (!(await page.locator('dialog#menu[open]').count())) fail('menu did not open');
  if ((await page.getAttribute('[data-menu-open]', 'aria-expanded')) !== 'true') fail('menu toggle aria-expanded not true');
  await audit(page, 'menu open');
  if (SHOTS) await page.screenshot({ path: path.join(SHOTS, 'menu.png') });
  await page.keyboard.press('Escape');
  if (await page.locator('dialog#menu[open]').count()) fail('Esc did not close the menu');

  // Lightbox.
  await page.locator('[data-gallery] a').first().scrollIntoViewIfNeeded();
  await page.locator('[data-gallery] a').first().click();
  if (!(await page.locator('dialog.lightbox[open]').count())) fail('lightbox did not open');
  await page.keyboard.press('ArrowRight');
  if (!(await page.textContent('[data-lightbox-count]')).startsWith('2 /')) fail('lightbox arrow key did not advance');
  await audit(page, 'lightbox open');
  await page.keyboard.press('Escape');

  // Contact form: errors first, then a valid message.
  await page.goto(BASE + '/it/contatti');
  await page.click('form.form button[type=submit]');
  if ((await page.locator('.field__error').count()) < 4) fail('contact: expected inline errors');
  await audit(page, 'contact errors');
  await page.selectOption('#subject', 'house');
  await page.fill('#name', 'Prova Automatica');
  await page.fill('#email', 'prova@example.com');
  await page.fill('#message', 'Messaggio di prova della suite automatica.');
  await page.check('#privacy');
  await page.click('form.form button[type=submit]');
  if (!(await page.locator('.alert--ok').count())) fail('contact: no confirmation after a valid message');

  // Booking request: invalid dates are refused, valid ones reach the details step and then "done".
  const iso = (days) => new Date(Date.now() + days * 864e5).toISOString().slice(0, 10);
  let response = await page.goto(`${BASE}/it/prenota?passo=dati&arrivo=2020-01-10&partenza=2020-01-12&ospiti=2`);
  if (response.status() !== 422 || (await page.locator('form.form').count())) fail('booking: past dates must not open the details form');
  response = await page.goto(`${BASE}/it/prenota?passo=dati&arrivo=${iso(40)}&partenza=${iso(80)}&ospiti=2`);
  if (response.status() !== 422) fail('booking: more than 30 nights must be refused');
  await page.goto(BASE + '/en/book');
  await page.fill('#bar-arrivo', iso(40));
  await page.fill('#bar-partenza', iso(43));
  await page.click('.bar button[type=submit]');
  if (!(await page.locator('.summary').count())) fail('booking: details step not shown');
  await audit(page, 'booking details');
  if (SHOTS) await page.screenshot({ path: path.join(SHOTS, 'booking-details.png'), fullPage: true });
  await page.fill('#first_name', 'Test');
  await page.fill('#last_name', 'Automatico');
  await page.fill('#email', 'test@example.com');
  await page.fill('#phone', '+39 000 0000000');
  await page.fill('#country', 'Italia');
  await page.check('#privacy');
  await page.click('form.form button[type=submit]');
  const ref = await page.locator('.done__ref strong').textContent().catch(() => '');
  if (!/^ARA-\d{6}-[A-Z0-9]{4}$/.test(ref || '')) fail('booking: no reference on the final page');
  await audit(page, 'booking done');

  // A POST without a valid token gets the friendly 403 page.
  const forged = await context.request.post(BASE + '/it/contatti', { form: { _token: 'x', name: 'x' } });
  if (forged.status() !== 403) fail(`CSRF: expected 403, got ${forged.status()}`);
  const notFound = await context.request.get(BASE + '/it/non-esiste');
  if (notFound.status() !== 404) fail(`404 page: got ${notFound.status()}`);

  if (SHOTS) {
    for (const [name, url, width] of [['home-desktop', '/it/', 1366], ['home-phone', '/it/', 390], ['apartment-desktop', '/it/appartamento', 1366], ['area-desktop', '/en/neighbourhood', 1366], ['info-phone', '/it/informazioni', 390]]) {
      const c = await browser.newContext({ viewport: { width, height: 850 }, reducedMotion: 'reduce' });
      const p = await c.newPage();
      await p.goto(BASE + url, { waitUntil: 'networkidle' });
      // Lazy images load as they near the viewport: walk the page once before the capture.
      await p.evaluate(async () => { for (let y = 0; y < document.body.scrollHeight; y += 600) { window.scrollTo(0, y); await new Promise((r) => setTimeout(r, 60)); } window.scrollTo(0, 0); });
      await p.waitForLoadState('networkidle');
      await p.screenshot({ path: path.join(SHOTS, name + '.png'), fullPage: true });
      await c.close();
    }
  }
  await browser.close();
  server.stop();
  for (const line of server.phpProblems()) fail('PHP log: ' + line);
  console.log(failures.length ? `\n${failures.length} problem(s)` : '\nAll checks passed');
  process.exit(failures.length ? 1 : 0);
})();
