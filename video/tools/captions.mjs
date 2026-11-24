// Writes the subtitles (out/YourFlightHub_Promo_Main.srt) and the timed script (script.md, out/script.md)
// from scenes.json, using the same timeline as the render.
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import path from 'node:path';
import { buildCut, timecode } from '../src/timeline.js';
const root = path.resolve(path.dirname(new URL(import.meta.url).pathname.replace(/^\/(\w:)/, '$1')), '..');
const data = JSON.parse(readFileSync(path.join(root, 'scenes.json'), 'utf8'));
const items = buildCut(data, 'main');
const fps = data.fps;
mkdirSync(path.join(root, 'out'), { recursive: true });

// SRT: each scene's voice-over line, split into two cues when long.
const cues = [];
for (const { scene, start, frames } of items) {
  const text = scene.voiceover || scene.headline;
  const words = text.split(' ');
  const parts = text.length > 90 ? [words.slice(0, Math.ceil(words.length / 2)).join(' '), words.slice(Math.ceil(words.length / 2)).join(' ')] : [text];
  const a = start + Math.round(0.3 * fps), b = start + frames - Math.round(0.3 * fps), step = (b - a) / parts.length;
  parts.forEach((p, i) => cues.push([Math.round(a + i * step), Math.round(a + (i + 1) * step) - 2, p]));
}
const srt = cues.map(([a, b, t], i) => `${i + 1}\n${timecode(a, fps, true)} --> ${timecode(b, fps, true)}\n${t}\n`).join('\n');
writeFileSync(path.join(root, 'out', 'YourFlightHub_Promo_Main.srt'), srt);

const chip = (c) => (typeof c === 'string' ? c : c.text);
let md = `# ${data.brand}: promo video script\n\nMain cut, ${timecode(items.at(-1).start + items.at(-1).frames, fps)} at ${fps} fps, 1920x1080. Generated from \`scenes.json\` (edit that file, then \`npm run captions\`).\n\nNo voice-over is recorded; the lines below are ready to record. On-screen text is exactly as shown.\n\n`;
md += '| # | Time | Scene | On-screen text | Voice-over | Recorded footage |\n|---|---|---|---|---|---|\n';
items.forEach(({ scene, start, frames }, i) => {
  const onScreen = [`**${scene.headline}**`, scene.sub, (scene.chips || []).map(chip).join(' · ')].filter(Boolean).join('<br>');
  const footage = scene.clips ? scene.clips.map((c) => `\`${c.src}\``).join(', ') : 'animated (Remotion)';
  md += `| ${i + 1} | ${timecode(start, fps)}–${timecode(start + frames, fps)} | ${scene.step ? scene.step + ': ' : ''}${scene.id} | ${onScreen} | ${scene.voiceover || ''} | ${footage} |\n`;
});
writeFileSync(path.join(root, 'script.md'), md);
writeFileSync(path.join(root, 'out', 'script.md'), md);
console.log(`Wrote ${cues.length} subtitle cues and script.md`);
