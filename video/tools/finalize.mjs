// Final encode: H.264 High, yuv420p (TV range), 30 fps, no audio track, faststart.
// Usage: node tools/finalize.mjs <raw.mp4> <final.mp4>
import { execFileSync } from 'node:child_process';
import { rmSync } from 'node:fs';
import { createRequire } from 'node:module';
const require = createRequire(import.meta.url);
const [input, output] = process.argv.slice(2);
execFileSync(require('ffmpeg-static'), ['-v', 'error', '-y', '-i', input, '-map', '0:v:0', '-an',
  '-vf', 'scale=in_range=pc:out_range=tv,format=yuv420p', '-c:v', 'libx264', '-profile:v', 'high', '-preset', 'medium', '-crf', '17',
  '-r', '30', '-color_range', 'tv', '-movflags', '+faststart', output], { stdio: 'inherit' });
rmSync(input, { force: true });
console.log('Finalized', output);
