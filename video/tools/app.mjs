// Runs the YourFlights app against the isolated video database (video/.env.video overrides).
// Usage: node tools/app.mjs artisan <args...>   |   node tools/app.mjs serve
import { spawn } from 'node:child_process';
import { readFileSync, existsSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
export const projectRoot = path.resolve(here, '..', '..');
export const videoRoot = path.resolve(here, '..');
const PHP = process.env.PHP_BIN || 'D:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php.exe';
export const PORT = 8090;
export const BASE_URL = `http://127.0.0.1:${PORT}`;

export function videoEnv() {
  const file = path.join(videoRoot, '.env.video');
  const env = {};
  if (existsSync(file)) {
    for (const line of readFileSync(file, 'utf8').split(/\r?\n/)) {
      const m = line.match(/^([A-Z0-9_]+)=(.*)$/);
      if (m) env[m[1]] = m[2];
    }
  }
  return env;
}

export function runPhp(args, opts = {}) {
  return spawn(PHP, args, { cwd: projectRoot, env: { ...process.env, ...videoEnv() }, stdio: 'inherit', ...opts });
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  const [cmd, ...rest] = process.argv.slice(2);
  let child;
  if (cmd === 'serve') {
    const router = path.join(projectRoot, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php');
    child = runPhp(['-S', `127.0.0.1:${PORT}`, router], { cwd: path.join(projectRoot, 'public') });
  } else if (cmd === 'artisan') {
    child = runPhp(['artisan', ...rest]);
  } else {
    console.error('Usage: node tools/app.mjs artisan <args> | serve');
    process.exit(1);
  }
  child.on('exit', (code) => process.exit(code ?? 0));
}
