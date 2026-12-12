// Owner app suite: manifest, service worker (scope, offline page, nothing personal cached),
// install banner on emulated Android and iPhone, the subscribe flow with a stubbed PushManager,
// real encrypted pushes to a fake push service (decrypted here), the icon badge, per-device
// errors, limits, and axe-core. No real push service is ever called.
const { chromium, devices } = require('playwright');
const { spawn } = require('child_process');
const crypto = require('crypto');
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
const PUSH = 'http://127.0.0.1:8161';
const b64 = (buf) => Buffer.from(buf).toString('base64url');

async function audit(page, label) {
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  if (overflow > 0) fail(`${label}: horizontal scroll (${overflow}px)`);
  await page.evaluate(axeSource);
  const result = await page.evaluate(() => axe.run(document, { runOnly: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'] }));
  for (const v of result.violations) fail(`${label}: axe ${v.id} — ${v.nodes.length} node(s): ${v.nodes[0].target.join(' ')}`);
}

/** A "phone": its own key pair, as a browser would create when subscribing. */
function phone(name, kind = 'push') {
  const ecdh = crypto.createECDH('prime256v1');
  ecdh.generateKeys();
  const auth = crypto.randomBytes(16);
  return { name, ecdh, auth, sub: { endpoint: `${PUSH}/${kind}/${name}`, p256dh: b64(ecdh.getPublicKey()), auth: b64(auth) } };
}
/** RFC 8291, receiving side. */
function decrypt(device, bodyB64) {
  const body = Buffer.from(bodyB64, 'base64');
  const salt = body.subarray(0, 16);
  const sender = body.subarray(21, 86);
  const hkdf = (ikm, s, info, len) => Buffer.from(crypto.hkdfSync('sha256', ikm, s, info, len));
  const ikm = hkdf(device.ecdh.computeSecret(sender), device.auth, Buffer.concat([Buffer.from('WebPush: info\0'), device.ecdh.getPublicKey(), sender]), 32);
  const decipher = crypto.createDecipheriv('aes-128-gcm', hkdf(ikm, salt, Buffer.from('Content-Encoding: aes128gcm\0'), 16), hkdf(ikm, salt, Buffer.from('Content-Encoding: nonce\0'), 12));
  decipher.setAuthTag(body.subarray(body.length - 16));
  const plain = Buffer.concat([decipher.update(body.subarray(86, body.length - 16)), decipher.final()]);
  return JSON.parse(plain.subarray(0, plain.length - 1).toString('utf8'));
}

(async () => {
  const pushDir = fs.mkdtempSync(path.join(os.tmpdir(), 'ara-push-'));
  const fake = spawn('php', ['-S', '127.0.0.1:8161', path.join(__dirname, 'fake-push.php')], { env: { ...process.env, FAKE_PUSH_DIR: pushDir } });
  process.on('exit', () => fake.kill());
  const received = (device) => { const f = path.join(pushDir, device.name + '.json'); return fs.existsSync(f) ? JSON.parse(fs.readFileSync(f, 'utf8')).map((m) => decrypt(device, m.body)) : []; };

  const server = await startServer(8162, { ADMIN_SETUP_TOKEN: 'pwa-setup-token-1', SUPERADMIN_SETUP_TOKEN: 'pwa-setup-token-2', APP_ENV: 'test', MAIL_TRANSPORT: 'log', MAIL_TO_ADDRESS: 'casa@example.test' });
  const B = server.base;
  const browser = await chromium.launch();
  const login = async (page, user = 'gestore', password = 'casa-di-prova-2026') => {
    await page.goto(`${B}/admin/login`); await page.fill('#user', user); await page.fill('#password', password); await page.click('button[type=submit]');
  };
  const anon = await browser.newContext();

  // --- 1. the app's files, without login ---
  const manifestRes = await anon.request.get(`${B}/admin/manifest.webmanifest`);
  const manifest = await manifestRes.json();
  check(manifestRes.status() === 200 && manifestRes.headers()['content-type'].startsWith('application/manifest+json'), 'manifest: served without login');
  check(manifest.scope === '/admin' && manifest.start_url === '/admin' && manifest.display === 'standalone' && manifest.name === 'Gestione Anfiteatro Romano Assisi', 'manifest: scope and start without trailing slash, standalone');
  check(['any', 'maskable', 'monochrome'].every((p) => manifest.icons.some((i) => i.purpose === p)) && manifest.icons.some((i) => i.sizes === '192x192') && manifest.icons.some((i) => i.sizes === '512x512'), 'manifest: 192, 512, maskable and monochrome icons');
  for (const icon of [...manifest.icons.map((i) => i.src), '/assets/img/app/apple-touch-180.png']) {
    const r = await anon.request.get(B + icon);
    check(r.status() === 200 && r.headers()['content-type'] === 'image/png', `icon ${icon} is served as PNG`);
  }
  const sw = await anon.request.get(`${B}/admin/sw.js`);
  const swText = await sw.text();
  check(sw.status() === 200 && sw.headers()['service-worker-allowed'] === '/admin' && sw.headers()['content-type'].includes('javascript'), 'service worker: served without login, allowed on /admin');
  check(!/__[A-Z]+__/.test(swText) && swText.includes("var BASE = '/admin'"), 'service worker: placeholders filled in');
  check((await (await anon.request.get(`${B}/admin/offline`)).text()).includes('Sei offline'), 'offline page: served without login');
  // These three are fetched in the background while the owner signs in: a session here once signed them out again.
  for (const f of ['manifest.webmanifest', 'sw.js', 'offline']) {
    check(!(await anon.request.get(`${B}/admin/${f}`)).headers()['set-cookie'], `${f}: must not start a session`);
  }
  const home = await (await anon.request.get(`${B}/it/`)).text();
  check(!home.includes('manifest') && !home.includes('admin.js') && !home.includes('serviceWorker'), 'the public site has no app, no banner, no service worker');

  // --- accounts ---
  const setup = await anon.newPage();
  for (const [kind, token, user, password] of [['setup', 'pwa-setup-token-1', 'gestore', 'casa-di-prova-2026'], ['super', 'pwa-setup-token-2', 'agenzia', 'studio-di-prova-2026']]) {
    await setup.goto(`${B}/admin/${kind}?token=${token}`);
    await setup.fill('#user', user); await setup.fill('#password', password); await setup.fill('#repeat', password); await setup.click('button[type=submit]');
  }
  check(!(await setup.locator('.appbar').count()), 'login page: no install banner, no notification invite');
  await setup.close();

  // --- 2. a real service worker in Chromium ---
  const desk = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  const page = await desk.newPage();
  page.on('pageerror', (e) => fail(`JS error: ${e.message}`));
  await login(page);
  const scope = await page.evaluate(async () => {
    for (let i = 0; i < 50; i++) {
      const reg = await navigator.serviceWorker.getRegistration('/admin');
      if (reg && reg.active) return reg.scope;
      await new Promise((r) => setTimeout(r, 100));
    }
    return null;
  });
  check(scope === `${B}/admin`, `service worker: active with scope /admin (no trailing slash), got ${scope}`);
  await page.goto(`${B}/admin/richieste`); await page.goto(`${B}/admin/account`);
  const cached = await page.evaluate(async () => { const out = []; for (const k of await caches.keys()) for (const r of await (await caches.open(k)).keys()) out.push(new URL(r.url).pathname); return out; });
  check(cached.includes('/admin/offline') && cached.every((p) => p === '/admin/offline' || p.startsWith('/assets/')), `service worker: only the offline page and its files are stored, got ${cached.join(', ')}`);
  check(!(await page.isVisible('#install-banner')), 'desktop: no install banner');
  await page.reload(); // now controlled by the worker
  await desk.setOffline(true);
  await page.goto(`${B}/admin/richieste`).catch(() => {});
  check((await page.textContent('body')).includes('Sei offline'), 'offline: the offline page instead of the browser error');
  await audit(page, 'offline page');
  await desk.setOffline(false);

  // The worker's push and click handlers, run here with a stand-in for the browser's worker globals
  // (headless Chromium has no notification centre to deliver a real push to).
  {
    const handlers = {}; const calls = { shown: [], badge: [], opened: [], navigated: [], focused: 0 };
    const client = { url: `${B}/admin/calendario`, focus() { calls.focused++; return Promise.resolve(client); }, navigate(u) { calls.navigated.push(u); return Promise.resolve(client); } };
    const self = { addEventListener: (name, fn) => { handlers[name] = fn; }, skipWaiting() {}, registration: { showNotification: (title, options) => { calls.shown.push({ title, ...options }); return Promise.resolve(); } },
      clients: { claim() {}, matchAll: () => Promise.resolve(self.__clients), openWindow: (u) => { calls.opened.push(u); return Promise.resolve(); } }, __clients: [client] };
    const nav = { setAppBadge: (n) => { calls.badge.push(n); return Promise.resolve(); }, clearAppBadge: () => { calls.badge.push('cleared'); return Promise.resolve(); } };
    new Function('self', 'navigator', 'caches', 'fetch', 'URL', swText)(self, nav, {}, () => {}, URL);
    const fire = async (name, event) => { let p; handlers[name]({ ...event, waitUntil: (x) => { p = x; } }); await p; };
    await fire('push', { data: { json: () => ({ title: 'Nuova richiesta di soggiorno', body: '10/02 → 12/02/2027 · 2 ospiti', url: '/admin/richieste/abc', tag: 'r-abc', badge: 3 }) } });
    const n = calls.shown[0] || {};
    check(n.title === 'Nuova richiesta di soggiorno' && n.tag === 'r-abc' && n.renotify === true && n.icon.includes('icon-192.png') && n.badge.includes('badge-96.png') && n.data.url === '/admin/richieste/abc', `service worker: notification with title, body, icon, badge, tag, renotify, got ${JSON.stringify(n)}`);
    check(calls.badge[0] === 3, 'service worker: sets the number on the app icon');
    await fire('push', { data: { json: () => ({ title: 'x', badge: 0 }) } });
    check(calls.badge[1] === 'cleared', 'service worker: clears the number when nothing is to read');
    await fire('push', { data: { json: () => { throw new Error('not json'); } } });
    check(calls.shown.length === 3 && calls.shown[2].title === 'Gestione', 'service worker: a malformed push still shows something (browsers require it)');
    await fire('notificationclick', { notification: { close() {}, data: { url: '/admin/richieste/abc' } } });
    check(calls.focused === 1 && calls.navigated[0] === '/admin/richieste/abc' && calls.opened.length === 0, 'tap on a notification: the open app is focused and taken to the request');
    self.__clients = [];
    await fire('notificationclick', { notification: { close() {}, data: { url: '/admin/richieste/abc' } } });
    check(calls.opened[0] === '/admin/richieste/abc', 'tap on a notification with the app closed: it opens on the request');
  }

  // --- 3. install banner ---
  const android = await browser.newContext({ ...devices['Pixel 7'] });
  const ap = await android.newPage();
  ap.on('pageerror', (e) => fail(`JS error (Android): ${e.message}`));
  await login(ap);
  check(!(await ap.isVisible('#install-banner')), 'Android: no banner until the browser says the app can be installed');
  const offer = () => ap.evaluate(() => { const e = new Event('beforeinstallprompt', { cancelable: true }); e.prompt = () => { window.__prompted = true; }; window.dispatchEvent(e); });
  await offer();
  check(await ap.isVisible('#install-banner') && await ap.isVisible('[data-install-go]') && !(await ap.isVisible('[data-install="ios"]')), 'Android: banner with "Installa" after login');
  const box = await ap.locator('#install-banner').boundingBox();
  check(box && box.y + box.height > devices['Pixel 7'].viewport.height - 40, 'banner sits at the bottom of the screen');
  await audit(ap, 'Android install banner');
  if (SHOTS) await ap.screenshot({ path: path.join(SHOTS, 'pwa-install-android.png') });
  await ap.click('[data-install-go]');
  check(await ap.evaluate(() => window.__prompted === true) && !(await ap.isVisible('#install-banner')), 'Android: "Installa" opens the browser prompt');
  await ap.reload(); await offer();
  await ap.click('[data-install="android"] [data-install-later]');
  const until = await ap.evaluate(() => parseInt(localStorage.getItem('ara_install_later'), 10));
  check(Math.abs(until - Date.now() - 14 * 86400000) < 60000, '"Non ora" hides the banner for 14 days on that device');
  await ap.reload(); await offer();
  check(!(await ap.isVisible('#install-banner')), 'Android: the banner stays hidden after "Non ora"');

  const iphone = await browser.newContext({ ...devices['iPhone 14'] });
  const ip = await iphone.newPage();
  await login(ip);
  check(await ip.isVisible('#install-banner') && (await ip.locator('[data-install="ios"] li').count()) === 3 && !(await ip.isVisible('[data-install-go]')), 'iPhone: banner with the three Safari steps');
  await audit(ip, 'iPhone install banner');
  if (SHOTS) await ip.screenshot({ path: path.join(SHOTS, 'pwa-install-iphone.png') });
  await ip.goto(`${B}/admin/account`);
  // Playwright's iPhone is Chromium underneath; a real iPhone outside the installed app has no PushManager
  await ip.waitForSelector('[data-push-state][data-state]');
  check((await ip.getAttribute('[data-push-state]', 'data-state')) === 'ios-install' && (await ip.textContent('[data-push-state]')).includes('solo nell’app installata') && !(await ip.isVisible('.card [data-push-on]')), 'iPhone outside the installed app: the account page says to install first');

  // --- 4. subscribe with a stubbed PushManager (headless browsers have no push service) ---
  const mine = phone('pixel-gestore');
  const stub = ({ sub, standalone }) => {
    const fakeSub = () => ({ endpoint: sub.endpoint, toJSON: () => ({ endpoint: sub.endpoint, keys: { p256dh: sub.p256dh, auth: sub.auth } }), unsubscribe: () => { localStorage.removeItem('stub_sub'); return Promise.resolve(true); } });
    PushManager.prototype.getSubscription = () => Promise.resolve(localStorage.getItem('stub_sub') ? fakeSub() : null);
    PushManager.prototype.subscribe = (options) => { window.__options = options; localStorage.setItem('stub_sub', '1'); localStorage.setItem('stub_key_length', String(options.applicationServerKey.length)); return Promise.resolve(fakeSub()); };
    Notification.requestPermission = () => Promise.resolve('granted');
    Object.defineProperty(Notification, 'permission', { get: () => 'granted' });
    navigator.setAppBadge = (n) => { localStorage.setItem('stub_badge', String(n)); return Promise.resolve(); };
    navigator.clearAppBadge = () => { localStorage.setItem('stub_badge', 'cleared'); return Promise.resolve(); };
    if (standalone) { const real = window.matchMedia.bind(window); window.matchMedia = (q) => (q.includes('display-mode: standalone') ? { matches: true, addEventListener() {}, removeEventListener() {} } : real(q)); }
  };
  const app = await browser.newContext({ ...devices['Pixel 7'] });
  await app.addInitScript(stub, { sub: mine.sub, standalone: true });
  const pp = await app.newPage();
  pp.on('pageerror', (e) => fail(`JS error (app): ${e.message}`));
  await login(pp);
  check(await pp.isVisible('#notify-banner') && !(await pp.isVisible('#install-banner')), 'installed app: invitation to turn on notifications (permission already granted, device not subscribed); no install banner');
  check((await pp.evaluate(() => localStorage.getItem('stub_badge'))) === 'cleared', 'badge: cleared when nothing is to read');
  await audit(pp, 'notification invite');
  if (SHOTS) await pp.screenshot({ path: path.join(SHOTS, 'pwa-notify-invite.png') });
  await pp.goto(`${B}/admin/account`);
  check((await pp.getAttribute('[data-push-state]', 'data-state')) === 'off' && await pp.isVisible('.card [data-push-on]') && !(await pp.isVisible('#notify-banner')), 'account page: "off", with the button to turn on');
  await Promise.all([pp.waitForEvent('load'), pp.click('.card [data-push-on]')]);
  await pp.waitForSelector('[data-push-state][data-state="on"]');
  check((await pp.evaluate(() => localStorage.getItem('stub_key_length'))) === '65', 'subscribe: the site passes its VAPID public key (65 bytes) to the browser');
  check(await pp.isVisible('[data-this-device]') && (await pp.textContent('#notifiche .rows')).includes('Android · Chrome'), 'account page: the device is listed and marked as this one');
  check(await pp.isVisible('.card [data-push-off]') && !(await pp.isVisible('.card [data-push-on]')), 'account page: "on", with the button to turn off');
  await pp.goto(`${B}/admin`);
  check(!(await pp.isVisible('#notify-banner')), 'installed app: no invitation once subscribed');
  const stored = JSON.parse(fs.readFileSync(path.join(server.storage, 'data', 'notifiche.json'), 'utf8'));
  check(stored.devices.length === 1 && stored.devices[0].role === 'manager' && /^[\w-]{43}$/.test(stored.vapid.private), 'server: device and VAPID keys kept in storage/data/notifiche.json');

  // the agency subscribes a second phone, plus one that will be refused and one that is gone
  const theirs = phone('iphone-agenzia');
  const refused = phone('refused', 'refuse');
  const gone = phone('gone', 'gone');
  const sup = await browser.newContext();
  const sp = await sup.newPage();
  await login(sp, 'agenzia', 'studio-di-prova-2026');
  const token = await sp.getAttribute('body', 'data-token');
  const api = (ctx, tok, form) => ctx.request.post(`${B}/admin/notifiche`, { form: { _token: tok, ...form } });
  for (const d of [theirs, refused, gone]) check((await api(sup, token, { azione: 'iscrivi', ...d.sub })).status() === 200, `subscribe ${d.name}`);
  const evil = await api(sup, token, { azione: 'iscrivi', endpoint: 'https://evil.example/push/x', p256dh: theirs.sub.p256dh, auth: theirs.sub.auth });
  check(evil.status() === 422 && (await evil.json()).ok === false, 'subscribe: only push-service hosts are accepted as endpoints');
  check((await api(sup, token, { azione: 'iscrivi', endpoint: 'http://fcm.googleapis.com/x', p256dh: theirs.sub.p256dh, auth: theirs.sub.auth })).status() === 422, 'subscribe: https only');
  check((await api(sup, token, { azione: 'iscrivi', endpoint: `${PUSH}/push/short`, p256dh: 'abc', auth: 'abc' })).status() === 422, 'subscribe: keys of the wrong size are refused');
  check((await api(anon, token, { azione: 'iscrivi', ...theirs.sub })).status() !== 200, 'subscribe: not without login');

  // --- 5. triggers: a contact message, then a stay request ---
  const pub = await browser.newPage();
  await pub.goto(`${B}/it/contatti`);
  await pub.selectOption('#subject', { index: 1 }); await pub.fill('#name', 'Carla Rossi'); await pub.fill('#email', 'carla@example.test');
  await pub.fill('#message', 'Buongiorno, avete un posto per le biciclette?'); await pub.check('#privacy');
  await pub.click('#form button[type=submit]');
  await pub.goto(`${B}/it/prenota?passo=dati&arrivo=${day(60)}&partenza=${day(62)}&ospiti=2`);
  await pub.fill('#first_name', 'Anna'); await pub.fill('#last_name', 'Prova'); await pub.fill('#email', 'anna@example.test'); await pub.fill('#phone', '+39 000 111222'); await pub.fill('#country', 'Italia'); await pub.check('#privacy');
  await pub.click('form.form > button[type=submit]');
  check(new URL(pub.url()).searchParams.get('passo') === 'fatto', 'the guest reaches "request received" as before');
  await new Promise((r) => setTimeout(r, 1500)); // the pushes leave after the page
  const got = received(mine);
  check(got.length === 2, `both accounts' devices get each notification: manager phone got ${got.length}`);
  check(received(theirs).length === 2, `agency phone got ${received(theirs).length}`);
  if (got.length === 2) {
    check(got[0].title === 'Nuovo messaggio dal sito' && got[0].badge === 1 && /^\/admin\/richieste\/[a-f0-9]{16}$/.test(got[0].url), `message: title, badge 1 and the page to open, got ${JSON.stringify(got[0])}`);
    check(got[1].title === 'Nuova richiesta di soggiorno' && got[1].badge === 2 && got[1].body.includes('2 ospiti') && got[1].tag.startsWith('r-'), `request: title, dates, badge 2, got ${JSON.stringify(got[1])}`);
    check(!/Anna|Prova|Carla|example\.test|000 111222|biciclette/.test(JSON.stringify(got)), 'payload: no names, contacts or message text');
  }
  const after = JSON.parse(fs.readFileSync(path.join(server.storage, 'data', 'notifiche.json'), 'utf8'));
  check(!after.devices.some((d) => d.endpoint.includes('/gone/')) && after.devices.length === 3, 'a subscription that answers 410 is removed automatically');
  check(after.last.delivered === 2 && after.last.total === 3, `last notification: delivered to 2 of 3, got ${after.last.delivered} of ${after.last.total}`);

  // --- 6. account page: diagnostics, test button, badge ---
  await pp.goto(`${B}/admin/account`);
  check((await pp.evaluate(() => localStorage.getItem('stub_badge'))) === '2', 'badge: every admin page sets the number of requests to read');
  check((await pp.textContent('#notifiche')).includes('Nuova richiesta di soggiorno') && (await pp.textContent('#notifiche')).includes('consegnata a 2 di 3 dispositivi'), 'account page: last notification from the site, delivered to N of M');
  await pp.click('button:has-text("Invia una notifica di prova")');
  check((await pp.textContent('.alert')).includes('1 di 1'), 'test notification: goes to this account’s devices');
  check(received(mine).length === 3 && received(mine)[2].title === 'Notifica di prova' && received(theirs).length === 2, 'test notification: delivered, and not to the other account');
  check((await pp.textContent('#notifiche')).includes('consegnata a 2 di 3 dispositivi'), 'the test does not replace "last notification from the site"');
  await sp.goto(`${B}/admin/account`);
  const diag = await sp.textContent('#notifiche');
  check(diag.includes('Ultima notifica non consegnata') && diag.includes('403') && diag.includes('the VAPID key does not match'), 'diagnostics: the push service’s reply for the device that failed');
  await audit(sp, 'account page with a failed device');
  if (SHOTS) await sp.screenshot({ path: path.join(SHOTS, 'pwa-account.png'), fullPage: true });
  await sp.click('li:has-text("non consegnata") button:has-text("Togli")');
  check((await sp.locator('#notifiche .rows li').count()) === 1, '"Togli" removes a device');
  const managerToken = await pp.getAttribute('body', 'data-token');
  check((await api(app, managerToken, { azione: 'rimuovi', id: after.devices.find((d) => d.endpoint.includes('iphone-agenzia')).id })).ok() && JSON.parse(fs.readFileSync(path.join(server.storage, 'data', 'notifiche.json'), 'utf8')).devices.length === 2, 'an account cannot remove another account’s device');
  // limits
  let last = null;
  for (let i = 0; i < 10; i++) last = await api(sup, token, { azione: 'iscrivi', ...phone('extra-' + i).sub });
  check(last.status() === 422 && (await last.json()).error.includes('10 dispositivi'), 'at most 10 devices per account');
  // turn off from the phone
  await pp.goto(`${B}/admin/account`);
  await Promise.all([pp.waitForEvent('load'), pp.click('.card [data-push-off]')]);
  await pp.waitForSelector('[data-push-state][data-state="off"]');
  check(!JSON.parse(fs.readFileSync(path.join(server.storage, 'data', 'notifiche.json'), 'utf8')).devices.some((d) => d.role === 'manager'), 'turning off removes the device from the server');
  // blocked
  const blocked = await browser.newContext({ storageState: await app.storageState() });
  await blocked.addInitScript(() => { Object.defineProperty(Notification, 'permission', { get: () => 'denied' }); });
  const bp = await blocked.newPage();
  await bp.goto(`${B}/admin/account`);
  await bp.waitForSelector('[data-push-state][data-state="blocked"]');
  check((await bp.textContent('[data-push-state]')).includes('Bloccate') && !(await bp.isVisible('.card [data-push-on]')), 'account page: "blocked" explains what to do');

  for (const theme of ['light', 'dark']) {
    for (const width of [320, 390, 1366]) {
      const c = await browser.newContext({ viewport: { width, height: 800 }, colorScheme: theme, storageState: await sup.storageState() });
      const p = await c.newPage();
      await p.goto(`${B}/admin/account`);
      await p.waitForSelector('[data-push-state][data-state]');
      await audit(p, `account page @${width} ${theme}`);
      await c.close();
    }
  }

  await browser.close(); server.stop(); fake.kill();
  const expected = /Push not delivered: 403/;
  for (const line of server.phpProblems().filter((l) => !expected.test(l))) fail('PHP log: ' + line);
  check(server.log().split('\n').some((l) => expected.test(l)), 'a refused push is written to the PHP error log');
  console.log(failures.length ? `\n${failures.length} problem(s)` : '\nAll owner-app checks passed');
  process.exit(failures.length ? 1 : 0);
})();
