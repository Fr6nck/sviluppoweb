// Calendar and channel sync suite, with a fake channel standing in for Booking.com:
// iCal import (dates, date-times with time zone, cancelled events), manual blocks, confirmed
// direct bookings, the export link, the public flow refusing occupied nights without ever
// showing them, a channel that stops answering, and axe-core on the calendar page.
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
const compact = (n) => day(n).replace(/-/g, '');
const it = (n) => day(n).split('-').reverse().join('/');

async function audit(page, label) {
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  if (overflow > 0) fail(`${label}: horizontal scroll (${overflow}px)`);
  await page.evaluate(axeSource);
  const result = await page.evaluate(() => axe.run(document, { runOnly: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'] }));
  for (const v of result.violations) fail(`${label}: axe ${v.id} — ${v.nodes.length} node(s): ${v.nodes[0].target.join(' ')}`);
}

(async () => {
  // The channel sells three periods; one is cancelled and must be ignored.
  const icsFile = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'ara-channel-')), 'calendar.ics');
  const ics = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Fake channel//EN',
    'BEGIN:VEVENT', 'UID:1@fake', `DTSTART;VALUE=DATE:${compact(30)}`, `DTEND;VALUE=DATE:${compact(33)}`, 'SUMMARY:CLOSED - Not available', 'END:VEVENT',
    'BEGIN:VEVENT', 'UID:2@fake', `DTSTART;TZID=Europe/Rome:${compact(40)}T150000`, `DTEND;TZID=Europe/Rome:${compact(42)}T100000`, 'SUMMARY:Mario Rossi',
    ' (a guest name that must never be stored)', 'END:VEVENT',
    'BEGIN:VEVENT', 'UID:3@fake', `DTSTART;VALUE=DATE:${compact(45)}`, `DTEND;VALUE=DATE:${compact(47)}`, 'STATUS:CANCELLED', 'END:VEVENT',
    'END:VCALENDAR'].join('\r\n');
  fs.writeFileSync(icsFile, ics);
  const channel = spawn('php', ['-S', '127.0.0.1:8097', path.join(__dirname, 'fake-channel.php')], { env: { ...process.env, FAKE_ICS_FILE: icsFile } });
  process.on('exit', () => channel.kill());

  const server = await startServer(8095, { ADMIN_SETUP_TOKEN: 'calendar-setup-token', APP_ENV: 'test' });
  const B = server.base;
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  const page = await ctx.newPage();
  page.on('pageerror', (e) => fail(`JS error: ${e.message}`));
  const search = (a, b, guests = 2) => ctx.request.get(`${B}/it/prenota?passo=dati&arrivo=${day(a)}&partenza=${day(b)}&ospiti=${guests}`);
  const free = async (a, b) => (await (await search(a, b)).text()).includes('id="first_name"');
  const request = async (a, b, name) => {
    await page.goto(`${B}/it/prenota?passo=dati&arrivo=${day(a)}&partenza=${day(b)}&ospiti=2`);
    await page.fill('#first_name', name); await page.fill('#last_name', 'Prova'); await page.fill('#email', `${name.toLowerCase()}@example.com`);
    await page.fill('#phone', '+39 000 111222'); await page.fill('#country', 'Italia'); await page.check('#privacy');
    await page.click('form.form button[type=submit]');
  };
  const goMonth = (n) => page.goto(`${B}/admin/calendario?mese=${day(n).slice(0, 7)}`);
  const cell = (n) => page.locator('td.cal__day').nth(parseInt(day(n).slice(8), 10) - 1);

  // two requests for the same nights, made while they were still free
  await request(60, 62, 'Anna');
  await request(60, 62, 'Bruno');

  await page.goto(`${B}/admin/setup?token=calendar-setup-token`);
  await page.fill('#user', 'gestore'); await page.fill('#password', 'casa-di-prova-2026'); await page.fill('#repeat', 'casa-di-prova-2026');
  await page.click('button[type=submit]');
  await page.fill('#user', 'gestore'); await page.fill('#password', 'casa-di-prova-2026'); await page.click('button[type=submit]');

  // --- import from the channel ---
  await page.goto(B + '/admin/calendario');
  await audit(page, 'calendar, nothing connected');
  await page.fill('#ical-url', 'ftp://example.com/calendar.ics');
  await page.click('#canale button:has-text("Salva il link")');
  check(await page.locator('#ical-url-error').count(), 'a link that is not http(s) must be refused');
  await page.fill('#ical-url', 'http://127.0.0.1:8097/calendar.ics');
  await page.click('#canale button:has-text("Salva il link")');
  check((await page.textContent('#canale')).includes('2 periodi occupati'), 'import: two periods expected (the cancelled one ignored)');
  await goMonth(30);
  check((await cell(30).getAttribute('class')).includes('cal__day--channel'), 'calendar: first channel night should be marked B');
  check((await cell(30).textContent()).includes('B'), 'calendar: channel night shows the letter B');
  await goMonth(32);
  check((await cell(32).getAttribute('class')).includes('cal__day--channel'), 'calendar: last channel night (day before departure) is occupied');
  await goMonth(33);
  check(!(await cell(33).getAttribute('class')).includes('cal__day--'), 'calendar: the departure day is free');
  await goMonth(41);
  check((await cell(41).getAttribute('class')).includes('cal__day--channel'), 'calendar: date-time event with time zone is read');
  await goMonth(45);
  check(!(await cell(45).getAttribute('class')).includes('cal__day--'), 'calendar: cancelled event must not block');
  const stored = fs.readFileSync(path.join(server.storage, 'data', 'channels.json'), 'utf8');
  check(!stored.includes('Mario') && !stored.includes('guest name'), 'import must keep dates only, never names');

  // --- the public flow: only "free" or "not free" ---
  check(!(await free(31, 34)), 'public: dates overlapping a channel booking must not open the form');
  check(await free(27, 30), 'public: a stay ending on the day the channel booking starts is free');
  check(await free(33, 36), 'public: a stay starting on the channel departure day is free');
  const refused = await (await search(31, 34)).text();
  check(refused.includes('Queste date non sono disponibili'), 'public: the "not available" message is shown');
  for (const n of [30, 32, 33, 40, 41, 42]) {
    check(!refused.includes(day(n)) && !refused.includes(compact(n)) && !refused.includes(it(n)), `public: the refusal must not reveal occupied date ${day(n)}`);
  }
  await page.goto(`${B}/en/book?passo=dati&arrivo=${day(31)}&partenza=${day(34)}&ospiti=2`);
  await audit(page, 'public "not available"');

  // --- manual block ---
  await goMonth(50);
  await page.fill('#dal', day(52)); await page.fill('#al', day(50)); await page.click('#blocchi button:has-text("Blocca")');
  check(await page.locator('#blocchi .alert--error').count(), 'block: departure before start must be refused');
  await page.fill('#dal', day(50)); await page.fill('#al', day(52)); await page.fill('#nota', 'Prenotazione telefonica Bianchi');
  await page.click('#blocchi button:has-text("Blocca")');
  check((await cell(50).getAttribute('class')).includes('cal__day--manual'), 'calendar: blocked night should be marked M');
  check(!(await free(49, 51)), 'public: a manual block closes the nights at once');
  if (SHOTS) await page.screenshot({ path: path.join(SHOTS, 'admin-calendar.png'), fullPage: true });

  // --- direct booking: confirm one of the two requests, the other can no longer be confirmed ---
  check(await free(60, 62), 'public: requests that are not confirmed do not block nights');
  await page.goto(B + '/admin/richieste?q=anna'); await page.click('tbody a');
  await page.selectOption('#stato', 'confirmed'); await page.click('#status-title ~ form button');
  check((await page.textContent('.card__head .status')) === 'Confermata', 'request: should be confirmed');
  check(!(await free(60, 62)), 'public: a confirmed request closes its nights');
  await page.goto(B + '/admin/richieste?q=bruno'); await page.click('tbody a');
  await page.selectOption('#stato', 'confirmed'); await page.click('#status-title ~ form button');
  check((await page.textContent('.alert--error')).includes('già occupate'), 'request: confirming over taken nights must be refused');
  await goMonth(60);
  check((await cell(60).getAttribute('class')).includes('cal__day--direct'), 'calendar: confirmed request should be marked D');

  // --- export for the channel ---
  const exportUrl = await page.inputValue('#export-url');
  const exported = await ctx.request.get(exportUrl);
  const body = await exported.text();
  check(exported.status() === 200 && exported.headers()['content-type'].startsWith('text/calendar'), 'export: should be served as a calendar');
  check(body.includes(`DTSTART;VALUE=DATE:${compact(50)}`) && body.includes(`DTEND;VALUE=DATE:${compact(52)}`), 'export: the manual block is published');
  check(body.includes(`DTSTART;VALUE=DATE:${compact(60)}`), 'export: the confirmed booking is published');
  check(!body.includes(compact(30)) && !body.includes(compact(40)), 'export: channel nights are never published back');
  check(!body.includes('Bianchi') && !body.includes('Anna') && (body.match(/SUMMARY:Non disponibile/g) || []).length === 2, 'export: dates only, no names and no notes');
  check((await ctx.request.get(exportUrl.replace(/[a-f0-9]{32}/, 'a'.repeat(32)))).status() === 404, 'export: a wrong token must be 404');

  // --- the channel echoes our block, then stops answering ---
  fs.writeFileSync(icsFile, ics.replace('END:VCALENDAR', ['BEGIN:VEVENT', 'UID:4@fake', `DTSTART;VALUE=DATE:${compact(50)}`, `DTEND;VALUE=DATE:${compact(52)}`, 'END:VEVENT', 'END:VCALENDAR'].join('\r\n')));
  await goMonth(50);
  await page.click('#canale button:has-text("Aggiorna ora")');
  check((await page.textContent('#blocchi')).includes('Anche il canale segna queste notti come occupate'), 'block: the overlap with the channel should be explained');
  check((await cell(50).getAttribute('class')).includes('cal__day--channel'), 'calendar: one status per night, channel before manual');
  fs.writeFileSync(icsFile, 'ERROR');
  await page.click('#canale button:has-text("Aggiorna ora")');
  check((await page.textContent('#canale')).includes('Ultima lettura non riuscita'), 'channel down: the error is shown');
  check(!(await free(31, 34)), 'channel down: the last nights read stay valid');
  fs.writeFileSync(icsFile, ics);
  await page.click('#canale button:has-text("Aggiorna ora")');
  await page.click('#blocchi button:has-text("Togli")');
  check(await free(49, 51), 'block: removing it frees the nights');

  // --- accessibility: both themes, three widths, on a month with all three sources ---
  await page.fill('#dal', day(55)); await page.fill('#al', day(57)); await page.click('#blocchi button:has-text("Blocca")');
  for (const theme of ['light', 'dark']) {
    for (const width of [320, 390, 1366]) {
      const c = await browser.newContext({ viewport: { width, height: 800 }, colorScheme: theme, storageState: await ctx.storageState() });
      const p = await c.newPage();
      for (const n of [0, 30, 55, 60]) {
        await p.goto(`${B}/admin/calendario?mese=${day(n).slice(0, 7)}`);
        await audit(p, `calendar month +${n}d @${width} ${theme}`);
      }
      if (SHOTS && width === 390) await p.screenshot({ path: path.join(SHOTS, `admin-calendar-${theme}-390.png`), fullPage: true });
      await c.close();
    }
  }

  await browser.close();
  server.stop(); channel.kill();
  for (const line of server.phpProblems()) fail('PHP log: ' + line);
  console.log(failures.length ? `\n${failures.length} problem(s)` : '\nAll calendar checks passed');
  process.exit(failures.length ? 1 : 0);
})();
