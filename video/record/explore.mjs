// Screenshots every storyboard page per role and logs HTTP errors and console errors.
import { chromium } from 'playwright';
import path from 'node:path';
import { BASE_URL, videoRoot } from '../tools/app.mjs';
import { stateFile } from './auth.mjs';

const pages = process.argv.slice(2);
const browser = await chromium.launch();
const out = path.join(videoRoot, '.cache', 'explore');
for (const spec of pages) {
  const [role, url, name] = spec.split('|');
  const ctx = await browser.newContext({ viewport: { width: 1920, height: 1080 }, storageState: stateFile(role) });
  const page = await ctx.newPage();
  const errors = [];
  page.on('console', (m) => m.type() === 'error' && errors.push(m.text()));
  page.on('pageerror', (e) => errors.push(String(e)));
  const res = await page.goto(BASE_URL + url, { waitUntil: 'networkidle' });
  await page.waitForTimeout(2500);
  await page.screenshot({ path: path.join(out, `${name}.png`), fullPage: true });
  console.log(res.status(), role, url, page.url().replace(BASE_URL, ''), errors.length ? 'ERRORS: ' + errors.join(' | ').slice(0, 300) : '');
  await ctx.close();
}
await browser.close();
