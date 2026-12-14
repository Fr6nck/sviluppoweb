// Every raster and icon version of the client's logo, from one source: public/assets/img/brand/mark.svg
// (the emblem) and the self-hosted EB Garamond (the name).   node tools/build-brand.cjs
// A development tool (it draws with the test browser); the files it writes are committed, the server never runs it.
//   img/favicon.svg                 browser tab
//   img/app/icon-192, icon-512      owner app (home screen)
//   img/app/icon-maskable-512       same, emblem inside the safe zone Android may crop to
//   img/app/apple-touch-180         iPhone home screen (opaque square: iOS rounds it itself)
//   img/app/badge-96                one colour on transparent, for the Android status bar
//   img/email-logo.png              e-mail header (e-mail clients do not show SVG), shown at 44 px
//   img/brand/logo-*.png, mark-*.png  the logo and the emblem alone, in the three colours, for any other use
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');

const pub = path.join(__dirname, '..', 'public', 'assets');
const img = path.join(pub, 'img');
const BRICK = '#9c3f2a', CREAM = '#f1f2e6', INK = '#3a1b13';
const mark = fs.readFileSync(path.join(img, 'brand', 'mark.svg'), 'utf8').trim();
const inner = mark.replace(/^<svg[^>]*>/, '').replace(/<\/svg>\s*$/, '');
const font = fs.readFileSync(path.join(pub, 'fonts', 'eb-garamond-latin-400-normal.woff2')).toString('base64');

// The emblem is 64 x 86: `share` is its height as a part of the square it sits in.
const square = (size, share, bg, fg) => {
  const h = size * share, w = h * 64 / 86;
  return `<svg xmlns="http://www.w3.org/2000/svg" width="${size}" height="${size}" viewBox="0 0 ${size} ${size}">`
    + (bg ? `<rect width="${size}" height="${size}" fill="${bg}"/>` : '')
    + `<svg x="${(size - w) / 2}" y="${(size - h) / 2}" width="${w}" height="${h}" viewBox="0 0 64 86" color="${fg}">${inner}</svg></svg>`;
};
const lockup = (fg) => `<div style="display:inline-flex;align-items:center;gap:44px;padding:40px;color:${fg};font:400 150px/.9 Logo">`
  + `<svg style="height:300px;width:auto;display:block" viewBox="0 0 64 86">${inner}</svg><div style="padding-top:.08em;white-space:nowrap">Assisi Anfiteatro<br>Romano</div></div>`;

(async () => {
  fs.writeFileSync(path.join(img, 'favicon.svg'), square(64, 0.8, BRICK, CREAM).replace(/ width="64" height="64"/, '') + '\n');
  const browser = await chromium.launch();
  const page = await browser.newPage({ deviceScaleFactor: 1 });
  const shoot = async (file, html, clip) => {
    await page.setContent(`<style>@font-face{font-family:Logo;src:url(data:font/woff2;base64,${font})}html,body{margin:0;background:transparent}</style><div id="x" style="display:inline-block;line-height:0">${html}</div>`);
    await page.evaluate(() => document.fonts.ready);
    await page.locator('#x').screenshot({ path: path.join(img, file), omitBackground: true });
    console.log('·', file);
  };
  await shoot('app/icon-192.png', square(192, 0.66, BRICK, CREAM));
  await shoot('app/icon-512.png', square(512, 0.66, BRICK, CREAM));
  await shoot('app/icon-maskable-512.png', square(512, 0.5, BRICK, CREAM));
  await shoot('app/apple-touch-180.png', square(180, 0.66, BRICK, CREAM));
  await shoot('app/badge-96.png', square(96, 0.96, null, '#ffffff'));
  await shoot('email-logo.png', square(176, 0.7, BRICK, CREAM));
  for (const [name, colour] of [['brick', BRICK], ['dark', INK], ['cream', CREAM]]) {
    await shoot(`brand/logo-${name}.png`, lockup(colour));
    await shoot(`brand/mark-${name}.png`, square(512, 0.9, null, colour));
  }
  await browser.close();
})();
