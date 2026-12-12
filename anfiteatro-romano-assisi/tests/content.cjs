// Images and site-texts editors: the upload pipeline (re-encoding, EXIF rotation, refusals), where photos appear,
// gallery order, descriptions, point of interest, restore and delete, the site icon; every sentence of the site
// editable with placeholders protected, the preview that follows the typing; roles (the owner only reaches the
// photos of the apartment), history, CSRF, and axe-core in light and dark at 320 / 390 / 1366 px.
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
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

(async () => {
  const fx = fs.mkdtempSync(path.join(os.tmpdir(), 'ara-img-'));
  execFileSync('php', [path.join(__dirname, 'make-images.php'), fx]);
  const server = await startServer(8171, { ADMIN_SETUP_TOKEN: T1, SUPERADMIN_SETUP_TOKEN: T2 });
  const B = server.base;
  const browser = await chromium.launch();
  const { ctx: sctx, page: sp } = await account(browser, B, 'super', T2, 'agenzia', PW_S);
  const { ctx: mctx, page: mp } = await account(browser, B, 'setup', T1, 'gestore', PW_M);
  const anon = await browser.newContext({ viewport: { width: 1366, height: 900 }, reducedMotion: 'reduce' });
  const pub = await anon.newPage();
  const html = async (url) => (await anon.request.get(B + url)).text();
  const flash = async (page) => (await page.locator('main > .alert').first().textContent().catch(() => '')) || '';
  const media = () => (fs.existsSync(server.media) ? fs.readdirSync(server.media) : []);

  // ---------- roles ----------
  for (const url of ['/admin/immagini', '/admin/testi', '/admin/immagini/camera']) {
    check((await mctx.request.get(B + url)).status() === 404, `owner must get 404 on ${url}`);
  }
  check((await mctx.request.get(B + '/admin/alloggio/foto')).status() === 200, 'owner: photos of the apartment must open');
  check((await anon.request.get(B + '/admin/immagini', { maxRedirects: 0 })).status() === 303, 'images: no access without login');
  await mp.goto(B + '/admin/alloggio/foto');
  check(await mp.locator('#posti select').count() === 1, 'owner page: only the apartment hero can be chosen');
  check(await mp.locator('#icona').count() === 0, 'owner page: no site icon');
  check((await mp.textContent('nav.side')).includes('Foto dell’appartamento'), 'owner: the menu shows the photos page');

  // ---------- upload: refusals ----------
  const upload = async (page, home, file, alt = ['Foto di prova', 'Test photo'], gallery = true) => {
    await page.goto(B + home);
    await page.setInputFiles('#up-file', path.join(fx, file));
    await page.fill('#up-alt-it', alt[0]); await page.fill('#up-alt-en', alt[1]);
    if (!gallery) await page.uncheck('#carica input[name=galleria]');
    await page.click('#carica button[type=submit]');
    await page.waitForSelector('h1');
  };
  const refusals = { 'script.jpg': 'non è una foto', 'iphone.heic': 'HEIC', 'small.jpg': 'troppo piccola', 'enormous.png': 'troppi pixel' };
  for (const [file, expected] of Object.entries(refusals)) {
    // The file field accepts images only in the browser's picker; the server must refuse on its own.
    await upload(sp, '/admin/immagini', file);
    const text = await flash(sp);
    check(text.includes(expected), `upload ${file}: expected a refusal with "${expected}", got "${text.slice(0, 90)}"`);
  }
  check(media().filter((f) => !f.startsWith('.')).length === 0, 'refused uploads must leave no file behind');
  if (SHOTS) await sp.screenshot({ path: path.join(SHOTS, 'images-refusal.png') });
  // No description: refused by the server too (the form's "required" is only a courtesy).
  const token = await sp.getAttribute('body', 'data-token');
  const bare = await sctx.request.post(B + '/admin/immagini', { multipart: { _token: token, azione: 'carica', 'alt[it]': '', 'alt[en]': '',
    foto: { name: 'large.jpg', mimeType: 'image/jpeg', buffer: fs.readFileSync(path.join(fx, 'large.jpg')) } } });
  check((await bare.text()).includes('Scrivi la descrizione'), 'upload without description must be refused');
  check((await sctx.request.post(B + '/admin/immagini', { multipart: { _token: 'wrong', azione: 'carica' } })).status() === 403, 'upload with a wrong token must be 403');

  // ---------- upload: a good photo ----------
  await upload(sp, '/admin/immagini', 'large.jpg', ['Cortile di prova con muro in pietra', 'Test courtyard with a stone wall']);
  check((await flash(sp)).includes('Foto caricata'), 'upload: a valid photo must be accepted');
  const id1 = sp.url().split('/').pop();
  check(/^f-[a-f0-9]{8}$/.test(id1), `upload: should land on the new photo page, got ${sp.url()}`);
  let files = media().filter((f) => f.startsWith(id1));
  check(files.length === 4 && ['-720.jpg', '-720.webp', '-1440.jpg', '-1440.webp'].every((s) => files.some((f) => f.endsWith(s))), `upload: four files expected, found ${files.join(', ')}`);
  check(fs.existsSync(path.join(server.media, '.htaccess')), 'media folder must get its .htaccess');
  const size = (f) => fs.statSync(path.join(server.media, f)).size;
  check(files.every((f) => size(f) < (f.includes('-720') ? 220000 : 650000)), 'upload: files must respect the weight caps');
  const served = await anon.request.get(`${B}/assets/media/${files.find((f) => f.endsWith('-1440.webp'))}`);
  check(served.status() === 200 && served.headers()['content-type'] === 'image/webp', 'uploaded photo must be served');
  await audit(sp, 'photo page');
  if (SHOTS) await sp.screenshot({ path: path.join(SHOTS, 'images-photo.png'), fullPage: true });
  check((await html('/it/appartamento')).includes('Cortile di prova con muro in pietra'), 'upload: the new photo joins the public gallery');
  check((await html('/en/apartment')).includes('Test courtyard with a stone wall'), 'upload: English description on the English page');

  // EXIF rotation, hidden program, transparent PNG
  await upload(sp, '/admin/immagini', 'sideways.jpg', ['Foto verticale di prova', 'Upright test photo'], false);
  const id2 = sp.url().split('/').pop();
  const dims = await sp.locator('.media-full').evaluate((img) => [Number(img.getAttribute('width')), Number(img.getAttribute('height'))]);
  check(dims[0] === 1200 && dims[1] === 1600, `EXIF: a sideways phone photo must be stored upright, got ${dims.join('×')}`);
  await upload(sp, '/admin/immagini', 'polyglot.jpg', ['Foto con sorpresa', 'Photo with a surprise'], false);
  const id3 = sp.url().split('/').pop();
  check(media().filter((f) => f.startsWith(id3)).every((f) => !fs.readFileSync(path.join(server.media, f)).includes('<?php')), 'a program hidden in a photo must not survive the re-encoding');
  check(media().every((f) => /^(\.htaccess|[a-z0-9-]+\.(jpg|webp|png))$/.test(f)), 'media folder: only pictures with names chosen by the site');
  await upload(sp, '/admin/immagini', 'alpha.png', ['Disegno di prova', 'Test drawing'], false);
  check((await flash(sp)).includes('Foto caricata'), 'upload: PNG accepted');
  const id4 = sp.url().split('/').pop();

  // ---------- description, credit, point of interest ----------
  await sp.goto(`${B}/admin/immagini/${id1}`);
  await sp.fill('#alt-it', 'Cortile di prova, descrizione corretta');
  await sp.fill('#credito', 'Studio Esempio');
  await sp.locator('#fx').fill('20'); await sp.locator('#fy').fill('80');
  check((await sp.locator('.crop--wide img').getAttribute('class')) === 'fx-20 fy-80', 'point of interest: the previews must follow the sliders');
  await sp.click('section[aria-labelledby=desc-title] button[type=submit]');
  let page1 = await html('/it/appartamento');
  check(page1.includes('Cortile di prova, descrizione corretta') && page1.includes('Foto di Studio Esempio'), 'description and credit must reach the public gallery');
  check(/class="fx-20 fy-80"/.test(page1), 'point of interest must reach the public page as classes');
  check(!/style="/.test(page1), 'public page must stay free of inline styles');
  await pub.goto(B + '/it/appartamento');
  const position = await pub.locator(`img[src*="${id1}"]`).first().evaluate((img) => getComputedStyle(img).objectPosition);
  check(position === '20% 80%', `point of interest: computed object-position should be 20% 80%, got ${position}`);

  // ---------- where photos appear ----------
  await sp.goto(B + '/admin/immagini');
  await audit(sp, 'images page');
  if (SHOTS) await sp.screenshot({ path: path.join(SHOTS, 'images.png'), fullPage: true });
  await sp.selectOption('#posto-home-hero', id1);
  await sp.selectOption('#posto-social', id1);
  await sp.click('#posti button[type=submit]');
  const home = await html('/it/');
  check(new RegExp(`cover__media[^]*?${id1}`).test(home.slice(0, home.indexOf('</section>'))) || home.includes(`/assets/media/${id1}`), 'home hero must show the chosen photo');
  check(new RegExp(`og:image" content="[^"]*/assets/media/${id1}[^"]*-1440\\.jpg`).test(home), 'social image must follow the choice');
  check(!(await html('/it/quartiere')).includes('assets/media/' + id2), 'a photo placed nowhere must not appear');
  // In use: cannot be deleted.
  await sp.goto(`${B}/admin/immagini/${id1}`);
  await sp.click('button[value=elimina]');
  check((await flash(sp)).includes('in uso'), 'a photo in use must not be deleted');
  // An id that does not exist is refused, nothing changes.
  await sctx.request.post(B + '/admin/immagini', { form: { _token: token, azione: 'posti', 'posto[home.hero]': 'non-esiste' } });
  check((await html('/it/')).includes(`/assets/media/${id1}`), 'an unknown photo id must not change the place');

  // ---------- gallery ----------
  const galleryOrder = async () => { const h = await html('/it/appartamento'); return [...h.matchAll(/data-caption="([^"]*)"/g)].map((m) => m[1]); };
  const before = await galleryOrder();
  check(before.length === 18 && before[17].startsWith('Cortile di prova'), `gallery: 17 original photos plus the new one at the end, found ${before.length}`);
  await sp.goto(B + '/admin/immagini');
  for (let i = 0; i < 2; i++) await sp.click(`#galleria li:has(input[value="${id1}"]) button[value=up]`);
  let order = await galleryOrder();
  check(order[15].startsWith('Cortile di prova'), 'gallery: "move up" twice must move the photo two places');
  await sp.click('#galleria li:nth-child(1) button[value=remove]');
  order = await galleryOrder();
  check(order.length === 17 && order[0] === before[1], 'gallery: removing the first photo');
  await sp.selectOption('#gal-add', id2);
  await sp.click('#galleria .inline-form button');
  check((await galleryOrder()).pop() === 'Foto verticale di prova', 'gallery: adding a photo puts it at the end');
  check((await html('/it/')).includes(before[1]), 'home shows the first photos of the gallery');

  // ---------- owner: apartment hero and own uploads ----------
  await mp.goto(B + '/admin/alloggio/foto');
  await mp.selectOption('#posto-unit-hero', 'soggiorno');
  await mp.click('#posti button[type=submit]');
  check(/page-hero__media[^]{0,400}soggiorno-1440/.test(await html('/it/appartamento')), 'owner: the apartment hero must change');
  const mtoken = await mp.getAttribute('body', 'data-token');
  await mctx.request.post(B + '/admin/alloggio/foto', { form: { _token: mtoken, azione: 'posti', 'posto[home.hero]': 'camera' } });
  check((await html('/it/')).includes(`/assets/media/${id1}`), 'owner must not be able to change the places reserved to the agency');
  check((await mctx.request.post(B + '/admin/alloggio/foto', { form: { _token: mtoken, azione: 'icona-originale' } })).status() === 404, 'owner must not touch the icon');
  await mp.goto(`${B}/admin/alloggio/foto/${id2}`);
  check(await mp.locator('#credito').count() === 0, 'owner: no credit field');
  await mctx.request.post(`${B}/admin/alloggio/foto/${id1}`, { form: { _token: mtoken, azione: 'descrivi', 'alt[it]': 'Cortile di prova, descrizione corretta', 'alt[en]': 'Test courtyard with a stone wall', credito: 'Altro', fx: '20', fy: '80' } });
  check((await html('/it/appartamento')).includes('Foto di Studio Esempio'), 'owner: saving a description must keep the agency’s credit');
  await audit(mp, 'owner photo page');

  // ---------- replace and restore a shipped photo ----------
  await sp.goto(B + '/admin/immagini/bagno');
  await sp.setInputFiles('#new-file', path.join(fx, 'other.jpg'));
  await sp.click('section[aria-labelledby=file-title] button[type=submit]');
  check((await flash(sp)).includes('sostituita'), 'replace: accepted');
  check(/assets\/media\/bagno-[a-f0-9]{6}-720/.test(await html('/it/')), 'replace: the menu strip must show the new file under a new name');
  check(fs.existsSync(path.join(__dirname, '..', 'public/assets/img/photos/bagno-1440.jpg')), 'replace: the shipped file must stay on disk');
  await sp.click('button[value=ripristina]');
  check(/assets\/img\/photos\/bagno-720/.test(await html('/it/')), 'restore: the original photo must be back');
  check(await sp.locator('button[value=ripristina]').count() === 0 && await sp.locator('button[value=elimina]').count() === 0, 'an untouched original offers neither restore nor delete');
  await sp.goto(`${B}/admin/immagini/${id3}`);
  await sp.click('button[value=elimina]');
  check((await flash(sp)).includes('eliminata') && (await sctx.request.get(`${B}/admin/immagini/${id3}`)).status() === 404, 'delete: an unused uploaded photo goes away');
  check(media().some((f) => f.startsWith(id3)), 'delete: files stay on disk (an older version may point to them)');

  // ---------- icon ----------
  await sp.goto(B + '/admin/immagini');
  await sp.setInputFiles('#icon-file', path.join(fx, 'tiny-icon.png'));
  await sp.click('button[value=icona]');
  check((await flash(sp)).includes('troppo piccola'), 'icon: too small must be refused');
  await sp.setInputFiles('#icon-file', path.join(fx, 'alpha.png'));
  await sp.click('button[value=icona]');
  check((await flash(sp)).includes('Icona aggiornata'), 'icon: accepted');
  const iconHome = await html('/it/');
  const icon = (iconHome.match(/rel="icon" href="([^"]+-32\.png)"/) || [])[1];
  check(icon && (await anon.request.get(B + icon)).headers()['content-type'] === 'image/png', 'icon: the public page must link the new PNG icon');
  const manifest = await (await anon.request.get(B + '/admin/manifest.webmanifest')).json();
  check(manifest.icons.some((i) => /assets\/media\/icona-[a-f0-9]+-512\.png/.test(i.src)) && manifest.icons.some((i) => i.purpose === 'maskable' && i.src.includes('maskable')), 'icon: the owner app must use it too');
  for (const i of manifest.icons) check((await anon.request.get(B + i.src.split('?')[0])).status() === 200, `icon: ${i.src} must exist`);
  await sp.click('button[value=icona-originale]');
  check((await html('/it/')).includes('favicon.svg'), 'icon: back to the original');

  // ---------- history ----------
  await sp.goto(B + '/admin/cronologia');
  const versions = await sp.locator('tbody tr').count();
  check(versions >= 10, `history: every image save must be a version, found ${versions}`);

  // ---------- texts ----------
  await sp.goto(B + '/admin/testi');
  await audit(sp, 'texts page');
  check(await sp.locator('.tabs--pages a').count() >= 15, 'texts: every group of sentences is listed');
  const total = async (lang) => { let n = 0; for (const g of ['home', 'unit', 'amenities', 'area', 'info', 'contact', 'booking', 'pay', 'privacy', 'nav', 'footer', 'common', 'form', 'errors', 'meta', 'mail', 'dates', 'languages']) {
    await sp.goto(`${B}/admin/testi?pagina=${g}&lingua=${lang}`); n += await sp.locator('[data-text]').count(); } return n; };
  const countIt = await total('it');
  check(countIt === await total('en') && countIt > 350, `texts: every sentence of both languages must be editable, found ${countIt}`);

  await sp.goto(B + '/admin/testi?pagina=home&lingua=it');
  const frame = sp.frameLocator('[data-preview]');
  await frame.locator('h1').waitFor();
  const field = sp.locator('#t-home-intro-title');
  const originalTitle = await field.inputValue();
  await field.focus();
  await sp.waitForFunction(() => document.querySelector('[data-preview-status]').textContent.includes('Evidenziata'));
  const outlined = await sp.locator('[data-preview]').evaluate((f) => [...f.contentDocument.querySelectorAll('*')].filter((e) => e.style.outlineStyle === 'solid').map((e) => e.textContent.trim()));
  check(outlined.length === 1 && outlined[0] === originalTitle, `preview: the sentence being edited must be highlighted in the page, got ${JSON.stringify(outlined)}`);
  await field.fill('Una casa di pietra, di prova');
  check((await frame.locator('body').textContent()).includes('Una casa di pietra, di prova'), 'preview: the page in the frame must follow the typing');
  check(!(await html('/it/')).includes('Una casa di pietra, di prova'), 'preview: nothing reaches the site before saving');
  if (SHOTS) await sp.screenshot({ path: path.join(SHOTS, 'texts-preview.png') });
  await sp.click('.savebar button[type=submit]:not([name])');
  check((await flash(sp)).includes('Testi salvati'), 'texts: save');
  check((await html('/it/')).includes('Una casa di pietra, di prova'), 'texts: the new sentence must be on the Italian page');
  check(!(await html('/en/')).includes('Una casa di pietra'), 'texts: the English page must not change');
  check((await sp.locator('.original').first().textContent()).includes(originalTitle), 'texts: the original is shown next to a changed sentence');
  check((await sp.locator('.tabs--pages a[aria-current] .count').textContent()).startsWith('1'), 'texts: the page tab counts the changes');
  await audit(sp, 'texts page with a change');
  if (SHOTS) await sp.screenshot({ path: path.join(SHOTS, 'texts.png'), fullPage: true });

  // A sentence with a link inside: highlighted, and its marker is protected.
  const p1 = sp.locator('#t-home-intro-p1');
  await p1.focus();
  await sp.waitForFunction(() => /Evidenziata|non si vede/.test(document.querySelector('[data-preview-status]').textContent));
  check((await sp.textContent('[data-preview-status]')).includes('Evidenziata'), 'preview: a sentence with links inside must still be found');
  await p1.fill('Testo senza i link');
  await sp.click('.savebar button[type=submit]:not([name])');
  check((await sp.locator('.field-error').textContent()).includes('|apartment]'), 'texts: removing a link marker must be refused, naming it');
  check(await p1.inputValue() === 'Testo senza i link', 'texts: a refused text stays in the field to be corrected');
  check(!(await html('/it/')).includes('Testo senza i link'), 'texts: a refused save changes nothing');
  await audit(sp, 'texts page with an error');
  // Placeholders, markup, unknown keys.
  const tk = await sp.getAttribute('body', 'data-token');
  const post = (pagina, lingua, form) => sctx.request.post(`${B}/admin/testi?pagina=${pagina}&lingua=${lingua}`, { form: { _token: tk, ...form } });
  check((await post('dates', 'it', { 't[dates.format]': ':d :m' })).status() === 422, 'texts: dropping a placeholder must be refused');
  check((await post('home', 'it', { 't[home.kicker]': '<b>ciao</b>' })).status() === 422, 'texts: markup must be refused');
  await post('home', 'it', { 't[nav.home]': 'Intrusa', 't[home.nonexistent]': 'x' });
  check(!(await html('/it/')).includes('Intrusa'), 'texts: keys outside the page being edited are ignored');
  check((await post('home', 'xx', { 't[home.kicker]': 'Lingua sbagliata' })).ok() && !(await html('/en/')).includes('Lingua sbagliata'), 'texts: an unknown language falls back to the default, never a third file');
  await post('home', 'it', { 't[home.kicker]': '  ' });
  // Plural pair and list items are separate fields; English edit; e-mail text.
  await post('home', 'en', { 't[home.marquee.0]': 'Teststone' });
  check((await html('/en/')).includes('Teststone') && !(await html('/it/')).includes('Teststone'), 'texts: one word of a list can change, in one language');
  await post('meta', 'it', { 't[meta.home.title]': 'Titolo di prova per Google' });
  check(/<title>Titolo di prova per Google/.test(await html('/it/')), 'texts: the title for Google must change');
  await sp.goto(B + '/admin/testi?pagina=meta&lingua=it');
  check(await sp.locator('[data-preview]').count() === 0 && (await sp.textContent('#fam-google')).includes('Per Google'), 'texts: Google sentences are their own family, without preview');
  // E-mails use the same sentences: an edit must reach the message the guest receives.
  await sp.goto(B + '/admin/testi?pagina=mail&lingua=it');
  check(await sp.locator('[data-text]').count() > 20, 'texts: the e-mail sentences are editable');
  await post('contact', 'it', { 't[contact.sent_title]': 'Messaggio ricevuto, prova' });
  await pub.goto(B + '/it/contatti');
  await pub.selectOption('#subject', 'house'); await pub.fill('#name', 'Prova Testi'); await pub.fill('#email', 'prova@example.com');
  await pub.fill('#message', 'Messaggio di prova per i testi.'); await pub.check('#privacy');
  await pub.click('form.form button[type=submit]');
  check((await pub.textContent('main')).includes('Messaggio ricevuto, prova'), 'texts: an edited sentence shows after sending the contact form (and e-mails still leave)');
  await post('contact', 'it', { 't[contact.sent_title]': '' });
  // Emptying a field goes back to the original; so do the two restore buttons.
  await post('meta', 'it', { 't[meta.home.title]': '' });
  check(!/Titolo di prova per Google/.test(await html('/it/')), 'texts: an emptied field returns to the original');
  await sp.goto(B + '/admin/testi?pagina=home&lingua=it');
  await sp.click('.original button');
  check(!(await html('/it/')).includes('Una casa di pietra, di prova') && (await html('/it/')).includes(originalTitle), 'texts: "restore" on one sentence');
  await post('home', 'it', { 't[home.intro_title]': 'Ancora una prova', 't[home.gallery_title]': 'Galleria di prova' });
  await sp.goto(B + '/admin/testi?pagina=home&lingua=it');
  await sp.click('.savebar button[name=ripristina]');
  const restored = await html('/it/');
  check(!restored.includes('Ancora una prova') && !restored.includes('Galleria di prova'), 'texts: "restore all" on the page');
  check((await html('/en/')).includes('Teststone'), 'texts: restoring one language leaves the other alone');
  check((await post('home', 'it', { ripristina: 'nav' })).ok(), 'texts: a restore aimed at another page is ignored');
  // History: one click back.
  await post('home', 'it', { 't[home.intro_title]': 'Versione da annullare' });
  await sp.goto(B + '/admin/cronologia');
  await sp.click('tbody tr:nth-child(2) button');
  check(!(await html('/it/')).includes('Versione da annullare'), 'history: restoring the previous version undoes a text change');
  check((await html('/it/')).includes(`/assets/media/${id1}`), 'history: images saved before are still there');

  // ---------- every page, both themes, three widths ----------
  for (const theme of ['light', 'dark']) {
    for (const width of [320, 390, 1366]) {
      const c = await browser.newContext({ viewport: { width, height: 800 }, colorScheme: theme, storageState: await sctx.storageState() });
      const p = await c.newPage();
      for (const url of ['/admin/immagini', `/admin/immagini/${id1}`, '/admin/immagini/camera', '/admin/testi?pagina=home&lingua=en', '/admin/testi?pagina=mail&lingua=it']) {
        await p.goto(B + url);
        await audit(p, `${url} ${theme} ${width}`);
      }
      if (SHOTS && width === 390 && theme === 'dark') await p.goto(B + '/admin/immagini'), await p.screenshot({ path: path.join(SHOTS, 'images-phone-dark.png'), fullPage: true });
      await c.close();
    }
  }
  for (const width of [320, 1366]) {
    await pub.setViewportSize({ width, height: 800 });
    for (const url of ['/it/', '/it/appartamento', '/en/apartment']) { await pub.goto(B + url); await audit(pub, `public ${url} ${width}`); }
  }
  check((await anon.request.get(B + '/it/')).headers()['x-frame-options'] === 'SAMEORIGIN', 'public pages: frames from the same site only');
  check((await sctx.request.get(B + '/admin/testi')).headers()['x-frame-options'] === 'DENY', 'admin pages: never in a frame');

  await browser.close();
  server.stop();
  fs.rmSync(fx, { recursive: true, force: true });
  for (const line of server.phpProblems()) fail('PHP log: ' + line);
  console.log(failures.length ? `\n${failures.length} problem(s)` : '\nAll content checks passed');
  process.exit(failures.length ? 1 : 0);
})();
