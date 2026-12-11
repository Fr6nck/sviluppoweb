// Admin panel suite: account creation with setup tokens, roles (404 for the manager on
// super-admin sections), requests, settings and unit forms reaching the public site, FAQ,
// history restore, password reset, lockout, CSRF, and axe-core on every admin page in
// light and dark themes at 320 / 390 / 1366 px.
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const startServer = require('./server.cjs');

const SHOTS = process.env.SHOTS_DIR || '';
const axeSource = fs.readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');
const failures = [];
const fail = (msg) => { failures.push(msg); console.log('  ✗ ' + msg); };
const check = (ok, msg) => { if (!ok) fail(msg); };
const T1 = 'setup-token-manager-123', T2 = 'setup-token-super-456';
const PW_M = 'casa-di-prova-2026', PW_S = 'studio-di-prova-2026';

async function audit(page, label) {
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  if (overflow > 0) fail(`${label}: horizontal scroll (${overflow}px)`);
  await page.evaluate(axeSource);
  const result = await page.evaluate(() => axe.run(document, { runOnly: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'] }));
  for (const v of result.violations) fail(`${label}: axe ${v.id} — ${v.nodes.length} node(s): ${v.nodes[0].target.join(' ')}`);
}
const login = async (page, base, user, password) => {
  await page.goto(base + '/admin/login');
  await page.fill('#user', user);
  await page.fill('#password', password);
  await page.click('button[type=submit]');
};
const save = (page) => page.click('.savebar button');

(async () => {
  const server = await startServer(8092, { ADMIN_SETUP_TOKEN: T1, SUPERADMIN_SETUP_TOKEN: T2 });
  const B = server.base;
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 850 } });
  const page = await ctx.newPage();
  page.on('pageerror', (e) => fail(`JS error: ${e.message}`));
  const status = async (url) => (await ctx.request.get(B + url, { maxRedirects: 0 })).status();

  // --- account creation ---
  check((await status('/admin')) === 303, 'admin without login must redirect to the login page');
  check((await status('/admin/setup')) === 404, 'setup without token must be 404');
  check((await status('/admin/super?token=wrong')) === 404, 'super setup with a wrong token must be 404');
  await page.goto(`${B}/admin/setup?token=${T1}`);
  await page.fill('#user', 'gestore'); await page.fill('#password', 'corta'); await page.fill('#repeat', 'corta');
  await page.$eval('form', (f) => { f.noValidate = true; });
  await page.click('button[type=submit]');
  check(await page.locator('.alert--error').count(), 'setup: a short password must be refused');
  await audit(page, 'setup page');
  await page.fill('#user', 'gestore'); await page.fill('#password', PW_M); await page.fill('#repeat', PW_M);
  await page.click('button[type=submit]');
  check(page.url().endsWith('/admin/login'), 'setup: should land on login after creating the account');
  check((await status(`/admin/setup?token=${T1}`)) === 404, 'setup must be 404 once the account exists');
  await page.goto(`${B}/admin/super?token=${T2}`);
  await page.fill('#user', 'agenzia'); await page.fill('#password', PW_S); await page.fill('#repeat', PW_S);
  await page.click('button[type=submit]');

  // --- seed the inbox through the public forms ---
  const iso = (days) => new Date(Date.now() + days * 864e5).toISOString().slice(0, 10);
  await page.goto(`${B}/it/prenota?passo=dati&arrivo=${iso(10)}&partenza=${iso(13)}&ospiti=2`);
  await page.fill('#first_name', 'Giulia'); await page.fill('#last_name', 'Verdi'); await page.fill('#email', 'giulia@example.com');
  await page.fill('#phone', '+39 000 111222'); await page.fill('#country', 'Italia'); await page.check('#privacy');
  await page.click('form.form button[type=submit]');
  await page.goto(B + '/en/contact');
  await page.selectOption('#subject', 'house'); await page.fill('#name', 'John Smith'); await page.fill('#email', 'john@example.com');
  await page.fill('#message', 'Is the kitchen fully equipped?'); await page.check('#privacy');
  await page.click('form.form button[type=submit]');

  // --- manager ---
  await login(page, B, 'gestore', 'password-sbagliata');
  check(await page.locator('.alert--error').count(), 'login: wrong password must show an error');
  await audit(page, 'login page');
  await login(page, B, 'gestore', PW_M);
  check((await page.textContent('h1')) === 'Bacheca', 'login: manager should reach the dashboard');
  const unread = await page.textContent('.tile--strong .tile__num');
  check(unread === '2', `dashboard: two requests to read, found ${unread} — inbox: ${fs.readFileSync(server.storage + '/data/inbox.json', 'utf8').length} bytes, url ${page.url()}`);
  check((await page.textContent('.side .badge')).startsWith('2'), 'sidebar badge should show 2');
  check(await page.locator('#da-completare .todo li').count() > 10, 'dashboard: "Da completare" should list the missing values');
  const admin = await ctx.request.get(B + '/admin');
  check(admin.headers()['cache-control'] === 'no-store', 'admin responses must be no-store');
  check((await status('/admin/faq')) === 404, 'manager must get 404 on FAQ');
  check((await status('/admin/cronologia')) === 404, 'manager must get 404 on history');
  if (SHOTS) await page.screenshot({ path: path.join(SHOTS, 'admin-dashboard.png'), fullPage: true });

  // settings: errors, then a save that reaches the public site
  await page.goto(B + '/admin/casa');
  await page.fill('#f-contacts-email', 'non-una-mail');
  await page.fill('#f-stay-pets-it', 'Non ammessi');
  await save(page);
  check((await page.locator('.error').count()) === 2, 'house form: bad e-mail and half-translated field must both be refused');
  await audit(page, 'house form with errors');
  await page.fill('#f-contacts-email', 'info@example.com');
  await page.fill('#f-contacts-phone', '+39 075 000000');
  await page.fill('#f-stay-pets-en', 'Not allowed');
  await page.fill('#f-stay-checkin_from', '15:00');
  await page.fill('#f-stay-min_nights', '2');
  await page.fill('#f-stay-tourist_tax-amount', '2,50');
  await save(page);
  check(await page.locator('.alert--ok').count(), 'house form: should confirm the save');
  check((await page.inputValue('#f-stay-tourist_tax-amount')) === '2,5', 'house form: saved amount should show back');
  let html = await (await ctx.request.get(B + '/it/contatti')).text();
  check(html.includes('+39 075 000000') && html.includes('info@example.com'), 'public contact page should show the saved phone and e-mail');
  html = await (await ctx.request.get(B + '/en/practical-info')).text();
  check(html.includes('Not allowed') && html.includes('15:00') && html.includes('2 nights') && html.includes('€ 2.50'), 'public info page should show pets, check-in, minimum stay and tax');
  check((await status(`/it/prenota?passo=dati&arrivo=${iso(20)}&partenza=${iso(21)}&ospiti=2`)) === 422, 'booking: the saved minimum stay (2 nights) must be enforced');
  await page.goto(B + '/admin/alloggio');
  check(!(await page.locator('#f-occupancy-max').count()), 'manager must not see the capacity field');

  // requests
  await page.goto(B + '/admin/richieste');
  check((await page.locator('tbody tr').count()) === 2, 'requests: two rows expected');
  await page.goto(B + '/admin/richieste?q=giulia');
  check((await page.locator('tbody tr').count()) === 1, 'requests: search by name should find one');
  await page.click('tbody a');
  check((await page.textContent('.card__head .status')) === 'Letta', 'opening a request marks it as read');
  if (SHOTS) await page.screenshot({ path: path.join(SHOTS, 'admin-request.png'), fullPage: true });
  await page.selectOption('#stato', 'confirmed');
  await page.click('#status-title ~ form button');
  check((await page.textContent('.card__head .status')) === 'Confermata', 'status should change to confirmed');
  const bookingUrl = page.url();
  await page.goto(B + '/admin/richieste?stato=new');
  await page.click('tbody a');
  await page.check('input[name=conferma]');
  await page.click('.card--danger button');
  check((await page.locator('tbody tr').count()) === 1, 'delete with confirmation should remove the message');
  const forged = await ctx.request.post(bookingUrl, { form: { azione: 'elimina', conferma: '1' } });
  check(forged.status() === 403, 'POST without token must be 403');

  // --- super admin, in a second browser session ---
  const ctxS = await browser.newContext({ viewport: { width: 1366, height: 850 } });
  const sp = await ctxS.newPage();
  sp.on('pageerror', (e) => fail(`JS error: ${e.message}`));
  await login(sp, B, 'agenzia', PW_S);
  await sp.goto(B + '/admin/alloggio');
  await sp.fill('#f-occupancy-max', '3'); await sp.fill('#f-beds', '1'); await sp.fill('#f-bathrooms', '1');
  await save(sp);
  check((await sp.locator('input[id^="f-rates-"]').count()) === 3, 'capacity 3 should show three rate fields');
  await sp.fill('#f-rates-1', '70'); await sp.fill('#f-rates-2', '85'); await sp.fill('#f-rates-3', '100,50');
  await save(sp);
  check((await sp.inputValue('#f-rates-3')) === '100,5', 'rates should be saved');
  await sp.fill('#f-occupancy-max', '2');
  await save(sp);
  check((await sp.locator('input[id^="f-rates-"]').count()) === 2, 'lowering capacity removes the rate fields above it');
  await sp.fill('#f-occupancy-max', '3');
  await save(sp);
  check((await sp.inputValue('#f-rates-3')) === '', 'a rate removed by lowering capacity must not come back');
  check((await status(`/it/prenota?passo=dati&arrivo=${iso(20)}&partenza=${iso(23)}&ospiti=4`)) === 422, 'booking: more guests than the capacity must be refused');

  await sp.goto(B + '/admin/faq');
  const before = await sp.locator('section.card').count();
  await sp.fill('#faq-new-q-it', 'Domanda di prova?');
  await sp.$$eval('form', (forms) => forms.forEach((f) => { f.noValidate = true; })); // let the server answer, not the browser
  await sp.click('button[value=aggiungi]');
  check(await sp.locator('.alert--error').count(), 'FAQ: a question missing a language must be refused');
  await sp.fill('#faq-new-q-it', 'Domanda di prova?'); await sp.fill('#faq-new-q-en', 'Test question?');
  await sp.fill('#faq-new-a-it', 'Risposta di prova.'); await sp.fill('#faq-new-a-en', 'Test answer.');
  await sp.click('button[value=aggiungi]');
  check((await sp.locator('section.card').count()) === before + 1, 'FAQ: the new question should be listed');
  check((await (await ctxS.request.get(B + '/en/')).text()).includes('Test question?'), 'FAQ: the new question should be on the public home');
  await sp.locator('button[value=su]').last().click();
  check((await sp.locator('section.card h2').nth(before - 2).textContent()).includes('Domanda di prova?'), 'FAQ: move up should reorder');

  await sp.goto(B + '/admin/cronologia');
  check((await sp.locator('tbody tr').count()) >= 6, 'history should list the saved versions');
  await sp.locator('tbody tr').nth(2).locator('button').click(); // the version before the question was added
  check(!(await (await ctxS.request.get(B + '/en/')).text()).includes('Test question?'), 'history: restoring should remove the question from the site');

  // every page, both themes, three widths
  const pages = ['', '/richieste', bookingUrl.replace(B + '/admin', ''), '/casa', '/alloggio', '/faq', '/cronologia', '/account'];
  for (const theme of ['light', 'dark']) {
    for (const width of [320, 390, 1366]) {
      const c = await browser.newContext({ viewport: { width, height: 800 }, colorScheme: theme, storageState: await ctxS.storageState() });
      const p = await c.newPage();
      for (const url of pages) {
        const r = await p.goto(B + '/admin' + url);
        check(r.status() === 200, `${url} @${width} ${theme}: HTTP ${r.status()}`);
        check((await p.locator('h1').count()) === 1, `${url}: one h1 expected`);
        await audit(p, `admin${url || '/'} @${width} ${theme}`);
      }
      if (SHOTS && width !== 320) await p.goto(B + '/admin'), await p.screenshot({ path: path.join(SHOTS, `admin-${theme}-${width}.png`), fullPage: true });
      await c.close();
    }
  }
  // the theme button stores the choice in a cookie read by the server
  await sp.goto(B + '/admin/casa');
  check((await sp.locator('.top__tools button:visible').count()) === 2, 'only one theme button should be visible next to "Esci"');
  await sp.click('.theme-to-dark');
  check((await sp.getAttribute('html', 'data-theme')) === 'dark' && sp.url().endsWith('/admin/casa'), 'theme button should switch to dark and stay on the page');
  if (SHOTS) await sp.screenshot({ path: path.join(SHOTS, 'admin-form-dark.png') });

  // --- password reset by the agency closes the manager's session ---
  await sp.goto(B + '/admin/account');
  await sp.fill('#reset-new', 'provvisoria-2026'); await sp.fill('#reset-current', PW_S);
  await sp.click('#reset-title ~ form button');
  check(await sp.locator('.alert--ok').count(), 'reset: should confirm');
  await page.goto(B + '/admin/richieste');
  check(page.url().endsWith('/admin/login'), 'reset: the manager session must be closed');
  await login(page, B, 'gestore', 'provvisoria-2026');
  await page.goto(B + '/admin/richieste');
  check(page.url().endsWith('/admin/account'), 'reset: the manager must choose a new password first');
  await page.fill('#current', 'provvisoria-2026'); await page.fill('#new', 'nuova-password-2026'); await page.fill('#repeat', 'nuova-password-2026');
  await page.click('#own-title ~ form button');
  await page.goto(B + '/admin/richieste');
  check(page.url().endsWith('/admin/richieste'), 'after choosing a password the manager can work again');

  // --- lockout: 5 wrong attempts, then even the right password is refused for 15 minutes ---
  const ctxL = await browser.newContext();
  const lp = await ctxL.newPage();
  for (let i = 0; i < 5; i++) await login(lp, B, 'gestore', 'sbagliata-' + i);
  await login(lp, B, 'gestore', 'nuova-password-2026');
  check((await lp.textContent('.alert--error')).includes('15 minuti'), 'lockout: sixth attempt must be locked even with the right password');

  await browser.close();
  server.stop();
  for (const line of server.phpProblems()) fail('PHP log: ' + line);
  console.log(failures.length ? `\n${failures.length} problem(s)` : '\nAll admin checks passed');
  process.exit(failures.length ? 1 : 0);
})();
