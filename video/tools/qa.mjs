// QA evidence: ffprobe report, frames every 2 s and at every scene start/end, contact sheets.
// Usage: node tools/qa.mjs [out/YourFlightHub_Promo_Main.mp4] [main|highlights|vertical]
import { readFileSync, writeFileSync, mkdirSync, rmSync, readdirSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
import path from 'node:path';
import { buildCut } from '../src/timeline.js';

const require = createRequire(import.meta.url);
const ffmpeg = require('ffmpeg-static');
const ffprobe = require('ffprobe-static').path;
const root = path.resolve(path.dirname(new URL(import.meta.url).pathname.replace(/^\/(\w:)/, '$1')), '..');
const file = path.resolve(root, process.argv[2] || 'out/YourFlightHub_Promo_Main.mp4');
const cut = process.argv[3] || 'main';
const name = path.basename(file, '.mp4');
const data = JSON.parse(readFileSync(path.join(root, 'scenes.json'), 'utf8'));
const dir = path.join(root, 'qa', name);
rmSync(dir, { recursive: true, force: true });
mkdirSync(path.join(dir, 'frames'), { recursive: true });

const probe = execFileSync(ffprobe, ['-v', 'error', '-show_entries', 'format=duration,size,bit_rate:stream=codec_type,codec_name,profile,width,height,pix_fmt,r_frame_rate,avg_frame_rate', '-of', 'default=nw=1', file]).toString();
writeFileSync(path.join(dir, 'ffprobe.txt'), probe);
console.log(probe);
const duration = Number(/duration=([\d.]+)/.exec(probe)[1]);

const times = new Set();
for (let t = 0; t < duration; t += 2) times.add(Math.round(t * 10) / 10);
for (const { scene, start, frames } of buildCut(data, cut)) {
  times.add(Math.round(((start + 6) / data.fps) * 10) / 10);
  times.add(Math.round(((start + frames - 6) / data.fps) * 10) / 10);
  void scene;
}
const list = [...times].filter((t) => t < duration).sort((a, b) => a - b);
for (const t of list) {
  execFileSync(ffmpeg, ['-v', 'error', '-y', '-ss', String(t), '-i', file, '-frames:v', '1', path.join(dir, 'frames', `t${String(t.toFixed(1)).padStart(6, '0')}.png`)]);
}
// Contact sheets of 12 frames each, labelled with their time.
const frames = readdirSync(path.join(dir, 'frames')).sort();
for (let i = 0; i < frames.length; i += 12) {
  const group = frames.slice(i, i + 12);
  const inputs = group.flatMap((f) => ['-i', path.join(dir, 'frames', f)]);
  const portrait = /Vertical/.test(name);
  const w = portrait ? 300 : 640;
  const labels = group.map((f, k) => `[${k}]scale=${w}:-1,drawtext=fontfile='C\\:/Windows/Fonts/arial.ttf':text='${f.slice(1, -4)}s':x=8:y=8:fontsize=26:fontcolor=red:box=1:boxcolor=white@0.7[v${k}]`).join(';');
  const pads = group.map((_, k) => `[v${k}]`).join('');
  const cols = portrait ? 6 : 4;
  const layout = group.map((_, k) => `${k % cols === 0 ? '0' : Array.from({ length: k % cols }, () => 'w0').join('+')}_${Math.floor(k / cols) === 0 ? '0' : Array.from({ length: Math.floor(k / cols) }, () => 'h0').join('+')}`).join('|');
  const filter = group.length > 1 ? `${labels};${pads}xstack=inputs=${group.length}:layout=${layout}:fill=white` : `${labels};[v0]null`;
  execFileSync(ffmpeg, ['-v', 'error', '-y', ...inputs, '-filter_complex', filter, path.join(dir, `sheet-${String(i / 12 + 1).padStart(2, '0')}.png`)]);
}
writeFileSync(path.join(dir, 'frames.txt'), frames.join('\n'));
console.log(`${frames.length} frames, ${Math.ceil(frames.length / 12)} sheets in ${path.relative(root, dir)}`);
