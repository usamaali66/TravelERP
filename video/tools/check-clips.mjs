// Measures every recorded clip (public/clips/durations.json, read by the edit) and checks that each
// scene's clip windows fit inside the recordings. Fails if a clip is missing.
import { readFileSync, writeFileSync, existsSync, readdirSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
import path from 'node:path';
const require = createRequire(import.meta.url);
const ffprobe = require('ffprobe-static').path;
const root = path.resolve(path.dirname(new URL(import.meta.url).pathname.replace(/^\/(\w:)/, '$1')), '..');
const data = JSON.parse(readFileSync(path.join(root, 'scenes.json'), 'utf8'));
const dir = path.join(root, 'public', 'clips');
const info = {};
for (const f of existsSync(dir) ? readdirSync(dir).filter((f) => f.endsWith('.mp4')) : []) {
  const s = Number(execFileSync(ffprobe, ['-v', 'error', '-show_entries', 'format=duration', '-of', 'default=nw=1:nk=1', path.join(dir, f)]).toString().trim());
  info['clips/' + f] = { seconds: s };
}
writeFileSync(path.join(dir, 'durations.json'), JSON.stringify(info, null, 2));
let missing = 0;
for (const sc of data.scenes) {
  if (!sc.clips) continue;
  const fixed = sc.clips.reduce((n, c) => n + (c.duration || 0), 0);
  const flex = sc.clips.filter((c) => !c.duration).length;
  for (const c of sc.clips) {
    if (!info[c.src]) { console.error(`MISSING ${c.src} (scene ${sc.id})`); missing++; continue; }
    const need = c.from + (c.duration || (sc.duration - fixed) / Math.max(1, flex));
    const have = info[c.src].seconds;
    console.log(`${sc.id.padEnd(15)} ${c.src.padEnd(30)} need ${need.toFixed(1)}s  have ${have.toFixed(1)}s ${need > have + 0.05 ? '  <- short, last frame held' : ''}`);
  }
}
if (missing) process.exit(1);
