// Configuration (.env editor).
// Secrets never come back to the page, the log or the session; every write asks for the password; only the changed
// lines change and comments stay; a copy first, ten kept, restore; values set by the hosting are read-only;
// read-only mode when the file cannot be written; refusals leave the file untouched; roles; axe.
// The site reads a temporary file (APP_ENV_FILE): the real .env is never touched.
const { chromium } = require('playwright');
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
const SMTP_OLD = 'vecchia-password-smtp', SMTP_NEW = 'Nuova=password#smtp 2026', KEY = 'sup_sk_chiave-di-prova-0001';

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
const save = async (page, password = PW_S) => { await page.fill('#c-password', password); await page.click('text=Salva la configurazione'); };

async function editor(browser) {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'ara-env-'));
  const file = path.join(dir, '.env');
  const original = [
    '# Sito di prova', 'APP_ENV=staging', '', '# Posta: la casella del dominio', 'MAIL_TRANSPORT=log', 'MAIL_SMTP_PORT=587', `MAIL_SMTP_PASSWORD="${SMTP_OLD}"`,
    'RIGA_SCONOSCIUTA=resta-qui', '# MAIL_SMTP_HOST=commentata.example.it', `ADMIN_SETUP_TOKEN=${T1}`, `SUPERADMIN_SETUP_TOKEN=${T2}`, '',
  ].join('\n');
  fs.writeFileSync(file, original);
  const read = () => fs.readFileSync(file, 'utf8');
  // APP_URL and APP_NOINDEX reach the site from the environment (tests/server.cjs): here they play "set by the hosting".
  const server = await startServer(8211, { APP_ENV_FILE: file });
  const B = server.base;
  const { ctx: sctx, page: sp } = await account(browser, B, 'super', T2, 'agenzia', PW_S);
  const { ctx: mctx } = await account(browser, B, 'setup', T1, 'gestore', PW_M);
  const U = B + '/admin/configurazione';
  const token = async () => sp.getAttribute('body', 'data-token');
  const post = async (form) => sctx.request.post(U, { form: { _token: await token(), azione: 'salva', password: PW_S, ...form }, maxRedirects: 0 });

  check((await mctx.request.get(U)).status() === 404, 'owner must get 404 on the configuration');
  check((await sctx.request.post(U, { form: { _token: 'wrong', password: PW_S, 'v[APP_ENV]': 'production' } })).status() === 403, 'saving needs the form token');

  // ---------- what the page shows ----------
  await sp.goto(U);
  check(await sp.locator('nav.side a[href$="/admin/configurazione"]').count() === 1, 'agency menu has the configuration');
  let html = await sp.content();
  check(!html.includes(SMTP_OLD) && !html.includes(T1) && !html.includes(T2), 'secrets must never be printed in the page');
  check((await sp.textContent('#c-mail_smtp_password-state')).includes(`Impostato, ${SMTP_OLD.length} caratteri`), 'a secret shows only "set, N characters"');
  check((await sp.textContent('#c-sumup_api_key-state')).includes('Non impostato'), 'an empty secret says so');
  check(await sp.inputValue('#c-app_env') === 'staging' && await sp.inputValue('#c-mail_smtp_port') === '587', 'plain values are shown');
  check(await sp.isDisabled('#c-app_url') && await sp.inputValue('#c-app_url') === B && (await sp.textContent('#c-app_url-help')).includes('hosting'), 'a value set by the hosting is shown read-only');
  check(await sp.isDisabled('#c-app_noindex'), 'hosting value: select disabled too');
  check((await sp.textContent('#g-others + p')).includes('RIGA_SCONOSCIUTA') && !html.includes('resta-qui'), 'unknown lines: name listed, value not shown');
  const look = await sp.textContent('section[aria-labelledby=look-title]');
  check(look.includes('solo scritte su file') && look.includes('gestore esiste già') && look.includes('agenzia esiste già'), `"to look at" should list mail on log and both leftover codes, got: ${look}`);
  check(await sp.locator('#copie form').count() === 0, 'no copies before the first change');
  await audit(sp, 'configuration');
  if (SHOTS) await sp.screenshot({ path: path.join(SHOTS, 'config.png'), fullPage: true });

  // ---------- refusals leave the file alone ----------
  await sp.selectOption('#c-app_env', 'production');
  await save(sp, 'password-sbagliata');
  check((await sp.textContent('section[aria-labelledby=save-title] .alert--error')).includes('non è corretta') && read() === original, 'a wrong password changes nothing');
  check(await sp.inputValue('#c-app_env') === 'production', 'after a refusal the form keeps what was chosen');

  await sp.fill('#c-mail_smtp_port', '99999');
  await sp.fill('#c-mail_from_address', 'non-un-indirizzo');
  await sp.fill('#c-mail_smtp_host', 'https://smtp.example.it');
  await sp.fill('#c-app_locales', 'it,el');
  await sp.fill('#c-preflight_token', 'corto');
  await sp.fill('#c-sumup_api_key', KEY);
  await save(sp);
  for (const [id, text] of [['mail_smtp_port', 'da 1 a 65535'], ['mail_from_address', 'e-mail valido'], ['mail_smtp_host', 'nome del server'], ['app_locales', 'senza testi'], ['preflight_token', 'almeno 24']]) {
    check(((await sp.textContent(`#c-${id}-error`).catch(() => '')) || '').includes(text) && await sp.getAttribute(`#c-${id}`, 'aria-invalid') === 'true', `${id}: refused with a message tied to the field`);
  }
  html = await sp.content();
  check(read() === original, 'one wrong field: nothing is written, not even the right ones');
  check(!html.includes(KEY) && !html.includes('corto"'), 'a secret typed in a refused save is not printed back');
  check(await sp.inputValue('#c-mail_smtp_port') === '99999', 'a refused plain value stays in the field to be corrected');
  await audit(sp, 'configuration with errors');
  for (const [form, why] of [
    [{ 'v[MAIL_FROM_NAME]': 'Casa\nMAIL_TRANSPORT=smtp' }, 'a value with a newline'],
    [{ 'v[MAIL_FROM_NAME]': '"Casa"' }, 'a value wrapped in quotes'],
    [{ 'v[APP_ENV]': 'test' }, 'a value outside the allowed ones'],
    [{ 'v[APP_DEFAULT_LOCALE]': 'en', 'v[APP_LOCALES]': 'it' }, 'a main language that is not active'],
    [{ 'v[SITE_ACCESS_CODE]': 'a b' }, 'a malformed access code'],
    [{ 'v[BOOKING_MIN_NIGHTS]': '0' }, 'zero minimum nights'],
    [{ 'v[MAIL_TO_ADDRESS]': 'a@example.it,b@example.it,c@example.it,d@example.it,e@example.it,f@example.it' }, 'six recipients'],
  ]) {
    check((await post(form)).status() === 422 && read() === original, `${why} must be refused`);
  }
  check((await post({ 'v[APP_URL]': 'https://altro.example.it', 'v[CHIAVE_NUOVA]': 'x', 'v[RIGA_SCONOSCIUTA]': 'x' })).status() === 303 && read() === original, 'hosting values and unknown keys posted by hand are ignored');

  // ---------- a real save ----------
  await sp.goto(U);
  await sp.selectOption('#c-mail_transport', 'smtp');
  await sp.fill('#c-mail_smtp_host', 'smtp.example.it');
  await sp.fill('#c-mail_smtp_port', '465');
  await sp.fill('#c-mail_from_address', 'info@example.it');
  await sp.fill('#c-mail_smtp_password', SMTP_NEW);
  await sp.check('input[name="svuota[ADMIN_SETUP_TOKEN]"]');
  await save(sp);
  const said = await flash(sp);
  check(said.includes('MAIL_SMTP_PASSWORD') && said.includes('ADMIN_SETUP_TOKEN') && !said.includes(SMTP_NEW), `the confirmation names the keys, never the values: ${said}`);
  const expected = original
    .replace('MAIL_TRANSPORT=log', 'MAIL_TRANSPORT=smtp').replace('MAIL_SMTP_PORT=587', 'MAIL_SMTP_PORT=465')
    .replace(`MAIL_SMTP_PASSWORD="${SMTP_OLD}"`, `MAIL_SMTP_PASSWORD=${SMTP_NEW}`).replace(`ADMIN_SETUP_TOKEN=${T1}`, 'ADMIN_SETUP_TOKEN=')
    .replace(/\n$/, '') + '\nMAIL_FROM_ADDRESS=info@example.it\nMAIL_SMTP_HOST=smtp.example.it\n';
  check(read() === expected, `only the changed lines change; comments, unknown and commented lines stay; new keys go at the end. Got:\n${read()}`);
  check((await sp.textContent('#c-mail_smtp_password-state')).includes(`Impostato, ${SMTP_NEW.length} caratteri`), 'the new secret is in use (value with = # and a space kept whole)');
  check(await sp.inputValue('#c-mail_smtp_host') === 'smtp.example.it' && (await sp.textContent('#c-admin_setup_token-state')).includes('Non impostato'), 'the page shows the saved state');
  const look2 = await sp.textContent('section[aria-labelledby=look-title]');
  check(!look2.includes('solo scritte su file') && !look2.includes('gestore esiste già') && look2.includes('agenzia esiste già'), '"to look at" follows the new values');
  const copies = () => fs.readdirSync(path.join(server.storage, 'config')).filter((f) => f.endsWith('.env')).sort();
  check(copies().length === 1 && fs.readFileSync(path.join(server.storage, 'config', copies()[0]), 'utf8') === original, 'the file of before is copied first');
  const logText = fs.readFileSync(path.join(server.storage, 'data', 'config-log.json'), 'utf8');
  check(logText.includes('MAIL_SMTP_PASSWORD') && logText.includes('agenzia') && ![SMTP_NEW, SMTP_OLD, T1, 'smtp.example.it', 'info@example.it'].some((v) => logText.includes(v)), 'the log holds who and which keys, never a value');
  const sessions = fs.readdirSync(path.join(server.storage, 'sessions')).map((f) => fs.readFileSync(path.join(server.storage, 'sessions', f), 'utf8')).join('');
  check(!sessions.includes(SMTP_NEW) && !sessions.includes(KEY), 'no secret in the session files');
  check((await sp.textContent('.table tbody tr')).includes('agenzia'), 'the log is shown on the page');
  check((await (await sctx.request.get(B + '/admin/email')).text()).includes('smtp.example.it'), 'the rest of the admin uses the new values at once');
  await audit(sp, 'configuration after a save');
  if (SHOTS) await sp.screenshot({ path: path.join(SHOTS, 'config-saved.png'), fullPage: true });

  await save(sp);
  check((await flash(sp)).includes('Nessuna modifica') && copies().length === 1, 'saving with nothing changed writes nothing and copies nothing');
  check((await mctx.request.get(B + '/admin/setup?token=' + T1)).status() === 404, 'the emptied activation code no longer opens the setup page');

  // ---------- copies: ten kept, restore ----------
  for (let i = 1; i <= 11; i++) {
    check((await post({ 'v[MAIL_FROM_NAME]': 'Casa ' + i })).status() === 303, `save ${i}`);
  }
  check(copies().length === 10, `ten copies are kept, got ${copies().length}`);
  check(read().includes('MAIL_FROM_NAME=Casa 11') && (read().match(/MAIL_FROM_NAME=/g) || []).length === 1, 'a key added once is rewritten in place, not added again');
  await sp.goto(U);
  check(await sp.locator('#copie input[name=copia]').count() === 10, 'the page offers the ten copies');
  const beforeRestore = read();
  await sp.fill('#r-password', 'sbagliata');
  await sp.click('text=Ripristina questa copia');
  check((await sp.textContent('#copie .alert--error')).includes('non è corretta') && read() === beforeRestore, 'restore needs the password too');
  await sp.fill('#r-password', PW_S);
  await sp.click('text=Ripristina questa copia');
  check((await flash(sp)).includes('ripristinata') && read().includes('MAIL_FROM_NAME=Casa 10') && !read().includes('Casa 11'), 'restore puts back the file of before the last change');
  check((await sp.textContent('.table tbody tr')).includes('Ripristino') && copies().length === 10, 'a restore is logged and is itself copied');
  check((await sctx.request.post(U, { form: { _token: await token(), azione: 'ripristina', password: PW_S, copia: '../../data/accounts' } })).status() === 422, 'a made-up copy name is refused');

  // ---------- phones and dark theme ----------
  for (const [width, theme] of [[390, 'light'], [320, 'dark']]) {
    const ctx = await browser.newContext({ viewport: { width, height: 800 }, storageState: await sctx.storageState() });
    await ctx.addCookies([{ name: 'ara_theme', value: theme, url: B }]);
    const page = await ctx.newPage();
    await page.goto(U);
    await audit(page, `configuration ${width}px ${theme}`);
    if (SHOTS && width === 390) await page.screenshot({ path: path.join(SHOTS, 'config-390.png'), fullPage: true });
    await ctx.close();
  }

  // ---------- too many wrong passwords ----------
  let last;
  for (let i = 0; i < 5; i++) last = await sctx.request.post(U, { form: { _token: await token(), azione: 'salva', password: 'no-' + i, 'v[APP_ENV]': 'production' }, maxRedirects: 0 });
  check(last.status() === 303 && last.headers().location.endsWith('/admin/login') && !read().includes('APP_ENV=production'), 'five wrong passwords close the session and change nothing');
  check((await sctx.request.get(U, { maxRedirects: 0 })).status() === 303, 'after that the configuration asks to sign in again');

  server.stop();
  for (const line of server.phpProblems()) fail('PHP log: ' + line);
}

async function readOnly(browser) {
  // A file in a folder that does not exist: the site can neither read nor create it.
  const file = path.join(os.tmpdir(), 'ara-env-missing-' + Date.now(), '.env');
  const server = await startServer(8212, { APP_ENV_FILE: file, SUPERADMIN_SETUP_TOKEN: T2 });
  const B = server.base;
  const { ctx, page } = await account(browser, B, 'super', T2, 'agenzia', PW_S);
  await page.goto(B + '/admin/configurazione');
  check((await page.textContent('main .alert--notice')).includes('Sola lettura'), 'read-only mode is announced');
  check(await page.locator('#c-password').count() === 0 && await page.isDisabled('#c-app_env') && await page.isDisabled('#c-mail_smtp_password'), 'read-only: fields disabled, nothing to save with');
  check((await page.textContent('#c-superadmin_setup_token-state')).includes('dall’hosting') && !(await page.content()).includes(T2), 'a secret set by the hosting: said, not shown');
  check((await page.textContent('section[aria-labelledby=look-title]')).includes('non esiste ancora'), 'a missing file is said');
  await audit(page, 'configuration read-only');
  const r = await ctx.request.post(B + '/admin/configurazione', { form: { _token: await page.getAttribute('body', 'data-token'), azione: 'salva', password: PW_S, 'v[APP_ENV]': 'production' } });
  check((await r.text()).includes('non può scrivere') && !fs.existsSync(file), 'read-only: a save sent by hand is refused');
  server.stop();
  for (const line of server.phpProblems()) fail('PHP log (read-only): ' + line);
}

(async () => {
  const browser = await chromium.launch();
  await editor(browser);
  await readOnly(browser);
  await browser.close();
  console.log(failures.length ? `\n${failures.length} problem(s)` : '\nAll configuration checks passed');
  process.exit(failures.length ? 1 : 0);
})();
