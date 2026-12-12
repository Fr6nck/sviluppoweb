// E-mail suite. Part 1 uses the "log" transport and reads the .eml files the site writes:
// who gets what, in which language, MIME parts, the calendar attachment and its link, the admin
// page for recipients and the test button. Part 2 points the site at a mail server that refuses
// the login: the guest must notice nothing and the admin must show the server's exact reply.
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
const T1 = 'mail-setup-manager-1', T2 = 'mail-setup-super-22';

// --- a small .eml reader ---
const qp = (s) => Buffer.from(s.replace(/=\r?\n/g, '').replace(/=([0-9A-F]{2})/g, (_, h) => String.fromCharCode(parseInt(h, 16))), 'latin1').toString('utf8');
const word = (s) => s.replace(/\r\n /g, ' ').replace(/=\?UTF-8\?B\?([^?]*)\?=\s*/g, (_, b) => Buffer.from(b, 'base64').toString('utf8'));
function parse(raw) {
  const cut = raw.indexOf('\r\n\r\n');
  const headers = {};
  for (const m of raw.slice(0, cut).matchAll(/^([\w-]+): ((?:.*)(?:\r\n[ \t].*)*)/gm)) headers[m[1].toLowerCase()] = word(m[2]);
  const body = raw.slice(cut + 4);
  const type = headers['content-type'] || 'text/plain';
  const boundary = (type.match(/boundary="([^"]+)"/) || [])[1];
  if (!boundary) {
    const enc = headers['content-transfer-encoding'];
    return { headers, type, parts: [], content: enc === 'base64' ? Buffer.from(body, 'base64').toString('utf8') : enc === 'quoted-printable' ? qp(body) : body };
  }
  const parts = body.split('--' + boundary).slice(1, -1).map((p) => parse(p.replace(/^\r\n/, '').replace(/\r\n$/, '')));
  return { headers, type, parts, content: '' };
}
const flat = (m) => (m.parts.length ? m.parts.flatMap(flat) : [m]);
function read(dir) {
  if (!fs.existsSync(dir)) return [];
  return fs.readdirSync(dir).filter((f) => f.endsWith('.eml')).sort().map((f) => {
    const raw = fs.readFileSync(path.join(dir, f), 'latin1');
    const mail = parse(raw);
    const leaves = flat(mail);
    return { raw, mail, h: mail.headers, text: (leaves.find((p) => p.type.startsWith('text/plain')) || {}).content || '',
      html: (leaves.find((p) => p.type.startsWith('text/html')) || {}).content || '', ics: (leaves.find((p) => p.type.startsWith('text/calendar')) || {}).content || '' };
  });
}

async function audit(page, label) {
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  if (overflow > 0) fail(`${label}: horizontal scroll (${overflow}px)`);
  await page.evaluate(axeSource);
  const result = await page.evaluate(() => axe.run(document, { runOnly: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'] }));
  for (const v of result.violations) fail(`${label}: axe ${v.id} — ${v.nodes.length} node(s): ${v.nodes[0].target.join(' ')}`);
}
async function request(page, B, lang, a, b, name) {
  await page.goto(`${B}/${lang}/${lang === 'it' ? 'prenota' : 'book'}?passo=dati&arrivo=${day(a)}&partenza=${day(b)}&ospiti=2`);
  await page.fill('#first_name', name); await page.fill('#last_name', 'Prova'); await page.fill('#email', `${name.toLowerCase()}@example.test`);
  await page.fill('#phone', '+39 000 111222'); await page.fill('#country', 'Italia'); await page.fill('#notes', 'Arriviamo in treno.\nGrazie!'); await page.check('#privacy');
  await page.click('form.form button[type=submit]');
  return (new URL(page.url())).searchParams.get('rif');
}
async function login(page, B, token, kind, user, password) {
  await page.goto(`${B}/admin/${kind}?token=${token}`);
  await page.fill('#user', user); await page.fill('#password', password); await page.fill('#repeat', password); await page.click('button[type=submit]');
  await page.fill('#user', user); await page.fill('#password', password); await page.click('button[type=submit]');
}

(async () => {
  const browser = await chromium.launch();

  // ================= part 1: log transport =================
  const server = await startServer(8098, { ADMIN_SETUP_TOKEN: T1, SUPERADMIN_SETUP_TOKEN: T2, APP_ENV: 'test', MAIL_TRANSPORT: 'log', MAIL_TO_ADDRESS: 'casa@example.test', MAIL_FROM_ADDRESS: 'sito@example.test' });
  const B = server.base;
  const box = path.join(server.storage, 'mail');
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  const page = await ctx.newPage();
  page.on('pageerror', (e) => fail(`JS error: ${e.message}`));

  // --- a request in English: one e-mail to the owner (Italian), one to the guest (English) ---
  const ref = await request(page, B, 'en', 60, 62, 'Anna');
  check(/^ARA-\d{6}-[A-Z0-9]{4}$/.test(ref || ''), 'request: the guest lands on the "done" page');
  let mails = read(box);
  check(mails.length === 2, `request: two e-mails expected, got ${mails.length}`);
  const owner = mails.find((m) => m.h.to === 'casa@example.test');
  const guest = mails.find((m) => m.h.to === 'anna@example.test');
  if (!owner || !guest) fail('request: one e-mail to the recipients and one to the guest expected');
  else {
    check(owner.h['reply-to'] === 'anna@example.test', 'owner e-mail: Reply-To must be the guest');
    check(owner.h.subject.startsWith(`Nuova richiesta ${ref}`) && owner.h.subject.includes('Anna Prova'), `owner e-mail: subject, got "${owner.h.subject}"`);
    check(owner.h.from === 'Anfiteatro Romano Assisi <sito@example.test>', `From header, got "${owner.h.from}"`);
    check(/^<[a-f0-9]+@127\.0\.0\.1>$/.test(owner.h['message-id'] || '') && !!owner.h.date, 'Message-ID and Date headers');
    check(owner.mail.type.startsWith('multipart/alternative') && owner.text && owner.html, 'owner e-mail: text and HTML parts');
    check(owner.text.includes('Arriviamo in treno.') && owner.text.includes('+39 000 111222') && owner.text.includes('Lingua dell’ospite: English'), 'owner e-mail: all the request data, in text');
    check(/href="http:\/\/127\.0\.0\.1:8098\/admin\/richieste\/[a-f0-9]{16}"/.test(owner.html), 'owner e-mail: button to the request in the admin');
    check(guest.h['reply-to'] === 'casa@example.test', 'guest e-mail: Reply-To must be the first recipient');
    check(guest.h.subject === `We have received your request · ${ref}`, `guest e-mail: English subject, got "${guest.h.subject}"`);
    check(guest.html.includes('<html lang="en">') && guest.text.includes('It is not a booking yet') && guest.text.includes('Hello Anna'), 'guest e-mail: in the guest language, says it is not a booking yet');
    check(!guest.html.includes('/admin/') && !guest.text.includes('casa@example.test'), 'guest e-mail: no admin links');
    check(guest.html.includes('src="http://127.0.0.1:8098/assets/img/email-logo.png"'), 'logo as PNG with an absolute address');
    check(!/da confermare|to be confirmed/i.test(guest.text + owner.text), 'e-mails: unknown values are left out, not shown as "to be confirmed"');
    check(guest.text.includes('CIN IT054001C26E019160'), 'footer: the CIN');
    for (const m of [owner, guest]) check(!/[\x80-\xff]/.test(m.raw) && !/^.{999,}$/m.test(m.raw), 'e-mail files are 7-bit with legal line lengths');
  }
  check((await ctx.request.get(`${B}/assets/img/email-logo.png`)).headers()['content-type'] === 'image/png', 'the PNG logo is served');

  // --- contact form ---
  await page.goto(`${B}/it/contatti`);
  await page.selectOption('#subject', { index: 1 }); await page.fill('#name', 'Carla Rossi'); await page.fill('#email', 'carla@example.test');
  await page.fill('#message', 'Buongiorno, avete un posto per le biciclette?'); await page.check('#privacy');
  await page.click('#form button[type=submit]');
  mails = read(box);
  const contact = mails[mails.length - 1];
  check(mails.length === 3 && contact.h.to === 'casa@example.test' && contact.h['reply-to'] === 'carla@example.test', 'contact: one e-mail to the recipients, Reply-To the sender');
  check(contact.h.subject.startsWith('Nuovo messaggio dal sito') && contact.text.includes('posto per le biciclette'), 'contact: subject and message');

  // --- manager: confirm with the checkbox on ---
  await login(page, B, T1, 'setup', 'gestore', 'casa-di-prova-2026');
  check((await ctx.request.get(`${B}/admin/email`)).status() === 404, 'the e-mail page must be 404 for the manager');
  await page.goto(`${B}/admin/richieste?q=anna`); await page.click('tbody a');
  check(await page.isChecked('input[name=avvisa]'), 'confirm: the "send the confirmation" box is on by default');
  await audit(page, 'request page with the checkbox');
  await page.selectOption('#stato', 'confirmed'); await page.click('#status-title ~ form button');
  check((await page.textContent('.alert')).includes('ha ricevuto l’e-mail di conferma'), 'confirm: the admin says the e-mail went out');
  check((await page.textContent('#status-title ~ form')).includes('E-mail di conferma inviata'), 'confirm: the request remembers when the e-mail went out');
  check(!(await page.locator('input[name=avvisa]').count()), 'confirm: no checkbox once confirmed');
  mails = read(box);
  const conf = mails[mails.length - 1];
  check(mails.length === 4 && conf.h.to === 'anna@example.test' && conf.h.subject === `Booking confirmed · ${ref}`, 'confirmation: to the guest, in English');
  check(conf.mail.type.startsWith('multipart/mixed') && conf.mail.parts[0].type.startsWith('multipart/alternative'), 'confirmation: mixed > alternative + attachment');
  check(conf.ics.includes(`DTSTART;VALUE=DATE:${day(60).replace(/-/g, '')}`) && conf.ics.includes(`UID:${ref}@127.0.0.1`), 'confirmation: .ics attached; whole days while the times are not confirmed');
  check(!/Anna|Prova|example\.test/.test(conf.ics), 'calendar: never the guest name or e-mail');
  const google = (conf.html.match(/href="(https:\/\/calendar\.google\.com\/[^"]+)"/) || [])[1];
  const link = (conf.html.match(/href="(http:\/\/127\.0\.0\.1:8098\/soggiorno\/[^"]+)"/) || [])[1];
  check(!!google && google.includes('action=TEMPLATE') && google.includes(`dates=${day(60).replace(/-/g, '')}%2F${day(63).replace(/-/g, '')}`), 'confirmation: prefilled Google Calendar link');
  check(conf.text.includes(link || 'no link') && conf.text.includes('Google Calendar'), 'confirmation: both calendar links also in the text version');
  check(!/Check-in|Check-out/.test(conf.text), 'confirmation: unconfirmed check-in times are left out');
  if (link) {
    const file = await ctx.request.get(link);
    check(file.status() === 200 && file.headers()['content-type'].startsWith('text/calendar') && (await file.text()).includes('SUMMARY:Stay · Anfiteatro Romano Assisi'), 'calendar link: served for a confirmed booking');
    check((await ctx.request.get(link.replace(/[a-f0-9]{32}\.ics/, 'b'.repeat(32) + '.ics'))).status() === 404, 'calendar link: wrong code is 404');
  } else fail('confirmation: link to the .ics file missing');

  // the e-mail as the guest sees it
  const mailPage = await browser.newPage({ viewport: { width: 700, height: 900 } });
  await mailPage.route('**/email-logo.png', (r) => r.continue());
  await mailPage.setContent(conf.html, { waitUntil: 'load' });
  await audit(mailPage, 'confirmation e-mail (HTML) desktop');
  if (SHOTS) await mailPage.screenshot({ path: path.join(SHOTS, 'mail-confirmed.png'), fullPage: true });
  await mailPage.setViewportSize({ width: 375, height: 800 });
  await audit(mailPage, 'confirmation e-mail (HTML) phone');
  if (SHOTS) await mailPage.screenshot({ path: path.join(SHOTS, 'mail-confirmed-phone.png'), fullPage: true });
  await mailPage.setContent(owner ? owner.html : '', { waitUntil: 'load' });
  await audit(mailPage, 'owner e-mail (HTML) phone');
  if (SHOTS) await mailPage.screenshot({ path: path.join(SHOTS, 'mail-owner-phone.png'), fullPage: true });
  await mailPage.close();

  // refused afterwards: the calendar link stops working
  await page.selectOption('#stato', 'refused'); await page.click('#status-title ~ form button');
  if (link) check((await ctx.request.get(link)).status() === 404, 'calendar link: 404 once the booking is refused');
  check(read(box).length === 4, 'changing to refused sends nothing');

  // --- confirm with the checkbox off; check-in times now known ---
  fs.writeFileSync(path.join(server.storage, 'data', 'overrides.json'), JSON.stringify({ settings: { 'stay.checkin_from': '15:00', 'stay.checkin_to': '20:00', 'stay.checkout_by': '10:00', 'contacts.phone': '+39 075 000000' } }));
  const pub = await browser.newPage();
  const ref2 = await request(pub, B, 'it', 70, 73, 'Bruno');
  const ref3 = await request(pub, B, 'it', 80, 82, 'Dario');
  await pub.close();
  const before = read(box).length;
  await page.goto(`${B}/admin/richieste?q=bruno`); await page.click('tbody a');
  await page.uncheck('input[name=avvisa]'); await page.selectOption('#stato', 'confirmed'); await page.click('#status-title ~ form button');
  check((await page.textContent('.alert')).includes('Nessuna e-mail inviata'), 'confirm without the box: the admin says nothing was sent');
  check(read(box).length === before, 'confirm without the box: no e-mail');
  await page.goto(`${B}/admin/richieste?q=dario`); await page.click('tbody a');
  await page.selectOption('#stato', 'confirmed'); await page.click('#status-title ~ form button');
  mails = read(box);
  const timed = mails[mails.length - 1];
  check(timed.h.subject === `Prenotazione confermata · ${ref3}` && timed.html.includes('<html lang="it">'), 'confirmation in Italian for an Italian guest');
  check(timed.text.includes('Check-in: dalle 15:00 alle 20:00') && timed.text.includes('Check-out: entro le 10:00'), 'confirmation: check-in and check-out once the client confirmed them');
  check(/DTSTART:\d{8}T1[34]0000Z/.test(timed.ics) && /DTEND:\d{8}T0[89]0000Z/.test(timed.ics), 'calendar: local times written in UTC');
  check(timed.ics.includes('+39 075 000000') && timed.text.includes('+39 075 000000'), 'phone in the calendar event and in the footer once known');
  await page.selectOption('#stato', 'read'); await page.click('#status-title ~ form button');
  await page.selectOption('#stato', 'confirmed'); await page.click('#status-title ~ form button');
  check(read(box).length === mails.length, 'the confirmation goes out once: confirming again after un-confirming sends nothing');

  // --- super admin: recipients and test ---
  const sctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  const sp = await sctx.newPage();
  await login(sp, B, T2, 'super', 'agenzia', 'studio-di-prova-2026');
  await sp.goto(`${B}/admin/email`);
  check((await sp.textContent('main')).includes('casa@example.test') && (await sp.textContent('main')).includes('Modalità di sviluppo'), 'e-mail page: fallback address and the development warning');
  await sp.fill('#dest-0', 'Prima@Example.test'); await sp.fill('#dest-1', 'non-un-indirizzo'); await sp.click('button:has-text("Salva i destinatari")');
  check(await sp.locator('#dest-1-error').count() === 1 && (await sp.inputValue('#dest-0')) === 'Prima@Example.test', 'recipients: an invalid address is refused and nothing is lost');
  await audit(sp, 'e-mail page with an error');
  await sp.fill('#dest-1', 'seconda@example.test'); await sp.fill('#dest-4', 'prima@example.test'); await sp.click('button:has-text("Salva i destinatari")');
  check((await sp.inputValue('#dest-0')) === 'prima@example.test' && (await sp.inputValue('#dest-2')) === '', 'recipients: saved, duplicates removed');
  await sp.click('button:has-text("Invia un messaggio di prova")');
  check((await sp.textContent('.alert')).includes('salvato in storage/mail'), 'test: honest result for the development transport');
  mails = read(box);
  const test = mails[mails.length - 1];
  check(test.h.to === 'prima@example.test, seconda@example.test' && test.h.subject.startsWith('Messaggio di prova'), 'test message: to the saved recipients');
  await sp.click('button:has-text("Invia un messaggio di prova")');
  check((await sp.textContent('.alert')).includes('aspetta') && read(box).length === mails.length, 'test: at most one a minute');
  for (const theme of ['light', 'dark']) {
    for (const width of [320, 390, 1366]) {
      const c = await browser.newContext({ viewport: { width, height: 800 }, colorScheme: theme, storageState: await sctx.storageState() });
      const p = await c.newPage();
      await p.goto(`${B}/admin/email`);
      await audit(p, `e-mail page @${width} ${theme}`);
      if (SHOTS && width === 1366 && theme === 'light') await p.screenshot({ path: path.join(SHOTS, 'admin-email.png'), fullPage: true });
      await c.close();
    }
  }
  // header injection: a line break in a form field never becomes a header
  const form = await ctx.request.get(`${B}/it/contatti`);
  const csrf = ((await form.text()).match(/name="_token" value="([^"]+)"/) || [])[1];
  await ctx.request.post(`${B}/it/contatti`, { form: { _token: csrf, subject: 'info', name: 'Eva\r\nBcc: spia@example.test', email: 'eva@example.test', message: 'Un messaggio abbastanza lungo.', privacy: '1' }, maxRedirects: 0 });
  mails = read(box);
  check(!/^Bcc:/im.test(mails[mails.length - 1].raw.split('\r\n\r\n')[0]), 'a line break in a field must not add a header');

  server.stop();
  for (const line of server.phpProblems()) fail('PHP log: ' + line);

  // ================= part 2: the mail server refuses the login =================
  const smtpDir = fs.mkdtempSync(path.join(os.tmpdir(), 'ara-smtp-'));
  const smtp = spawn('php', [path.join(__dirname, 'fake-smtp.php'), '8141', 'plain', smtpDir, 'badauth']);
  process.on('exit', () => smtp.kill());
  const server2 = await startServer(8099, { SUPERADMIN_SETUP_TOKEN: T2, APP_ENV: 'test', MAIL_TRANSPORT: 'smtp', MAIL_SMTP_HOST: '127.0.0.1', MAIL_SMTP_PORT: '8141',
    MAIL_SMTP_USER: 'casella@example.test', MAIL_SMTP_PASSWORD: 'secret-pass-never-shown', MAIL_FROM_ADDRESS: 'altro@example.test', MAIL_TO_ADDRESS: 'casa@example.test' });
  const p2 = await browser.newPage();
  const ref4 = await request(p2, server2.base, 'it', 60, 62, 'Elena');
  check(/^ARA-/.test(ref4 || '') && (await p2.textContent('main')).includes(ref4), 'mail server down: the guest still sees "request received"');
  await login(p2, server2.base, T2, 'super', 'agenzia', 'studio-di-prova-2026');
  await p2.goto(`${server2.base}/admin/richieste?q=elena`);
  check(await p2.locator('tbody a').count() === 1, 'mail server down: the request is saved all the same');
  await p2.goto(`${server2.base}/admin/email`);
  const main = await p2.textContent('main');
  check(main.includes('è diverso dalla casella') && main.includes('Nessuna cifratura') && main.includes('Ultimo invio non riuscito'), 'e-mail page: warnings before trying (sender ≠ login, no encryption) and the last failure');
  await p2.click('button:has-text("Invia un messaggio di prova")');
  const alert = await p2.textContent('.alert');
  check(alert.includes('accesso (password)') && alert.includes('535 5.7.8 authentication failed'), `test: where it stopped and the server's reply, got "${alert}"`);
  const everything = (await p2.content()) + server2.log();
  check(!everything.includes('secret-pass-never-shown') && !everything.includes(Buffer.from('secret-pass-never-shown').toString('base64')), 'the SMTP password is never shown or logged');
  const logged = server2.phpProblems();
  check(server2.log().split('\n').filter((l) => l.includes('Mail not sent')).length === 3, 'each failed send is written to the PHP error log');
  for (const line of logged.filter((l) => !l.includes('Mail not sent'))) fail('PHP log: ' + line);
  server2.stop(); smtp.kill();

  await browser.close();
  console.log(failures.length ? `\n${failures.length} problem(s)` : '\nAll e-mail checks passed');
  process.exit(failures.length ? 1 : 0);
})();
