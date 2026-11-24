// Hidden login step: signs each demo role in once and saves the session (never recorded).
import { chromium } from 'playwright';
import path from 'node:path';
import { mkdirSync } from 'node:fs';
import { videoEnv, BASE_URL, videoRoot } from '../tools/app.mjs';

export const ROLES = {
  creator: 'demo.owner@example.test',
  manager: 'demo.manager@example.test',
  leader: 'demo.leader@example.test',
  agent: 'demo.agent1@example.test',
};

export const stateFile = (role) => path.join(videoRoot, '.cache', 'auth', `${role}.json`);

export async function signInAll(roles = Object.keys(ROLES)) {
  mkdirSync(path.join(videoRoot, '.cache', 'auth'), { recursive: true });
  const password = videoEnv().ADMIN_PASSWORD;
  const browser = await chromium.launch();
  for (const role of roles) {
    const ctx = await browser.newContext({ viewport: { width: 1920, height: 1080 } });
    const page = await ctx.newPage();
    await page.goto(`${BASE_URL}/login`);
    await page.fill('input[name=email]', ROLES[role]);
    await page.fill('input[name=password]', password);
    await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 30000 }), page.click('#login-button')]);
    await ctx.storageState({ path: stateFile(role) });
    console.log('signed in', role, page.url());
    await ctx.close();
  }
  await browser.close();
}

if (process.argv[1] && process.argv[1].endsWith('auth.mjs')) {
  await signInAll(process.argv.slice(2).length ? process.argv.slice(2) : undefined);
}
