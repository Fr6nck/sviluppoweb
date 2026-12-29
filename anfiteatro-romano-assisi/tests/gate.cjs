// Preview gate and channel switch.
// Gate: every public URL asks for the code, machine routes and the admin do not; right, wrong and too many codes;
// a changed code closes the site again; .env wins; no content of the site in the gate page; roles; axe.
// Channel switch: disconnecting drops the nights read from the channel and stops reading, keeps the link, the
// direct bookings and the manual blocks; reconnecting reads again at once; both accounts are warned.
const { chromium } = require('playwright');
const { spawn } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');
const startServer = require('./server.cjs');

const SHOTS = process.env.SHOTS_DIR || '';
const axeSource = fs.readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');
const failures = [];
const fail = (msg) => { failures.push(msg); console.log('  ✗ ' + msg); };
const check = (ok, msg) => { if (!ok) fail(msg); };
const T1 = 'setup-token-manager-123', T2 = 'setup-token-super-456';
const PW_M = 'casa-di-prova-2026', PW_S = 'studio-di-prova-2026';
const day = (n) => new Date(Date.now() + n * 864e5).toISOString().slice(0, 10);

async function audit(page, label) {
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  if (overflow > 0) fail(`${label}: horizontal scroll (${overflow}px)`);
  await page.evaluate(axeSource);
  const result = await page.evaluate(() => axe.run(document, { runOnly: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'] }));
  for (const v of result.violations) fail(`${label}: axe ${v.id} — ${v.nodes.length} node(s): ${v.nodes[0].target.join(' ')}`);
}
async function account(browser, B, role, token, user, password) {
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  const page = await ctx.newPage();
  page.on('pageerror', (e) => fail(`JS error (${user}): ${e.message}`));
  await page.goto(`${B}/admin/${role}?token=${token}`);
  await page.fill('#user', user); await page.fill('#password', password); await page.fill('#repeat', password);
  await page.click('button[type=submit]');
  await page.fill('#user', user); await page.fill('#password', password);
  await page.click('button[type=submit]');
  await page.waitForSelector('h1');
  return { ctx, page };
}
const flash = async (page) => (await page.locator('main > .alert--ok, main > .alert--error').first().textContent().catch(() => '')) || '';

async function gate(browser) {
  const server = await startServer(8181, { ADMIN_SETUP_TOKEN: T1, SUPERADMIN_SETUP_TOKEN: T2, APP_NOINDEX: '0' });
  const B = server.base;
  const { ctx: sctx, page: sp } = await account(browser, B, 'super', T2, 'agenzia', PW_S);
  const { ctx: mctx, page: mp } = await account(browser, B, 'setup', T1, 'gestore', PW_M);
  const fresh = () => browser.newContext({ viewport: { width: 1366, height: 900 }, reducedMotion: 'reduce' });
  const anon = await fresh();
  const pub = await anon.newPage();

  check((await mctx.request.get(B + '/admin/accesso')).status() === 404 && (await mctx.request.get(B + '/admin/canali')).status() === 404, 'owner must get 404 on site access and channels');
  check((await (await anon.request.get(B + '/it/')).text()).includes('<nav'), 'before: the site is open');
  check((await (await anon.request.get(B + '/robots.txt')).text()).includes('Allow: /'), 'before: robots allows (APP_NOINDEX=0 in this test)');

  // ---------- admin page ----------
  await sp.goto(B + '/admin/accesso');
  await audit(sp, 'access page (open)');
  await sp.check('input[name=stato][value=on]');
  await sp.click('button[value=salva]');
  check((await sp.locator('.card .alert--error').textContent()).includes('serve un codice'), 'closing without a code must be refused');
  await sp.fill('#codice', 'abc');
  await sp.click('button[value=salva]');
  check((await sp.locator('.card .alert--error').textContent()).includes('da 6 a 40'), 'a short code must be refused');
  check((await (await anon.request.get(B + '/it/')).text()).includes('<nav'), 'refused saves leave the site open');
  await sp.click('button[value=genera]');
  const proposed = await sp.inputValue('#codice');
  check(/^[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/.test(proposed), `"propose a code" should fill a readable code, got ${proposed}`);
  check((await (await anon.request.get(B + '/it/')).text()).includes('<nav'), 'a proposed code is not saved until "Salva"');
  await sp.fill('#codice', 'Assisi-2026');
  await sp.check('input[name=stato][value=on]');
  await sp.click('button[value=salva]');
  check((await flash(sp)).includes('Sito chiuso'), 'closing with a valid code');
  check((await sp.textContent('.code-big')) === 'Assisi-2026', 'the agency can read the code to pass it on');
  await audit(sp, 'access page (closed)');
  if (SHOTS) await sp.screenshot({ path: path.join(SHOTS, 'access-admin.png'), fullPage: true });

  // ---------- what is closed, what is not ----------
  for (const url of ['/', '/it/', '/en/apartment', '/it/prenota', '/it/contatti', '/it/pagina-che-non-esiste', '/sitemap.xml', '/xx/']) {
    const r = await anon.request.get(B + url);
    const body = await r.text();
    check(r.status() === 200 && body.includes('name="access_code"'), `${url} must answer with the access-code page`);
    check(!body.includes('<nav') && !/Piazza|IT054001|assets\/img\/photos|assets\/media/.test(body), `${url}: the gate page must carry nothing of the site`);
    check(r.headers()['x-robots-tag'] === 'noindex, nofollow' && r.headers()['cache-control'] === 'no-store', `${url}: noindex and no-store`);
  }
  check((await (await anon.request.get(B + '/robots.txt')).text()).includes('Disallow: /'), 'closed: robots.txt disallows everything');
  check((await (await anon.request.get(B + '/en/')).text()).includes('Site in preview'), 'the gate page speaks the language of the address');
  const exportUrl = await (async () => { await sp.goto(B + '/admin/calendario'); return sp.inputValue('#export-url-booking'); })();
  const ical = await anon.request.get(exportUrl);
  check(ical.status() === 200 && (await ical.text()).includes('BEGIN:VCALENDAR'), 'the calendar for the channels is not gated');
  check((await anon.request.post(B + '/pagamenti/sumup', { data: { id: 'unknown-payment-id' } })).status() === 204, 'the payment notice is not gated');
  check((await anon.request.get(B + '/admin/login')).status() === 200 && (await anon.request.get(B + '/admin/manifest.webmanifest')).status() === 200, 'the admin is not gated');
  check((await anon.request.get(B + '/assets/css/site.css')).status() === 200, 'styles of the gate page load');
  // A form sent to a closed site is not processed.
  const inboxBefore = fs.existsSync(server.storage + '/data/inbox.json') ? fs.readFileSync(server.storage + '/data/inbox.json', 'utf8') : '';
  await anon.request.post(B + '/it/contatti', { form: { name: 'Intruso', email: 'x@example.com', message: 'ciao', privacy: '1', subject: 'other' } });
  check((fs.existsSync(server.storage + '/data/inbox.json') ? fs.readFileSync(server.storage + '/data/inbox.json', 'utf8') : '') === inboxBefore, 'closed: a contact form sent from outside is not accepted');
  // Signed-in accounts walk through; the texts preview keeps working.
  check((await (await mctx.request.get(B + '/it/')).text()).includes('<nav'), 'the owner, signed in, sees the site');
  await sp.goto(B + '/admin/testi?pagina=home&lingua=it');
  check(await sp.frameLocator('[data-preview]').locator('nav').first().count() === 1, 'the texts preview shows the site, not the gate');
  await mp.goto(B + '/admin');
  check((await mp.textContent('.alert--notice')).includes('anteprima') && await mp.locator('.alert--notice a').count() === 0, 'owner dashboard: told that the site is in preview, without a link they cannot open');
  await sp.goto(B + '/admin');
  check(await sp.locator('.alert--notice a[href$="/admin/accesso"]').count() === 1, 'agency dashboard: notice with the link');

  // ---------- the gate page itself ----------
  await pub.goto(B + '/it/appartamento?da=test');
  await audit(pub, 'gate page');
  check(await pub.evaluate(() => document.activeElement && document.activeElement.id) === 'access_code', 'gate: the code field has the focus');
  if (SHOTS) await pub.screenshot({ path: path.join(SHOTS, 'gate.png') });
  await pub.fill('#access_code', 'sbagliato');
  await pub.click('button[type=submit]');
  check((await pub.textContent('#access-error')).includes('non è corretto') && await pub.getAttribute('#access_code', 'aria-invalid') === 'true', 'gate: a wrong code is refused with a message tied to the field');
  await audit(pub, 'gate page with error');
  const tokenless = await anon.request.post(B + '/it/', { form: { access_code: 'Assisi-2026' } });
  check((await tokenless.text()).includes('troppo a lungo'), 'gate: the right code without the form token does not open');
  await pub.fill('#access_code', ' assisi-2026 ');
  await pub.click('button[type=submit]');
  check(pub.url() === B + '/it/appartamento?da=test' && await pub.locator('nav').first().count() === 1, `gate: the right code (capitals and spaces forgiven) opens the page that was asked for, got ${pub.url()}`);
  check((await pub.locator('meta[name=robots]').getAttribute('content')).includes('noindex'), 'closed site: pages stay noindex for whoever is inside');
  check((await (await anon.request.get(B + '/en/')).text()).includes('<nav'), 'once inside, every page opens');
  check((await (await (await fresh()).request.get(B + '/it/')).text()).includes('access_code'), 'another browser is still outside');

  // Changed code: everyone out again.
  await sp.goto(B + '/admin/accesso');
  await sp.fill('#codice', 'Nuovo-Codice-77');
  await sp.click('button[value=salva]');
  check((await (await anon.request.get(B + '/it/')).text()).includes('access_code'), 'a changed code closes the site again for who was inside');

  // Too many wrong codes.
  const guesser = await (await fresh()).newPage();
  await guesser.goto(B + '/it/');
  for (let i = 0; i < 9; i++) { await guesser.fill('#access_code', 'tentativo-' + i); await guesser.click('button[type=submit]'); }
  await guesser.fill('#access_code', 'Nuovo-Codice-77');
  await guesser.click('button[type=submit]');
  check((await guesser.textContent('#access-error')).includes('15 minuti'), 'gate: after ten wrong codes even the right one is refused for a while');
  check(!fs.readFileSync(server.storage + '/data/access-tries.json', 'utf8').includes('127.0.0.1'), 'gate: attempts are stored without the plain IP address');

  // Phones, and open again.
  for (const width of [320, 390]) {
    const c = await browser.newContext({ viewport: { width, height: 640 } });
    const p = await c.newPage();
    await p.goto(B + '/en/'); await audit(p, `gate page ${width}`);
    if (SHOTS && width === 390) await p.screenshot({ path: path.join(SHOTS, 'gate-phone.png') });
    await c.close();
  }
  for (const theme of ['light', 'dark']) for (const width of [320, 1366]) {
    const c = await browser.newContext({ viewport: { width, height: 800 }, colorScheme: theme, storageState: await sctx.storageState() });
    const p = await c.newPage();
    for (const url of ['/admin/accesso', '/admin/canali', '/admin']) { await p.goto(B + url); await audit(p, `${url} ${theme} ${width}`); }
    await c.close();
  }
  await sp.goto(B + '/admin/accesso');
  await sp.check('input[name=stato][value=off]');
  await sp.click('button[value=salva]');
  check((await (await anon.request.get(B + '/it/')).text()).includes('<nav') && (await (await anon.request.get(B + '/robots.txt')).text()).includes('Allow: /'), 'opened again: site and robots back to normal');
  check(await sp.inputValue('#codice') === 'Nuovo-Codice-77', 'opening keeps the code for next time');
  server.stop();
  for (const line of server.phpProblems()) fail('PHP log (gate): ' + line);

  // ---------- .env wins ----------
  const forced = await startServer(8182, { SUPERADMIN_SETUP_TOKEN: T2, SITE_ACCESS_CODE: 'Dal-File-Env' });
  const { ctx: fctx, page: fp } = await account(browser, forced.base, 'super', T2, 'agenzia', PW_S);
  const out = await fresh();
  check((await (await out.request.get(forced.base + '/it/')).text()).includes('access_code'), '.env code: the site is closed');
  await fp.goto(forced.base + '/admin/accesso');
  check(!(await fp.textContent('main')).includes('Dal-File-Env') && await fp.locator('#codice').count() === 0, '.env code: not shown in the admin, no form');
  const ftoken = await fp.getAttribute('body', 'data-token');
  await fctx.request.post(forced.base + '/admin/accesso', { form: { _token: ftoken, azione: 'salva', stato: 'off' } });
  check((await (await out.request.get(forced.base + '/it/')).text()).includes('access_code'), '.env code: the admin cannot open the site');
  const op = await out.newPage();
  await op.goto(forced.base + '/it/'); await op.fill('#access_code', 'Dal-File-Env'); await op.click('button[type=submit]');
  check(await op.locator('nav').first().count() === 1, '.env code: it opens the site');
  forced.stop();
  for (const line of forced.phpProblems()) fail('PHP log (.env code): ' + line);
  const off = await startServer(8182, { SUPERADMIN_SETUP_TOKEN: T2, SITE_ACCESS_CODE: 'off' });
  fs.mkdirSync(off.storage + '/data', { recursive: true });
  fs.writeFileSync(off.storage + '/data/access.json', JSON.stringify({ on: true, code: 'Salvato-123' }));
  check((await (await (await fresh()).request.get(off.base + '/it/')).text()).includes('<nav'), 'SITE_ACCESS_CODE=off keeps the site open whatever the admin saved');
  off.stop();
}

async function channelSwitch(browser) {
  const compact = (n) => day(n).replace(/-/g, '');
  const icsFile = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'ara-ics-')), 'calendar.ics');
  const write = (from, to) => fs.writeFileSync(icsFile, ['BEGIN:VCALENDAR', 'VERSION:2.0', 'BEGIN:VEVENT', 'UID:1@fake', `DTSTART;VALUE=DATE:${compact(from)}`, `DTEND;VALUE=DATE:${compact(to)}`, 'SUMMARY:CLOSED', 'END:VEVENT', 'END:VCALENDAR'].join('\r\n'));
  write(30, 33);
  const channel = spawn('php', ['-S', '127.0.0.1:8184', path.join(__dirname, 'fake-channel.php')], { env: { ...process.env, FAKE_ICS_FILE: icsFile } });
  process.on('exit', () => channel.kill());
  const server = await startServer(8183, { ADMIN_SETUP_TOKEN: T1, SUPERADMIN_SETUP_TOKEN: T2, APP_ENV: 'test' });
  const B = server.base;
  const { ctx: sctx, page: sp } = await account(browser, B, 'super', T2, 'agenzia', PW_S);
  const { page: mp } = await account(browser, B, 'setup', T1, 'gestore', PW_M);
  const anon = await browser.newContext();
  const free = async (a, b) => !(await (await anon.request.get(`${B}/it/prenota?passo=dati&arrivo=${day(a)}&partenza=${day(b)}&ospiti=2`)).text()).includes('Queste date non sono disponibili');
  const stored = () => JSON.parse(fs.readFileSync(server.storage + '/data/channels.json', 'utf8'));

  await sp.goto(B + '/admin/calendario');
  await sp.fill('#ical-url-booking', 'http://127.0.0.1:8184/calendar.ics');
  await sp.click('#canale-booking button:has-text("Salva il link")');
  await sp.fill('#dal', day(50)); await sp.fill('#al', day(52)); await sp.fill('#nota', 'Blocco di prova');
  await sp.click('#blocchi button:has-text("Blocca")');
  check(!(await free(30, 33)) && !(await free(50, 52)) && await free(40, 42), 'before: channel nights and the manual block are taken, other nights are free');

  await sp.goto(B + '/admin/canali');
  await audit(sp, 'channels page (connected)');
  check((await sp.textContent('main')).includes('blocco manuale') && (await sp.textContent('main')).includes('1 periodo'), 'page: lists what stays and what was read');
  await sp.click('button[value=scollega]');
  check((await flash(sp)).includes('spunta la casella') && !(await free(30, 33)), 'disconnecting needs the confirmation box');
  await sp.check('input[name=capito]');
  await sp.click('button[value=scollega]');
  check((await flash(sp)).includes('scollegati'), 'disconnect');
  const unit = Object.keys(stored())[0];
  check(stored()[unit].booking.url === 'http://127.0.0.1:8184/calendar.ics' && stored()[unit].booking.periods.length === 0, 'disconnect: link kept, imported nights removed');
  check(await free(30, 33), 'disconnect: channel nights are bookable again on the site');
  check(!(await free(50, 52)), 'disconnect: the manual block is untouched');
  await audit(sp, 'channels page (disconnected)');
  if (SHOTS) await sp.screenshot({ path: path.join(SHOTS, 'channels-disconnected.png'), fullPage: true });
  // Nothing reads the channel while disconnected: not the public search, not "update now".
  write(40, 42);
  await sp.goto(B + '/admin/calendario');
  check((await sp.textContent('.alert--notice')).includes('Canali scollegati'), 'calendar page: says the channels are disconnected');
  await sp.click('#canale-booking button:has-text("Aggiorna ora")');
  check(await free(40, 42) && stored()[unit].booking.periods.length === 0, 'disconnected: "update now" reads nothing');
  await mp.goto(B + '/admin');
  check((await mp.textContent('.alert--notice')).includes('Canali scollegati') && await mp.locator('.alert--notice a').count() === 0, 'owner: warned on the dashboard, without a link to a page they cannot open');
  await mp.goto(B + '/admin/alloggio');
  check(await mp.locator('.alert--notice').count() === 1, 'unit page: warned too');
  const exportUrl = await (async () => { await sp.goto(B + '/admin/calendario'); return sp.inputValue('#export-url-booking'); })();
  check((await (await anon.request.get(exportUrl)).text()).includes(day(50).replace(/-/g, '')), 'disconnected: the site still publishes its own blocks to the channels');

  await sp.goto(B + '/admin/canali');
  await sp.click('button[value=ricollega]');
  check((await flash(sp)).includes('riletti adesso'), 'reconnect');
  check(!(await free(40, 42)) && await free(30, 33), 'reconnect: the calendar is read again at once, with the channel’s current nights');
  check(await sp.locator('.alert--notice').count() === 0, 'reconnect: the warning goes away');
  // Reconnecting while the channel is down: connected, with the reason shown.
  await sp.check('input[name=capito]'); await sp.click('button[value=scollega]');
  fs.writeFileSync(icsFile, 'ERROR');
  await sp.click('button[value=ricollega]');
  check((await flash(sp)).includes('non è riuscita') && (await sp.textContent('.status')).includes('collegati'), 'reconnect with the channel down: connected, and the failure is said');
  const token = await sp.getAttribute('body', 'data-token');
  check((await sctx.request.post(B + '/admin/canali', { form: { _token: 'wrong', azione: 'scollega', capito: '1' } })).status() === 403 && token.length > 10, 'channel switch needs the form token');

  channel.kill();
  server.stop();
  for (const line of server.phpProblems()) fail('PHP log (channels): ' + line);
}

(async () => {
  const browser = await chromium.launch();
  await gate(browser);
  await channelSwitch(browser);
  await browser.close();
  console.log(failures.length ? `\n${failures.length} problem(s)` : '\nAll gate and channel-switch checks passed');
  process.exit(failures.length ? 1 : 0);
})();
