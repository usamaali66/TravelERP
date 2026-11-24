// Recording helpers: high-quality CDP screencast capture, a smooth fake cursor with click ripples,
// privacy blur for customer and contact details, eased scrolling, and clean recording CSS.
import { chromium } from 'playwright';
import { spawn } from 'node:child_process';
import { mkdirSync, rmSync, writeFileSync, existsSync } from 'node:fs';
import path from 'node:path';
import { createRequire } from 'node:module';
import { BASE_URL, videoRoot } from '../tools/app.mjs';
import { stateFile } from './auth.mjs';

const require = createRequire(import.meta.url);
export const FFMPEG = require('ffmpeg-static');
export const FPS = 30;
export const VIEW = { width: 1920, height: 1080 };
// Capture scale: frames are captured at 1.5x (2880x1620) so zooms in the edit stay crisp.
export const SCALE = Number(process.env.CAPTURE_SCALE || 1.25);

/* ---------- Injected into every page while recording (never part of the app) ---------- */
const RECORDING_CSS = `
  html, body { scrollbar-width: none !important; }
  ::-webkit-scrollbar { display: none !important; width: 0 !important; height: 0 !important; }
  .skip-link, a[href="#main"].skip, .skip-to-content { display: none !important; }
  /* Keep the visible row-action buttons on one line so rows stay compact on camera (see REPORT). */
  .c-row-actions { flex-wrap: nowrap !important; }
  /* Privacy: blurred text keeps the layout but hides the value. */
  .yf-blur, .yf-blur * { color: transparent !important; text-shadow: 0 0 9px rgba(15,31,61,.75) !important; }
  .yf-blur-box { filter: blur(10px) !important; }
  input.yf-blur, textarea.yf-blur { color: transparent !important; text-shadow: 0 0 9px rgba(15,31,61,.75) !important; }
  #yf-cursor { position: fixed; left: 0; top: 0; width: 30px; height: 30px; margin: -15px 0 0 -15px; border-radius: 50%;
    border: 3px solid #2f6fed; background: rgba(90,180,255,.22); box-shadow: 0 2px 12px rgba(47,111,237,.35), inset 0 0 0 2px rgba(255,255,255,.7);
    z-index: 2147483647; pointer-events: none; transition: transform .14s ease, background .14s ease; will-change: left, top; }
  #yf-cursor::after { content: ''; position: absolute; left: 50%; top: 50%; width: 6px; height: 6px; margin: -3px 0 0 -3px; border-radius: 50%; background: #2f6fed; }
  #yf-cursor.is-down { transform: scale(.78); background: rgba(47,111,237,.35); }
  .yf-ripple { position: fixed; width: 18px; height: 18px; margin: -9px 0 0 -9px; border-radius: 50%; border: 3px solid rgba(47,111,237,.85);
    pointer-events: none; z-index: 2147483646; animation: yf-ripple .65s cubic-bezier(.2,.7,.3,1) forwards; }
  @keyframes yf-ripple { to { transform: scale(4.2); opacity: 0; } }
`;

const RECORDING_JS = `(() => {
  const css = ${JSON.stringify(RECORDING_CSS)};
  const PATTERNS = [
    /[\\w.+-]+@[\\w-]+\\.[\\w.]+/g,
    /\\+\\d{2}[\\d\\s]{7,}\\d/g,
    /\\b(?:(?:Mr|Mrs|Miss|Ms|Dr|Prof)\\s+)?Demo (?:Customer|Lead|Passenger)\\s+[\\w-]+/g,
    /\\bDemo Passenger\\b/g,
  ];
  const SKIP = new Set(['SCRIPT', 'STYLE', 'TEXTAREA', 'INPUT', 'OPTION', 'SELECT', 'TITLE', 'NOSCRIPT']);
  function wrapText(node) {
    const text = node.nodeValue;
    if (!text || text.trim().length < 3) return;
    const ranges = [];
    for (const re of PATTERNS) { re.lastIndex = 0; let m; while ((m = re.exec(text))) ranges.push([m.index, m.index + m[0].length]); }
    if (!ranges.length) return;
    ranges.sort((a, b) => a[0] - b[0]);
    const merged = [];
    for (const r of ranges) { const last = merged[merged.length - 1]; if (last && r[0] <= last[1]) last[1] = Math.max(last[1], r[1]); else merged.push([...r]); }
    const frag = document.createDocumentFragment(); let pos = 0;
    for (const [a, b] of merged) {
      if (a > pos) frag.appendChild(document.createTextNode(text.slice(pos, a)));
      const span = document.createElement('span'); span.className = 'yf-blur'; span.textContent = text.slice(a, b); frag.appendChild(span); pos = b;
    }
    if (pos < text.length) frag.appendChild(document.createTextNode(text.slice(pos)));
    node.parentNode.replaceChild(frag, node);
  }
  function scan(root) {
    if (!root) return;
    if (root.nodeType === 3) { if (root.parentElement && !SKIP.has(root.parentElement.tagName) && !root.parentElement.closest('.yf-blur')) wrapText(root); return; }
    if (root.nodeType !== 1 || SKIP.has(root.tagName) || root.classList.contains('yf-blur')) return;
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    const nodes = []; let n; while ((n = walker.nextNode())) nodes.push(n);
    nodes.forEach((t) => { if (t.parentElement && !SKIP.has(t.parentElement.tagName) && !t.parentElement.closest('.yf-blur')) wrapText(t); });
    root.querySelectorAll && root.querySelectorAll('input, textarea').forEach(blurField);
    root.querySelectorAll && root.querySelectorAll('.doc-thumb img, img[src*="/documents/"], img[src*="photo"], .doc-preview-media').forEach((img) => img.classList.add('yf-blur-box'));
    if (root.tagName === 'INPUT' || root.tagName === 'TEXTAREA') blurField(root);
  }
  function blurField(el) {
    const name = (el.getAttribute('name') || '') + ' ' + (el.getAttribute('type') || '');
    if (/customer_name|first_name|surname|date_of_birth|phone|email|post_code|passport/i.test(name) && !/search|^q$/i.test(el.name)) el.classList.add('yf-blur');
    if (el.value && PATTERNS.some((re) => { re.lastIndex = 0; return re.test(el.value); })) el.classList.add('yf-blur');
  }
  function boot() {
    if (!document.getElementById('yf-rec-style')) { const s = document.createElement('style'); s.id = 'yf-rec-style'; s.textContent = css; document.documentElement.appendChild(s); }
    if (!document.getElementById('yf-cursor')) {
      const c = document.createElement('div'); c.id = 'yf-cursor';
      let pos = null; try { pos = JSON.parse(sessionStorage.getItem('yf-cursor') || 'null'); } catch (e) {}
      pos = pos || { x: 1500, y: 700 };
      c.style.left = pos.x + 'px'; c.style.top = pos.y + 'px';
      if (window.__yfHideCursor) c.style.display = 'none';
      document.documentElement.appendChild(c);
    }
    if (document.body) scan(document.body);
    new MutationObserver((muts) => muts.forEach((m) => {
      m.addedNodes.forEach((n) => scan(n));
      if (m.type === 'characterData' && m.target.parentElement && !m.target.parentElement.closest('.yf-blur')) scan(m.target);
    })).observe(document.documentElement, { childList: true, subtree: true, characterData: true });
  }
  window.__yf = {
    move(x, y) { const c = document.getElementById('yf-cursor'); if (!c) return; c.style.left = x + 'px'; c.style.top = y + 'px'; try { sessionStorage.setItem('yf-cursor', JSON.stringify({ x, y })); } catch (e) {} },
    down(x, y) { const c = document.getElementById('yf-cursor'); c && c.classList.add('is-down'); const r = document.createElement('div'); r.className = 'yf-ripple'; r.style.left = x + 'px'; r.style.top = y + 'px'; document.documentElement.appendChild(r); setTimeout(() => r.remove(), 800); },
    up() { const c = document.getElementById('yf-cursor'); c && c.classList.remove('is-down'); },
    show(v) { const c = document.getElementById('yf-cursor'); if (c) c.style.display = v ? '' : 'none'; },
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();`;

/* ---------- Browser / page ---------- */
let browser;
export async function openBrowser() {
  browser = await chromium.launch({ headless: process.env.HEADED ? false : true, channel: process.env.CHANNEL || 'chrome', args: ['--hide-scrollbars', '--font-render-hinting=none', '--disable-lcd-text'] });
  return browser;
}
export async function closeBrowser() { await browser?.close(); }

export async function newPage(role, { cursor = true } = {}) {
  const ctx = await browser.newContext({
    viewport: VIEW, deviceScaleFactor: SCALE, storageState: role ? stateFile(role) : undefined,
    colorScheme: 'light', reducedMotion: 'no-preference', locale: 'en-GB',
  });
  if (!cursor) await ctx.addInitScript(() => { window.__yfHideCursor = true; });
  await ctx.addInitScript(RECORDING_JS);
  const page = await ctx.newPage();
  page.on('pageerror', (e) => console.warn('  [pageerror]', String(e).slice(0, 200)));
  page.on('console', (m) => m.type() === 'error' && console.warn('  [console.error]', m.text().slice(0, 200)));
  page.__cursor = { x: 1500, y: 700 };
  return page;
}

export async function go(page, url, settle = 2200) {
  await page.goto(BASE_URL + url, { waitUntil: 'networkidle' });
  await page.waitForTimeout(settle);
}

/* ---------- Capture (CDP screencast -> constant 30 fps H.264) ---------- */
export async function startCapture(page, name) {
  const dir = path.join(videoRoot, '.cache', 'frames', name);
  if (existsSync(dir)) rmSync(dir, { recursive: true, force: true });
  mkdirSync(dir, { recursive: true });
  const cdp = await page.context().newCDPSession(page);
  const frames = [];
  let writing = Promise.resolve();
  cdp.on('Page.screencastFrame', (f) => {
    const file = path.join(dir, String(frames.length).padStart(6, '0') + '.jpg');
    frames.push({ file, t: performance.now() / 1000 }); // arrival time: CDP timestamps are not monotonic here
    writing = writing.then(() => writeFileSync(file, Buffer.from(f.data, 'base64')));
    cdp.send('Page.screencastFrameAck', { sessionId: f.sessionId }).catch(() => {});
  });
  await cdp.send('Page.startScreencast', { format: 'jpeg', quality: 92, maxWidth: Math.round(VIEW.width * SCALE), maxHeight: Math.round(VIEW.height * SCALE), everyNthFrame: 1 });
  const started = performance.now() / 1000;
  // Nudge a repaint so the first frame arrives immediately.
  await page.evaluate(() => { document.documentElement.style.outline = '0px solid transparent'; }).catch(() => {});
  return { name, dir, cdp, frames, started, get writing() { return writing; } };
}

export async function stopCapture(cap, page) {
  await page.evaluate(() => { document.documentElement.style.outline = '0px solid rgba(0,0,0,0)'; }).catch(() => {});
  await page.waitForTimeout(150);
  const ended = performance.now() / 1000;
  await cap.cdp.send('Page.stopScreencast').catch(() => {});
  await cap.writing;
  const { frames } = cap;
  if (!frames.length) throw new Error('No frames captured for ' + cap.name);
  // Concat list with real per-frame durations, then resample to a constant 30 fps.
  const lines = [];
  for (let i = 0; i < frames.length; i++) {
    const next = i + 1 < frames.length ? frames[i + 1].t : frames[i].t + Math.min(10, Math.max(0.1, ended - frames[i].t));
    const dur = Math.max(0.001, next - frames[i].t);
    lines.push(`file '${frames[i].file.replace(/\\/g, '/')}'`, `duration ${dur.toFixed(4)}`);
  }
  lines.push(`file '${frames[frames.length - 1].file.replace(/\\/g, '/')}'`);
  const list = path.join(cap.dir, 'list.txt');
  writeFileSync(list, lines.join('\n'));
  const outDir = path.join(videoRoot, 'public', 'clips');
  mkdirSync(outDir, { recursive: true });
  const out = path.join(outDir, cap.name + '.mp4');
  const span = frames[frames.length - 1].t - frames[0].t;
  const deltas = frames.slice(1).map((f, i) => f.t - frames[i].t).sort((a, b) => a - b);
  const pct = (q) => (deltas[Math.floor(deltas.length * q)] * 1000 || 0).toFixed(0);
  console.log('  frame gap ms p25/p50/p75/p90:', pct(0.25), pct(0.5), pct(0.75), pct(0.9));
  console.log(`  captured ${frames.length} frames over ${span.toFixed(1)}s (~${(frames.length / Math.max(span, 0.01)).toFixed(1)} fps when changing)`);
  await ffmpeg(['-y', '-loglevel', 'error', '-f', 'concat', '-safe', '0', '-i', list,
    '-vf', `fps=${FPS},scale=${Math.round(VIEW.width * SCALE)}:${Math.round(VIEW.height * SCALE)}:flags=lanczos,format=yuv420p`,
    '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '15', '-movflags', '+faststart', out]);
  rmSync(cap.dir, { recursive: true, force: true });
  return out;
}

export function ffmpeg(args) {
  return new Promise((resolve, reject) => {
    const p = spawn(FFMPEG, args, { stdio: ['ignore', 'inherit', 'inherit'] });
    p.on('exit', (code) => (code === 0 ? resolve() : reject(new Error('ffmpeg exited ' + code))));
  });
}

/* ---------- Cursor and motion ---------- */
const ease = (t) => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2);
export const wait = (page, ms) => page.waitForTimeout(ms);

async function target(page, to) {
  if (typeof to === 'string') {
    const loc = page.locator(to).first();
    await loc.scrollIntoViewIfNeeded({ timeout: 2500 }).catch(() => {});
    const box = await loc.boundingBox({ timeout: 3000 });
    if (!box) throw new Error('No box for ' + to);
    return { x: box.x + box.width / 2, y: box.y + box.height / 2 };
  }
  if (to && typeof to.boundingBox === 'function') {
    const box = await to.boundingBox({ timeout: 3000 });
    return { x: box.x + box.width / 2, y: box.y + box.height / 2 };
  }
  return to;
}

export async function move(page, to, ms = 900) {
  let dest;
  try { dest = await target(page, to); } catch (e) {
    console.warn('  ! no target', typeof to === 'string' ? to : '(locator)');
    throw e;
  }
  const from = { ...page.__cursor };
  const arc = Math.min(60, Math.hypot(dest.x - from.x, dest.y - from.y) * 0.08);
  // The overlay glides inside the page (smooth at any capture load); real mouse events follow in a few steps for hover effects.
  await page.evaluate(([fx, fy, tx, ty, ms, arc]) => {
    const ease = (t) => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2);
    const t0 = performance.now();
    const step = (now) => {
      const k = ease(Math.min(1, (now - t0) / ms));
      window.__yf && window.__yf.move(fx + (tx - fx) * k, fy + (ty - fy) * k - Math.sin(k * Math.PI) * arc);
      if (now - t0 < ms) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
  }, [from.x, from.y, dest.x, dest.y, ms, arc]).catch(() => {});
  const t0 = Date.now();
  for (const k of [0.35, 0.7, 1]) {
    const e = ease(k);
    const remaining = t0 + ms * k - Date.now();
    if (remaining > 0) await page.waitForTimeout(remaining);
    await page.mouse.move(from.x + (dest.x - from.x) * e, from.y + (dest.y - from.y) * e - Math.sin(e * Math.PI) * arc).catch(() => {});
  }
  page.__cursor = dest;
  return dest;
}

export async function click(page, to, { ms = 850, after = 900, noWait = false } = {}) {
  const p = await move(page, to, ms);
  await page.waitForTimeout(160);
  await page.evaluate(([x, y]) => window.__yf && window.__yf.down(x, y), [p.x, p.y]).catch(() => {});
  await page.mouse.down();
  await page.waitForTimeout(110);
  await page.mouse.up();
  await page.evaluate(() => window.__yf && window.__yf.up()).catch(() => {});
  if (!noWait) await page.waitForTimeout(after);
}

export async function hover(page, to, ms = 900, hold = 700) {
  await move(page, to, ms);
  await page.waitForTimeout(hold);
}

/** Smooth, eased scroll of the window (or a scroll container) to an absolute y or an element. */
export async function scrollTo(page, to, ms = 1800, container = null) {
  await page.evaluate(async ([to, ms, container]) => {
    const el = container ? document.querySelector(container) : document.scrollingElement;
    let y = to;
    if (typeof to === 'string') {
      const t = document.querySelector(to);
      const r = t.getBoundingClientRect();
      y = el.scrollTop + r.top - 110;
    }
    y = Math.max(0, Math.min(y, el.scrollHeight - el.clientHeight));
    const start = el.scrollTop; const t0 = performance.now();
    const ease = (t) => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2);
    await new Promise((res) => {
      const step = (now) => { const k = Math.min(1, (now - t0) / ms); el.scrollTop = start + (y - start) * ease(k); k < 1 ? requestAnimationFrame(step) : res(); };
      requestAnimationFrame(step);
    });
  }, [to, ms, container]);
  await page.waitForTimeout(250);
}

/** Records one scene: opens the page off-camera, then captures `body` into public/clips/<name>.mp4. */
export async function scene(name, role, url, body, { settle = 2200, cursor = true, preload } = {}) {
  console.log(`● ${name}  [${role || 'guest'}] ${url}`);
  const page = await newPage(role, { cursor });
  if (preload) await preload(page);
  await go(page, url, 300);
  const cap = await startCapture(page, name);
  // Re-run the page's enter animations on camera: reload once capture is live.
  await page.reload({ waitUntil: 'networkidle' });
  await page.waitForTimeout(settle);
  await body(page);
  const out = await stopCapture(cap, page);
  await page.context().close();
  console.log('  ->', path.relative(videoRoot, out));
  return out;
}
