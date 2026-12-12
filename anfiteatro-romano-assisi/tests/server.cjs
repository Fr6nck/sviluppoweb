// Starts the site on a free local port with an empty, temporary storage folder,
// so tests never touch real data. Returns { base, stop, log }.
const { spawn } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');

module.exports = async function startServer(port, extraEnv = {}) {
  const root = path.join(__dirname, '..');
  const storage = fs.mkdtempSync(path.join(os.tmpdir(), 'ara-test-'));
  const base = `http://127.0.0.1:${port}`;
  // A server left over from a crashed run would answer with old data: refuse to share the port.
  if (await fetch(base + '/robots.txt').then(() => true, () => false)) {
    throw new Error(`port ${port} is already in use: stop the old test server first`);
  }
  let log = '';
  // Uploads: the limits a real host would be given in its panel or by public/.user.ini.
  const php = spawn('php', ['-d', 'upload_max_filesize=16M', '-d', 'post_max_size=18M', '-S', `127.0.0.1:${port}`, '-t', path.join(root, 'public'), path.join(root, 'tools', 'router.php')], {
    env: { ...process.env, APP_STORAGE: storage, APP_MEDIA: path.join(storage, 'media'), APP_URL: base, APP_NOINDEX: '1', ...extraEnv },
  });
  php.stderr.on('data', (d) => { log += d; });
  process.on('exit', () => php.kill()); // also when a test throws
  for (let i = 0; i < 50; i++) {
    try { await fetch(base + '/robots.txt'); break; } catch { await new Promise((r) => setTimeout(r, 100)); }
  }
  return { base, storage, media: path.join(storage, 'media'), stop: () => php.kill(), log: () => log, phpProblems: () => log.split('\n').filter((l) => /warning|notice|deprecated|fatal|error/i.test(l)) };
};
