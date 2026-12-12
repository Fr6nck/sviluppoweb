// Release build, preflight and the layout of the deploy guide.
// Build: the zip holds what the server needs and nothing else; the build stops on a PHP warning, on a link that
// would leave a sub-folder, on a missing file. Preflight: blocks in production what it only reports elsewhere;
// command line, token address and admin page give the same list. Deploy: the "public_html" variant really serves.
const { chromium } = require('playwright');
const { execFileSync, spawnSync, spawn } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');
const startServer = require('./server.cjs');

const root = path.join(__dirname, '..');
const axeSource = fs.readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');
const SHOTS = process.env.SHOTS_DIR || '';
const failures = [];
const fail = (msg) => { failures.push(msg); console.log('  ✗ ' + msg); };
const check = (ok, msg) => { if (!ok) fail(msg); };
const tmp = (name) => fs.mkdtempSync(path.join(os.tmpdir(), name));
const T2 = 'setup-token-super-456', T1 = 'setup-token-manager-123', PW = 'studio-di-prova-2026';
const cleanEnv = (extra) => ({ PATH: process.env.PATH, ...extra });

async function audit(page, label) {
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  if (overflow > 0) fail(`${label}: horizontal scroll (${overflow}px)`);
  await page.evaluate(axeSource);
  const result = await page.evaluate(() => axe.run(document, { runOnly: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'] }));
  for (const v of result.violations) fail(`${label}: axe ${v.id} — ${v.nodes.length} node(s): ${v.nodes[0].target.join(' ')}`);
}
// A copy of the project to build from (and to break on purpose), without touching the working copy or its dist/.
function copyProject() {
  const dir = tmp('ara-src-');
  for (const entry of ['src', 'views', 'content', 'public', 'resources/sw.js', 'tools', 'docs', '.env.example']) {
    fs.cpSync(path.join(root, entry), path.join(dir, entry), { recursive: true });
  }
  // Things a working copy has and a release must not carry.
  fs.writeFileSync(path.join(dir, '.env'), 'APP_URL=https://segreto.example\nMAIL_SMTP_PASSWORD=non-deve-uscire\n');
  fs.mkdirSync(path.join(dir, 'storage/data'), { recursive: true });
  fs.writeFileSync(path.join(dir, 'storage/data/inbox.json'), '[{"email":"ospite@example.com"}]');
  fs.writeFileSync(path.join(dir, 'public/assets/media/f-12345678-abcdef-720.jpg'), 'uploaded photo');
  return dir;
}
const build = (dir, args = ['--prova=https://prova.example.it', '--produzione=https://www.example.it', '--tieni']) =>
  spawnSync('php', [path.join(dir, 'tools/build-release.php'), ...args], { encoding: 'utf8', env: cleanEnv({}) });

(async () => {
  // ---------- build ----------
  const src = copyProject();
  const good = build(src);
  check(good.status === 0 && good.stdout.includes('Release pronta'), `build: should succeed, got ${good.status}: ${(good.stderr || good.stdout).slice(-300)}`);
  check(/provati alla radice/.test(good.stdout) && /provati nella sotto-cartella/.test(good.stdout), 'build: pages are rendered at the root and in a sub-folder');
  const dist = path.join(src, 'dist');
  const zipName = fs.readdirSync(dist).find((f) => f.endsWith('.zip'));
  const out = path.join(dist, fs.readdirSync(dist).find((f) => f.startsWith('build-')));
  check(/^anfiteatro-romano-assisi-\d{8}-\d{4}\.zip$/.test(zipName || ''), `build: zip name, got ${zipName}`);
  const listing = execFileSync('unzip', ['-Z1', path.join(dist, zipName)], { encoding: 'utf8' }).trim().split('\n');
  const has = (f) => listing.includes(f);
  for (const f of ['sito/public/index.php', 'sito/public/.htaccess', 'sito/public/.user.ini', 'sito/src/App.php', 'sito/views/layout.php', 'sito/content/settings.php',
    'sito/resources/sw.js', 'sito/tools/preflight.php', 'sito/config/versione.php', 'sito/storage/.htaccess', 'sito/storage/data/.gitkeep', 'sito/.htaccess',
    'sito/public/assets/media/.htaccess', 'sito/public/assets/js/admin.js', 'sito/public/assets/img/app/icon-512.png', 'sito/public/assets/img/gate.jpg',
    'env/prova.env', 'env/produzione.env', 'varianti/htaccess-con-https.txt', 'varianti/index-per-public_html.php', 'DEPLOY.md', 'LEGGIMI.txt']) {
    check(has(f), `zip: ${f} must be there`);
  }
  const forbidden = listing.filter((f) => /(^|\/)\.env$|\.json$|\.eml$|sito\/tests\/|node_modules|sito\/tools\/(?!preflight)|resources\/photos|media\/f-|sito\/docs\/|\.git\//.test(f));
  check(forbidden.length === 0, `zip: must not carry ${forbidden.join(', ')}`);
  const everything = execFileSync('unzip', ['-p', path.join(dist, zipName)], { encoding: 'latin1', maxBuffer: 1 << 28 });
  check(!everything.includes('non-deve-uscire') && !everything.includes('ospite@example.com') && !everything.includes('segreto.example'), 'zip: nothing of the local .env or of the local data');
  const version = fs.readFileSync(path.join(out, 'sito/config/versione.php'), 'utf8');
  check(/'date' => '\d\d\/\d\d\/\d{4} \d\d:\d\d'/.test(version) && /'commit' => '.+'/.test(version), 'build: version file with date and commit');
  const envOf = (f) => Object.fromEntries(fs.readFileSync(path.join(out, 'env', f), 'utf8').split('\n').filter((l) => /^[A-Z_]+=/.test(l)).map((l) => [l.slice(0, l.indexOf('=')), l.slice(l.indexOf('=') + 1)]));
  const [stg, prod] = [envOf('prova.env'), envOf('produzione.env')];
  check(stg.APP_ENV === 'staging' && stg.APP_URL === 'https://prova.example.it' && stg.APP_NOINDEX === '1' && stg.PAYMENT_MODE === 'test' && stg.MAIL_TRANSPORT === 'smtp', 'env model: staging values');
  check(prod.APP_ENV === 'production' && prod.APP_URL === 'https://www.example.it' && prod.APP_NOINDEX === '0' && prod.PAYMENT_MODE === 'test', 'env model: production values (payment still in test until tried)');
  const codes = [stg.ADMIN_SETUP_TOKEN, stg.SUPERADMIN_SETUP_TOKEN, stg.PREFLIGHT_TOKEN, prod.ADMIN_SETUP_TOKEN, prod.SUPERADMIN_SETUP_TOKEN, prod.PREFLIGHT_TOKEN];
  check(codes.every((c) => /^[a-f0-9]{40}$/.test(c || '')) && new Set(codes).size === 6, 'env models: six fresh one-time codes, all different');
  check(codes.every((c) => !good.stdout.includes(c)), 'build: the codes are never printed');
  check(stg.MAIL_SMTP_PASSWORD === '' && stg.SUMUP_API_KEY === '' && stg.SITE_ACCESS_CODE === '', 'env model: no passwords or keys filled in');
  check(fs.readFileSync(path.join(out, 'varianti/htaccess-con-https.txt'), 'utf8').includes('RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [R=301,L]'), 'variant: https rule');
  const again = build(src, ['--prova=http://prova.example.it']);
  check(again.status === 1 && again.stderr.includes('https://'), 'build: a staging address without https is refused');
  check(build(src, []).status === 1, 'build: --prova is required');

  // The build must stop on what would break on the server.
  const breakAndBuild = (file, change, expected, label) => {
    const dir = copyProject();
    const target = path.join(dir, file);
    fs.writeFileSync(target, change(fs.readFileSync(target, 'utf8')));
    const result = build(dir);
    check(result.status === 1 && result.stderr.includes(expected), `build must stop on ${label}: got ${result.status}, "${result.stderr.trim().slice(0, 160)}"`);
    check(!fs.readdirSync(path.join(dir, 'dist')).some((f) => f.endsWith('.zip')), `no zip after ${label}`);
    fs.rmSync(dir, { recursive: true, force: true });
  };
  breakAndBuild('views/pages/area.php', (s) => s + "\n<?php echo $questaVariabileNonEsiste; ?>\n", 'registrato problemi', 'a PHP warning in a page');
  breakAndBuild('views/partials/footer.php', (s) => s + '\n<a href="/it/privacy">privacy</a>\n', 'fuori dalla cartella del sito', 'a link that ignores the folder of the site');
  breakAndBuild('public/assets/css/site.css', (s) => s + '\n.x { background: url("../img/non-esiste.jpg"); }\n', 'non c’è', 'a file a style sheet asks for and is missing');
  breakAndBuild('views/pages/info.php', (s) => s + "\n<?php funzione_che_non_esiste(); ?>\n", 'invece di 200', 'a fatal error in a page');
  breakAndBuild('views/admin/login.php', (s) => s + '\n<?php syntax error here\n', 'sintassi', 'a syntax error in a page the crawl may not reach');

  // ---------- deploy: the public_html layout really serves ----------
  const host = tmp('ara-host-');
  fs.cpSync(path.join(out, 'sito'), path.join(host, 'anfiteatro'), { recursive: true });
  fs.renameSync(path.join(host, 'anfiteatro/public'), path.join(host, 'public_html'));
  fs.copyFileSync(path.join(out, 'varianti/index-per-public_html.php'), path.join(host, 'public_html/index.php'));
  fs.writeFileSync(path.join(host, 'anfiteatro/.env'), `APP_URL=http://127.0.0.1:8205\nAPP_ENV=staging\nAPP_NOINDEX=1\nPREFLIGHT_TOKEN=${stg.PREFLIGHT_TOKEN}\nSUPERADMIN_SETUP_TOKEN=${T2}\n`);
  fs.writeFileSync(path.join(host, 'router.php'), `<?php $f = __DIR__ . '/public_html' . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH); if (is_file($f) && !str_ends_with($f, '.php')) { return false; } $_SERVER['SCRIPT_NAME'] = '/index.php'; require __DIR__ . '/public_html/index.php';`);
  let hostLog = '';
  const php = spawn('php', ['-d', 'upload_max_filesize=16M', '-d', 'post_max_size=18M', '-S', '127.0.0.1:8205', '-t', path.join(host, 'public_html'), path.join(host, 'router.php')], { env: cleanEnv({}) });
  php.stderr.on('data', (d) => { hostLog += d; });
  process.on('exit', () => php.kill());
  const H = 'http://127.0.0.1:8205';
  for (let i = 0; i < 50; i++) { try { await fetch(H + '/robots.txt'); break; } catch { await new Promise((r) => setTimeout(r, 100)); } }
  const homePage = await (await fetch(H + '/it/')).text();
  check(/assets\/css\/site\.css\?v=\d+/.test(homePage) && homePage.includes('<nav'), 'public_html layout: pages render and static files are versioned');
  check(fs.existsSync(path.join(host, 'anfiteatro/storage/data')) && !fs.existsSync(path.join(host, 'public_html/storage')), 'public_html layout: data stays outside the web root');
  const browser = await chromium.launch();
  const hp = await (await browser.newContext({ viewport: { width: 1366, height: 900 } })).newPage();
  await hp.goto(`${H}/admin/super?token=${T2}`);
  await hp.fill('#user', 'agenzia'); await hp.fill('#password', PW); await hp.fill('#repeat', PW); await hp.click('button[type=submit]');
  await hp.fill('#user', 'agenzia'); await hp.fill('#password', PW); await hp.click('button[type=submit]');
  await hp.waitForSelector('h1');
  check((await hp.textContent('.version')).match(/\d\d\/\d\d\/\d{4}/), 'release: the admin shows the version of the site');
  const fx = tmp('ara-fx-');
  execFileSync('php', [path.join(__dirname, 'make-images.php'), fx]);
  await hp.goto(H + '/admin/immagini');
  await hp.setInputFiles('#up-file', path.join(fx, 'large.jpg')); await hp.fill('#up-alt-it', 'Prova'); await hp.fill('#up-alt-en', 'Test');
  await hp.click('#carica button[type=submit]'); await hp.waitForSelector('h1');
  const uploaded = fs.readdirSync(path.join(host, 'public_html/assets/media')).filter((f) => f.endsWith('.webp'));
  check(uploaded.length === 2 && (await fetch(`${H}/assets/media/${uploaded[0]}`)).status === 200, 'public_html layout: uploads land in the web root that is really served');

  // ---------- preflight: token address ----------
  const viaUrl = await fetch(`${H}/preflight/${stg.PREFLIGHT_TOKEN}`);
  const report = await viaUrl.text();
  check(viaUrl.status === 200 && viaUrl.headers.get('content-type').startsWith('text/plain') && report.includes('Verifica prima della pubblicazione'), 'preflight address: opens with the code');
  check(viaUrl.headers.get('cache-control') === 'no-store' && viaUrl.headers.get('x-robots-tag').includes('noindex'), 'preflight address: never cached or indexed');
  check((await fetch(`${H}/preflight/${'0'.repeat(40)}`)).status === 404 && (await fetch(`${H}/preflight/`)).status === 404, 'preflight address: 404 with a wrong code');
  check(report.includes('Ambiente: prova') && /\[BLOCCA\] Codice di attivazione dell’agenzia|\[ATTENZIONE\] Codice di attivazione dell’agenzia/.test(report), 'preflight: reminds of the leftover activation code');
  check(!report.includes(T2) && !report.includes(stg.PREFLIGHT_TOKEN), 'preflight: never prints codes');
  check(/Versione del sito\n\s+\d\d\/\d\d\/\d{4}/.test(report), 'preflight: shows the version of the release');
  php.kill();
  check(!/PHP (Warning|Notice|Deprecated|Fatal)/.test(hostLog), `public_html layout: PHP log must be clean: ${hostLog.split('\n').filter((l) => /PHP /.test(l))[0] || ''}`);

  // ---------- preflight: command line, by environment ----------
  const cli = (env, storage) => spawnSync('php', [path.join(out, 'sito/tools/preflight.php'), '--senza-rete'], { encoding: 'utf8', env: cleanEnv({ APP_STORAGE: storage, APP_MEDIA: storage + '/media', ...env }) });
  const empty = tmp('ara-pf-');
  const dev = cli({ APP_URL: 'http://127.0.0.1:8080' }, empty);
  check(dev.status === 0 && dev.stdout.includes('Nessun blocco') && dev.stdout.includes('Ambiente: sviluppo'), 'preflight in development: reports, never blocks');
  const prodRun = cli({ APP_URL: 'https://www.example.it', APP_ENV: 'production', APP_NOINDEX: '0' }, empty);
  check(prodRun.status === 1 && prodRun.stdout.includes('NON PUBBLICARE'), 'preflight in production on an empty site: exit 1');
  for (const line of ['[BLOCCA] Account dell’agenzia', '[BLOCCA] Account del gestore', '[BLOCCA] Invio: solo su file (sviluppo)', '[BLOCCA] Destinatari delle richieste: 0', '[ATTENZIONE] Dati ancora da confermare']) {
    check(prodRun.stdout.includes(line), `preflight in production: expected "${line}"`);
  }
  check(prodRun.stdout.includes('[ OK ] Sito visibile a Google') && prodRun.stdout.includes('[ OK ] Canali collegati'), 'preflight in production: what is fine is said too');
  const badUrl = cli({ APP_URL: 'http://www.example.it', APP_ENV: 'production' }, empty);
  check(/\[BLOCCA\] Indirizzo del sito/.test(badUrl.stdout) && /\[ATTENZIONE\] Sito nascosto a Google/.test(badUrl.stdout), 'preflight in production: http address blocks, noindex is flagged');
  check(/\[BLOCCA\] Ambiente/.test(cli({ APP_URL: 'https://www.example.it', APP_ENV: 'test' }, empty).stdout), 'preflight: APP_ENV=test blocks');
  check(/\[BLOCCA\] Sito visibile a Google/.test(cli({ APP_URL: 'https://prova.example.it', APP_ENV: 'staging', APP_NOINDEX: '0' }, empty).stdout), 'preflight on staging: a site open to Google blocks');
  fs.mkdirSync(empty + '/data', { recursive: true });
  fs.writeFileSync(empty + '/data/channel-switch.json', JSON.stringify({ connected: false, at: 1, by: 'x' }));
  check(cli({ APP_URL: 'https://www.example.it', APP_ENV: 'production' }, empty).stdout.includes('[BLOCCA] Canali scollegati'), 'preflight in production: disconnected channels block');
  check(cli({ APP_URL: 'https://prova.example.it', APP_ENV: 'staging' }, empty).stdout.includes('[ATTENZIONE] Canali scollegati'), 'preflight on staging: disconnected channels are a warning');
  const pay = cli({ APP_URL: 'https://www.example.it', APP_ENV: 'production', PAYMENT_PROVIDER: 'sumup' }, empty).stdout;
  check(/\[BLOCCA\] Configurazione\n\s+Pagamento online spento: mancano/.test(pay), 'preflight: a payment provider without keys blocks');
  const sealed = tmp('ara-ro-');
  fs.chmodSync(sealed, 0o555);
  if (process.getuid && process.getuid() !== 0) check(cli({ APP_URL: 'http://127.0.0.1:8080' }, sealed).stdout.includes('[BLOCCA] storage/data scrivibile'), 'preflight: a folder the site cannot write blocks');

  // ---------- preflight: admin page ----------
  const server = await startServer(8206, { ADMIN_SETUP_TOKEN: T1, SUPERADMIN_SETUP_TOKEN: T2, APP_ENV: 'production', APP_NOINDEX: '0' });
  const B = server.base;
  const sctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  const sp = await sctx.newPage();
  sp.on('pageerror', (e) => fail(`JS error: ${e.message}`));
  for (const [role, token, user] of [['super', T2, 'agenzia'], ['setup', T1, 'gestore']]) {
    await sp.goto(`${B}/admin/${role}?token=${token}`);
    await sp.fill('#user', user); await sp.fill('#password', PW); await sp.fill('#repeat', PW); await sp.click('button[type=submit]');
  }
  const mctx = await browser.newContext();
  const mp = await mctx.newPage();
  await mp.goto(B + '/admin/login'); await mp.fill('#user', 'gestore'); await mp.fill('#password', PW); await mp.click('button[type=submit]'); await mp.waitForSelector('h1');
  check((await mctx.request.get(B + '/admin/verifica')).status() === 404, 'owner must get 404 on the checks page');
  check((await fetch(B + '/preflight/qualunque-cosa-di-lungo-abbastanza')).status === 404, 'preflight address does not exist without PREFLIGHT_TOKEN');
  await sp.fill('#user', 'agenzia'); await sp.fill('#password', PW); await sp.click('button[type=submit]'); await sp.waitForSelector('h1');
  await sp.goto(B + '/admin/verifica');
  const text = await sp.textContent('main');
  check(text.includes('Non pubblicare') && text.includes('Codice di attivazione dell’agenzia') && text.includes('produzione'), 'admin page: production with leftover codes blocks');
  check(await sp.locator('.checks .status--new').count() >= 3 && await sp.locator('.checks li').count() > 25, 'admin page: the whole list, blocks marked');
  await audit(sp, 'checks page');
  if (SHOTS) await sp.screenshot({ path: path.join(SHOTS, 'preflight.png'), fullPage: true });
  await sp.click('.preflight-run button');
  check((await sp.textContent('.preflight-run .help')).includes('Verifica completa'), 'admin page: full check on request');
  for (const theme of ['light', 'dark']) for (const width of [320, 390, 1366]) {
    const c = await browser.newContext({ viewport: { width, height: 800 }, colorScheme: theme, storageState: await sctx.storageState() });
    const p = await c.newPage();
    await p.goto(B + '/admin/verifica'); await audit(p, `checks page ${theme} ${width}`);
    await c.close();
  }
  await browser.close();
  server.stop();
  for (const line of server.phpProblems()) fail('PHP log: ' + line);

  // ---------- the guide agrees with the build ----------
  const guide = fs.readFileSync(path.join(root, 'docs/DEPLOY.md'), 'utf8');
  for (const word of ['env/prova.env', 'env/produzione.env', 'varianti/index-per-public_html.php', 'varianti/htaccess-con-https.txt', 'tools/build-release.php', 'tools/preflight.php',
    'storage/', 'public/assets/media/', 'ADMIN_SETUP_TOKEN', 'SUPERADMIN_SETUP_TOKEN', 'PREFLIGHT_TOKEN', '/admin/super?token=', '/admin/setup?token=']) {
    check(guide.includes(word), `deploy guide must mention ${word}`);
  }
  for (const key of [...guide.matchAll(/`([A-Z][A-Z_]{4,})(?:=[^`]*)?`/g)].map((m) => m[1])) {
    check(key in stg, `deploy guide names ${key}, which the .env model does not have`);
  }
  for (const dir of [src, host, fx, empty]) fs.rmSync(dir, { recursive: true, force: true });
  console.log(failures.length ? `\n${failures.length} problem(s)` : '\nAll release checks passed');
  process.exit(failures.length ? 1 : 0);
})();
