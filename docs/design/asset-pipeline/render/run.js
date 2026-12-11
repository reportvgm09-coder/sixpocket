// usage: node run.js <page.html> <outdir>  -- serves this dir over http, loads page, dumps window.__info
const http = require('http'), fs = require('fs'), path = require('path');
const { chromium } = require('playwright');
const root = __dirname;
const types = { '.html': 'text/html', '.js': 'text/javascript', '.png': 'image/png', '.fbx': 'application/octet-stream', '.json': 'application/json' };
const srv = http.createServer((q, s) => {
  const f = path.join(root, decodeURIComponent(q.url.split('?')[0]));
  if (!f.startsWith(root) || !fs.existsSync(f) || fs.statSync(f).isDirectory()) { s.writeHead(404); return s.end(); }
  s.writeHead(200, { 'Content-Type': types[path.extname(f)] || 'application/octet-stream' }); fs.createReadStream(f).pipe(s);
}).listen(0, '127.0.0.1', async () => {
  const port = srv.address().port;
  const b = await chromium.launch({ args: ['--use-angle=swiftshader', '--enable-unsafe-swiftshader'] });
  const p = await b.newPage();
  p.on('pageerror', e => console.log('PAGEERR', e.message));
  p.on('console', m => { if (m.type() === 'error' || m.type() === 'warning') console.log('CONSOLE', m.text().slice(0, 200)); });
  await p.goto(`http://127.0.0.1:${port}/${process.argv[2]}`);
  await p.waitForFunction(() => window.__info, null, { timeout: 120000 });
  const info = await p.evaluate(() => window.__info);
  const out = process.argv[3]; fs.mkdirSync(out, { recursive: true });
  for (const k of Object.keys(info)) {
    if (info[k] && Array.isArray(info[k].frames)) {
      info[k].frames.forEach((d, i) => fs.writeFileSync(path.join(out, `${k}-${i}.png`), Buffer.from(d.split(',')[1], 'base64')));
      info[k].frames = `${info[k].frames.length} frames`; continue;
    }
    if (Array.isArray(info[k]) && typeof info[k][0] === 'string' && info[k][0].startsWith('data:image')) {
      info[k].forEach((d, i) => fs.writeFileSync(path.join(out, `${k}-${i}.png`), Buffer.from(d.split(',')[1], 'base64')));
      info[k] = `${info[k].length} images`;
    }
  }
  console.log(JSON.stringify(info, null, 1).slice(0, 6000));
  await b.close(); srv.close();
});
