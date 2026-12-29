// Online payment suite against a fake SumUp (tests/fake-sumup.php). No real provider is ever
// called and no real payment is ever made. Covers: price computed on the server, billing data,
// pending → paid once (return page and webhook together), wrong amount → to check, holds,
// limits, provider down, request mode when there is no rate, test/live switch, admin, axe.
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
const day = (n) => { const d = new Date(); d.setHours(12); d.setDate(d.getDate() + n); return d.toISOString().slice(0, 10); };
const FAKE = 'http://127.0.0.1:8151';

async function audit(page, label) {
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  if (overflow > 0) fail(`${label}: horizontal scroll (${overflow}px)`);
  await page.evaluate(axeSource);
  const result = await page.evaluate(() => axe.run(document, { runOnly: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'] }));
  for (const v of result.violations) fail(`${label}: axe ${v.id} — ${v.nodes.length} node(s): ${v.nodes[0].target.join(' ')}`);
}

(async () => {
  const fakeDir = fs.mkdtempSync(path.join(os.tmpdir(), 'ara-sumup-'));
  const fake = spawn('php', ['-S', '127.0.0.1:8151', path.join(__dirname, 'fake-sumup.php')], { env: { ...process.env, FAKE_SUMUP_DIR: fakeDir } });
  process.on('exit', () => fake.kill());
  const checkouts = () => JSON.parse(fs.readFileSync(path.join(fakeDir, 'checkouts.json'), 'utf8'));
  const setCheckout = (id, change) => { const all = checkouts(); Object.assign(all[id], change); fs.writeFileSync(path.join(fakeDir, 'checkouts.json'), JSON.stringify(all)); };

  const env = { ADMIN_SETUP_TOKEN: 'pay-setup-token-1', APP_ENV: 'test', MAIL_TRANSPORT: 'log', MAIL_TO_ADDRESS: 'casa@example.test', MAIL_FROM_ADDRESS: 'sito@example.test',
    PAYMENT_PROVIDER: 'sumup', PAYMENT_MODE: 'test', SUMUP_TEST_API_KEY: 'test-key', SUMUP_TEST_MERCHANT_CODE: 'MTEST', SUMUP_API_BASE: FAKE };
  const server = await startServer(8152, env);
  const B = server.base;
  const data = (name) => path.join(server.storage, 'data', name);
  fs.mkdirSync(path.join(server.storage, 'data'), { recursive: true });
  // The owner's rates: 70 for one guest, 90 for two, none for three (capacity four). Tourist tax 2 €.
  fs.writeFileSync(data('overrides.json'), JSON.stringify({ 'rooms.appartamento': { 'rates.1': 70, 'rates.2': 90, 'occupancy.max': 4 }, settings: { 'stay.tourist_tax.amount': 2 } }));
  const inbox = () => JSON.parse(fs.readFileSync(data('inbox.json'), 'utf8'));
  const byRef = (ref) => inbox().find((r) => r.ref === ref);
  const mails = () => { const d = path.join(server.storage, 'mail'); return fs.existsSync(d) ? fs.readdirSync(d).sort().map((f) => fs.readFileSync(path.join(d, f), 'latin1')) : []; };
  const subject = (raw) => (raw.match(/^Subject: ((?:.*)(?:\r\n .*)*)/m) || [])[1].replace(/\r\n /g, ' ').replace(/=\?UTF-8\?B\?([^?]*)\?=\s*/g, (_, b) => Buffer.from(b, 'base64').toString('utf8'));
  const resetLimits = () => fs.rmSync(data('paylimits.json'), { force: true });

  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  const page = await ctx.newPage();
  page.on('pageerror', (e) => fail(`JS error: ${e.message}`));
  const details = (a, b, guests = 2, lang = 'it') => `${B}/${lang}/${lang === 'it' ? 'prenota' : 'book'}?passo=dati&arrivo=${day(a)}&partenza=${day(b)}&ospiti=${guests}`;
  const free = async (a, b) => (await (await ctx.request.get(details(a, b))).text()).includes('id="first_name"');
  const fill = async (p, name) => {
    await p.fill('#first_name', name); await p.fill('#last_name', 'Prova'); await p.fill('#email', `${name.toLowerCase()}@example.test`);
    await p.fill('#phone', '+39 000 111222'); await p.fill('#country', 'Italia'); await p.check('#privacy');
  };
  const bill = async (p) => { await p.fill('#bill_address', 'Via Roma 1'); await p.fill('#bill_postcode', '06081'); await p.fill('#bill_city', 'Assisi'); await p.fill('#bill_country', 'Italia'); };
  /** A guest goes all the way to the page with the link to the provider. Returns { ref, id (checkout), url }. */
  const book = async (a, b, name, p = page) => {
    await p.goto(details(a, b)); await fill(p, name); await bill(p);
    await p.click('form.form > button[type=submit]');
    const u = new URL(p.url());
    const ref = u.searchParams.get('rif');
    const row = byRef(ref);
    const last = row.payment.attempts[row.payment.attempts.length - 1];
    return { ref, id: last ? last.id : null, url: p.url(), row };
  };
  const notify = (id) => ctx.request.post(`${B}/pagamenti/sumup`, { data: { event_type: 'CHECKOUT_STATUS_CHANGED', id } });

  // --- 1. the details step: price from the server, billing fields ---
  await page.goto(`${B}/it/`);
  check((await page.textContent('.bar')).includes('Prenoti e paghi online'), 'booking bar: says that you pay online');
  await page.goto(details(60, 62));
  const summary = await page.textContent('.summary');
  check(summary.includes('€\u00a090,00') && summary.includes('€\u00a0180,00'), 'summary: rate per night and total computed by the server');
  check(summary.includes('al massimo €\u00a08,00'), 'summary: tourist tax shown separately, worst case (2 €\u00a0× 2 guests × 2 nights)');
  check((await page.textContent('main')).includes('Modalità di prova'), 'details: the guest is told that payments are in test mode');
  check(await page.locator('form.form input[name*=amount], form.form input[name*=total], form.form input[name*=price], form.form input[name*=importo]').count() === 0, 'the form carries no amount');
  check(!(await page.isVisible('#bill_vat')), 'company fields hidden until the box is ticked');
  await page.check('#bill_company');
  check(await page.isVisible('#bill_vat') && await page.isVisible('#bill_company_name'), 'company fields shown by the checkbox, without JavaScript');
  await audit(page, 'details step with billing');
  await page.uncheck('#bill_company');

  // --- 2. validation of billing data ---
  await fill(page, 'Anna');
  await page.evaluate(() => { document.querySelector('form.form').noValidate = true; });
  await page.click('form.form > button[type=submit]');
  check(await page.locator('#bill_address-error').count() === 1 && await page.locator('#bill_postcode-error').count() === 1, 'billing: address and postcode are required');
  check(!fs.existsSync(data('inbox.json')), 'nothing is saved while the form has errors');
  await bill(page); await page.fill('#bill_tax_code', 'RSSMRA85T10A562T'); await page.check('#bill_company'); await page.fill('#bill_company_name', 'Prova Srl'); await page.fill('#bill_vat', '12345678901'); await page.check('#privacy');
  await page.click('form.form > button[type=submit]');
  check(await page.locator('#bill_tax_code-error').count() === 1 && await page.locator('#bill_vat-error').count() === 1, 'billing: codice fiscale and partita IVA are checked with their check digits');
  check(await page.isVisible('#bill_vat') && (await page.inputValue('#bill_company_name')) === 'Prova Srl', 'billing: after an error the company fields stay open and filled');
  await audit(page, 'details step with billing errors');
  await page.fill('#bill_tax_code', 'rssmra85t10a562s'); await page.fill('#bill_vat', 'IT 12345678903'); await page.fill('#bill_sdi', 'abc1234'); await page.check('#privacy');
  await page.click('form.form > button[type=submit]');

  // --- 3. the page with the link to the provider ---
  let u = new URL(page.url());
  const refA = u.searchParams.get('rif');
  check(u.searchParams.get('passo') === 'paga' && /^ARA-/.test(refA || ''), 'after the details the guest lands on the payment step');
  const payLink = await page.getAttribute('a.btn--xl', 'href');
  check((payLink || '').startsWith(FAKE + '/pay/'), 'payment step: a plain link to the provider page');
  check((await page.textContent('main')).includes('€\u00a0180,00') && (await page.textContent('main')).includes('Modalità di prova'), 'payment step: amount and test notice');
  await audit(page, 'payment step');
  if (SHOTS) await page.screenshot({ path: path.join(SHOTS, 'pay-step.png'), fullPage: true });
  let rowA = byRef(refA);
  const idA = rowA.payment.attempts[0].id;
  const sent = checkouts()[idA];
  check(rowA.payment.status === 'pending' && rowA.payment.expected === 18000 && rowA.payment.mode === 'test', 'booking saved as pending with the expected amount');
  check(rowA.billing.bill_tax_code === 'RSSMRA85T10A562S' && rowA.billing.bill_vat === 'IT12345678903' && rowA.billing.bill_sdi === 'ABC1234', 'billing data stored with the booking, normalised');
  check(sent.amount === 180 && sent.currency === 'EUR' && sent.reference === `${refA}-1` && sent.raw.includes('"merchant_code":"MTEST"'), 'provider: amount, currency, reference and merchant');
  check(!/anna@example|Via Roma|RSSMRA|Prova Srl|000 111222/.test(sent.raw), 'provider: no guest or billing data is sent');
  check(sent.return_url === `${B}/pagamenti/sumup` && sent.redirect_url.includes('passo=esito'), 'provider: webhook and return addresses');
  check(mails().length === 0, 'no e-mail before the payment');
  check(!(await free(60, 62)), 'an open payment page holds the nights');
  check((await ctx.request.get(page.url().replace(/k=[a-f0-9]+/, 'k=' + 'a'.repeat(24)))).status() === 404, 'payment step: a wrong code is 404');

  // --- 4. back without paying ---
  await page.goto(payLink);
  await page.click('#back');
  check((await page.textContent('main')).includes('non risulta completato'), 'return without paying: "not completed", with a way back');
  await audit(page, 'result step, not paid');
  check(mails().length === 0 && byRef(refA).payment.status === 'pending', 'return without paying changes nothing');

  // --- 5. paid: return page and webhook arrive together, things happen once ---
  setCheckout(idA, { status: 'PAID' });
  const result = `${B}/it/prenota?passo=esito&rif=${refA}&k=${new URL(page.url()).searchParams.get('k')}`;
  await Promise.all([notify(idA), notify(idA), ctx.request.get(result), ctx.request.get(result), notify(idA)]);
  rowA = byRef(refA);
  check(rowA.payment.status === 'paid' && rowA.payment.received === 18000, 'paid after asking the provider');
  let box = mails();
  check(box.length === 2, `paid: exactly two e-mails even with five notices at once, got ${box.length}`);
  const subjects = box.map(subject);
  check(subjects.some((s) => s.startsWith(`[TEST] Prenotazione pagata ${refA}`)) && subjects.includes(`[TEST] Prenotazione confermata · ${refA}`), `paid: owner and guest e-mails with TEST in the subject, got ${JSON.stringify(subjects)}`);
  check(box.some((m) => m.includes('filename="soggiorno-' + refA + '.ics"')), 'paid: the guest confirmation carries the calendar');
  await page.goto(result);
  check((await page.textContent('h1')).includes('prenotazione confermata') && (await page.textContent('main')).includes('€\u00a0180,00'), 'result step: confirmed, with the amount');
  await audit(page, 'result step, paid');
  if (SHOTS) await page.screenshot({ path: path.join(SHOTS, 'pay-result.png'), fullPage: true });
  await page.goto(result.replace('esito', 'paga'));
  check((await page.textContent('h1')).includes('prenotazione confermata') && !(await page.locator('form.retry').count()), 'a paid booking never offers to pay again');
  check(mails().length === 2 && !(await free(60, 62)), 'reloading sends nothing more; the nights stay closed');
  check((await notify('ffffffff-000000000000')).status() === 204 && (await ctx.request.get(`${B}/pagamenti/sumup`)).status() === 404, 'webhook: same answer for unknown ids; GET is 404');

  // --- 6. wrong amount → to check: owner warned, guest told nothing ---
  const c = await book(70, 72, 'Carlo');
  setCheckout(c.id, { status: 'PAID', amount: 1 });
  await notify(c.id);
  check(byRef(c.ref).payment.status === 'check' && byRef(c.ref).payment.reason === 'amount', 'wrong amount: status "to check"');
  box = mails();
  check(box.length === 3 && subject(box[2]).startsWith('[TEST] Pagamento da verificare') && /^To: casa@example\.test/m.test(box[2]), 'wrong amount: one e-mail, to the owner only');
  await page.goto(c.url.replace('passo=paga', 'passo=esito'));
  check((await page.textContent('h1')).includes('pagamento in verifica') && (await page.textContent('main')).includes('non serve pagare di nuovo'), 'wrong amount: the guest is told it is being checked');
  check(!(await free(70, 72)), 'a payment to check keeps the nights');

  // --- 7. limits: 5 pages per booking, 6 per hour per connection ---
  resetLimits();
  const d = await book(80, 82, 'Dora');
  for (let i = 0; i < 4; i++) await page.click('form.retry button');
  check(byRef(d.ref).payment.attempts.length === 5, 'retry: up to five payment pages');
  await page.click('form.retry button');
  check(byRef(d.ref).payment.attempts.length === 5 && (await page.textContent('.alert--error')).includes('troppe pagine'), 'retry: the sixth page is refused');
  const e = await book(90, 92, 'Elio'); // sixth page of the hour from this connection
  check(byRef(e.ref).payment.attempts.length === 1, 'hourly limit: the sixth page is still allowed');
  await page.click('form.retry button');
  check(byRef(e.ref).payment.attempts.length === 1 && (await page.textContent('.alert--error')).includes('Troppi tentativi'), 'hourly limit: the seventh page is refused');
  check(!fs.readFileSync(data('paylimits.json'), 'utf8').includes('127.0.0.1'), 'the connection is stored only as a hash');
  resetLimits();

  // --- 8. hold expired, nights sold to someone else, then the old page is paid ---
  const all = inbox();
  for (const r of all) if (r.ref === e.ref) r.payment.attempts[0].at = new Date(Date.now() - 40 * 60000).toISOString();
  fs.writeFileSync(data('inbox.json'), JSON.stringify(all));
  check(await free(90, 92), 'after 35 minutes an unpaid page no longer holds the nights');
  const p2 = await browser.newPage();
  const f = await book(90, 92, 'Fabio', p2);
  setCheckout(f.id, { status: 'PAID' }); await notify(f.id);
  check(byRef(f.ref).payment.status === 'paid', 'the second guest books and pays the freed nights');
  await page.goto(e.url);
  await page.click('form.retry button');
  check((await page.textContent('.alert--error')).includes('non sono più disponibili'), 'the first guest cannot open a new page for nights now taken');
  setCheckout(e.id, { status: 'PAID' }); await notify(e.id);
  check(byRef(e.ref).payment.status === 'check' && byRef(e.ref).payment.reason === 'nights', 'paid on an expired page for nights now taken: "to check", never a silent double booking');

  // --- 9. provider down ---
  fs.writeFileSync(path.join(fakeDir, 'down'), '1');
  const g = await book(100, 102, 'Gina');
  check(g.id === null && (await page.textContent('.alert--error')).includes('non riusciamo ad aprire') && !(await page.locator('a.btn--xl').count()), 'provider down: a clear message, no dead link');
  check(await free(100, 102), 'provider down: no page was opened, so nothing is held');
  fs.rmSync(path.join(fakeDir, 'down'));
  await page.click('form.retry button');
  check(byRef(g.ref).payment.attempts.length === 1 && await page.locator('a.btn--xl').count() === 1, 'provider back: retry opens the page');

  // --- 10. no rate for three guests → request mode, as before ---
  const before = mails().length;
  await page.goto(details(110, 112, 3));
  check(!(await page.locator('#bill_address').count()) && (await page.textContent('main')).includes('non ancora una prenotazione'), 'no rate for that many guests: request mode, no billing data');
  await fill(page, 'Irene'); await page.click('form.form > button[type=submit]');
  check(new URL(page.url()).searchParams.get('passo') === 'fatto' && mails().length === before + 2, 'request mode still sends "new request" and "request received"');

  // --- 11. English guest ---
  await page.goto(details(120, 122, 1, 'en'));
  check((await page.textContent('.summary')).includes('€140.00'), 'English: amounts in English format (70 × 2 nights for one guest)');
  await fill(page, 'Liam'); await bill(page); await page.click('form.form > button[type=submit]');
  check((await page.textContent('main')).includes('Test mode') && (await page.textContent('a.btn--xl')).includes('Pay on SumUp'), 'English payment step');
  for (const width of [320, 390]) {
    await page.setViewportSize({ width, height: 800 });
    await audit(page, `payment step @${width}`);
    await page.goto(details(130, 132)); await page.check('#bill_company');
    await audit(page, `details with billing @${width}`);
    await page.goBack();
  }
  await page.setViewportSize({ width: 1366, height: 900 });
  await page.goto(`${B}/it/privacy`);
  check((await page.textContent('main')).includes('pagina di SumUp'), 'privacy page: explains the online payment');

  // --- 12. admin ---
  await page.goto(`${B}/admin/setup?token=pay-setup-token-1`);
  await page.fill('#user', 'gestore'); await page.fill('#password', 'casa-di-prova-2026'); await page.fill('#repeat', 'casa-di-prova-2026'); await page.click('button[type=submit]');
  await page.fill('#user', 'gestore'); await page.fill('#password', 'casa-di-prova-2026'); await page.click('button[type=submit]');
  check((await page.textContent('main')).includes('modalità di prova'), 'dashboard: says that payments are in test mode');
  // counted: Anna (paid), Carlo (check), Elio (check), Fabio (paid), Irene (request) = 5; Dora, Gina, Liam are unfinished payments
  check((await page.textContent('.tile--strong .tile__num')) === '5', `dashboard: unfinished payments are not requests, got ${await page.textContent('.tile--strong .tile__num')}`);
  await page.goto(`${B}/admin/richieste`);
  const list = await page.textContent('table');
  check(list.includes('Pagata online · prova') && list.includes('Pagamento da verificare') && list.includes('In attesa di pagamento'), 'requests list: payment status on each booking');
  await page.goto(`${B}/admin/richieste?q=anna`); await page.click('tbody a');
  let detail = await page.textContent('main');
  check(detail.includes('Pagata online') && detail.includes('Prova') && detail.includes('€\u00a0180,00') && detail.includes('Prova Srl') && detail.includes('IT12345678903'), 'request page: payment block, test label and billing data');
  check(!(await page.locator('input[name=avvisa]').count()) && detail.includes('E-mail di conferma inviata'), 'request page: confirmation already sent, no second one offered');
  await audit(page, 'admin request page with payment');
  if (SHOTS) await page.screenshot({ path: path.join(SHOTS, 'admin-payment.png'), fullPage: true });
  // "Check with the provider" on a booking paid without any notice reaching the site
  const liam = inbox().find((r) => r.first_name === 'Liam');
  setCheckout(liam.payment.attempts[0].id, { status: 'PAID' });
  await page.goto(`${B}/admin/richieste?q=liam`); await page.click('tbody a');
  await page.click('button:has-text("Verifica con SumUp")');
  check((await page.textContent('.alert')).includes('pagata online') && byRef(liam.ref).payment.status === 'paid', '"Check with the provider" settles a payment nobody notified');
  check(mails().some((m) => subject(m) === `[TEST] Booking confirmed · ${liam.ref}`), 'paid from the admin check: the guest gets the confirmation in English');
  // a payment to check: the owner confirms, the guest finally hears
  const count = mails().length;
  await page.goto(`${B}/admin/richieste?q=carlo`); await page.click('tbody a');
  check((await page.textContent('#pagamento')).includes('diverso da quello atteso'), 'request page: explains why the payment is to check');
  await page.selectOption('#stato', 'confirmed'); await page.click('#status-title ~ form button');
  check(mails().length === count + 1 && subject(mails()[count]).includes('Prenotazione confermata'), 'to check → confirmed by the owner: the guest gets the confirmation');
  await page.goto(`${B}/admin/calendario?mese=${day(60).slice(0, 7)}`);
  check((await page.locator('td.cal__day').nth(parseInt(day(60).slice(8), 10) - 1).getAttribute('class')).includes('cal__day--direct'), 'calendar: a paid booking is a direct booking');
  const exported = await (await ctx.request.get(await page.inputValue('#export-url-booking'))).text();
  check(exported.includes(`DTSTART;VALUE=DATE:${day(60).replace(/-/g, '')}`) && !exported.includes(day(100).replace(/-/g, '')), 'export for Booking.com: paid nights yes, unpaid nights no');
  for (const theme of ['light', 'dark']) {
    for (const width of [320, 1366]) {
      const c2 = await browser.newContext({ viewport: { width, height: 800 }, colorScheme: theme, storageState: await ctx.storageState() });
      const p = await c2.newPage();
      await p.goto(`${B}/admin/richieste?q=carlo`); await p.click('tbody a');
      await audit(p, `admin payment block @${width} ${theme}`);
      await c2.close();
    }
  }
  server.stop();
  const expected = /Payment page not created/;
  for (const line of server.phpProblems().filter((l) => !expected.test(l))) fail('PHP log: ' + line);
  check(server.log().split('\n').filter((l) => expected.test(l)).length === 1, 'provider down is written once to the PHP error log');
  check(!server.log().includes('test-key'), 'the API key never reaches the log');

  // --- 13. switching to live: test bookings stop blocking and stop counting ---
  const live = await startServer(8153, { ...env, APP_STORAGE: server.storage, PAYMENT_MODE: 'live', SUMUP_API_KEY: 'live-key', SUMUP_MERCHANT_CODE: 'MLIVE' });
  const lp = await browser.newPage({ storageState: await ctx.storageState() });
  const liveFree = async (a, b) => (await (await lp.request.get(`${live.base}/it/prenota?passo=dati&arrivo=${day(a)}&partenza=${day(b)}&ospiti=2`)).text()).includes('id="first_name"');
  check(await liveFree(60, 62), 'live: nights of a test booking are free again');
  check(await liveFree(70, 72), 'live: also a test booking the owner had confirmed by hand');
  await lp.goto(`${live.base}/it/prenota?passo=dati&arrivo=${day(60)}&partenza=${day(62)}&ospiti=2`);
  check(!(await lp.textContent('main')).includes('Modalità di prova'), 'live: no test notice for the guest');
  await lp.goto(`${live.base}/admin`);
  check((await lp.textContent('main')).includes('Pagamento online attivo'), 'live: the dashboard says payments are real');
  // only Irene's request (no payment involved) remains
  check((await lp.textContent('.tile--strong .tile__num')) === '1', `live: test bookings leave the dashboard, got ${await lp.textContent('.tile--strong .tile__num')}`);
  live.stop();
  for (const line of live.phpProblems()) fail('PHP log (live): ' + line);

  await browser.close(); fake.kill();
  console.log(failures.length ? `\n${failures.length} problem(s)` : '\nAll payment checks passed');
  process.exit(failures.length ? 1 : 0);
})();
