// Every recorded clip, in recording order (order matters: later clips change demo data,
// e.g. "stages" moves YFHL4 to Issued and duplicates it). Output: public/clips/<name>.mp4
//
//   node record/scenes.mjs            -> reset DB, sign in, record everything
//   node record/scenes.mjs dashboard  -> record only the named clips (no DB reset)
import { openBrowser, closeBrowser, scene, move, click, hover, scrollTo, wait } from './lib.mjs';
import { signInAll } from './auth.mjs';
import { videoEnv } from '../tools/app.mjs';
import { spawnSync } from 'node:child_process';

const HERO = '/sales/bookings/4'; // YFHL4: two passengers, PKR supplier, round trip, part paid

/** Runs a step but never lets a missing element kill the take; logs it instead. */
async function attempt(label, fn) {
  try { await fn(); } catch (e) { console.warn(`  ! skipped "${label}": ${String(e.message).split('\n')[0]}`); }
}
async function confirmDialogIfAny(page) {
  const dlg = page.locator('dialog[open] button.primary-button, dialog[open] button.danger-button, dialog[open] button[type=submit]').first();
  if (await dlg.isVisible().catch(() => false)) await click(page, dlg, { after: 400 });
}
async function settleNav(page, ms = 2200) {
  await page.waitForLoadState('networkidle').catch(() => {});
  await wait(page, ms);
}
/** Clicks a sidebar / page link by href ending; uses the cursor when visible, else a plain click. */
async function navTo(page, hrefEnd, ms = 2200) {
  const link = page.locator(`a[href$="${hrefEnd}"]`).first();
  const box = await link.boundingBox().catch(() => null);
  if (box && box.y > 0 && box.y < 1040) await click(page, link, { noWait: true });
  else await page.evaluate((h) => document.querySelector(`a[href$="${h}"]`)?.click(), hrefEnd);
  await settleNav(page, ms);
}

export const CLIPS = {
  login: () => scene('login', null, '/login', async (p) => {
    await wait(p, 2600);
    await move(p, 'input[name=email]', 900);
    // Values appear without typing; both fields are blurred by the recording CSS.
    await p.evaluate(([e, pw]) => {
      const f = document.getElementById('login-form');
      f.querySelector('[name=email]').value = e; f.querySelector('[name=email]').classList.add('yf-blur');
      f.querySelector('[name=password]').value = pw; f.querySelector('[name=password]').classList.add('yf-blur');
    }, ['demo.owner@example.test', videoEnv().ADMIN_PASSWORD]);
    await wait(p, 500);
    await attempt('click', () => click(p, '#login-button', { noWait: true }));
    await p.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 20000 }).catch(() => console.warn('  ! login did not redirect'));
    await settleNav(p, 3000);
  }, { settle: 600 }),

  dashboard: () => scene('dashboard', 'agent', '/', async (p) => {
    await wait(p, 1600);
    await attempt('hover', () => hover(p, '.topbar >> text=Bookings today', 900, 500));
    await attempt('hover', () => hover(p, '.topbar >> text=Flights in 1', 700, 500));
    await attempt('hover', () => hover(p, '.topbar >> text=Overdue payments', 700, 600));
    await attempt('hover', () => hover(p, 'button.bell', 900, 600));
    await attempt('hover', () => hover(p, 'text=Target', 1000, 900));
    await scrollTo(p, 760, 2200);
    await attempt('hover', () => hover(p, "text=Today's Booking", 900, 1800));
    await scrollTo(p, 0, 1800);
    await wait(p, 800);
  }),

  'booking-form': () => scene('booking-form', 'creator', `${HERO}/edit`, async (p) => {
    await wait(p, 1200);
    await attempt('hover', () => hover(p, 'text=Money box', 1000, 900));
    for (const y of [420, 900, 1400, 1900, 2500, 3200]) { await scrollTo(p, y, 1500); await wait(p, 700); }
    await attempt('segments', () => hover(p, 'text=Airline Segments', 900, 1200));
    await wait(p, 600);
  }),

  'booking-detail': () => scene('booking-detail', 'creator', HERO, async (p) => {
    await wait(p, 1200);
    await attempt('hover', () => hover(p, 'text=Jeddah', 900, 400).catch(() => {}));
    await attempt('click', () => click(p, '#tab-tab-passengers', { after: 1600 }));
    await attempt('click', () => click(p, '#tab-tab-overview', { after: 1400 }));
    await attempt('hover', () => hover(p, 'text=Airline Segments', 900, 1200));
  }),

  payments: () => scene('payments', 'creator', HERO, async (p) => {
    await wait(p, 600);
    await attempt('click', () => click(p, '#tab-tab-payments', { after: 2800 }));
    await attempt('resend', () => hover(p, 'button:has-text("Resend receipt")', 900, 900));
    await attempt('hover', () => hover(p, 'a:has-text("Send payment request")', 1000, 1400));
    await attempt('hover', () => hover(p, 'a:has-text("Add payment")', 700, 900));
  }),

  documents: () => scene('documents', 'creator', HERO, async (p) => {
    await wait(p, 600);
    await attempt('click', () => click(p, '#tab-tab-documents', { after: 2400 }));
    await scrollTo(p, '#tab-documents', 1400).catch(() => {});
    await attempt('cards', async () => { const cards = p.locator('.doc-card'); for (let i = 0; i < Math.min(4, await cards.count()); i++) await hover(p, cards.nth(i), 650, 450); });
    await wait(p, 800);
  }),

  'currency-booking': () => scene('currency-booking', 'creator', HERO, async (p) => {
    await wait(p, 900);
    await attempt('hover', () => hover(p, 'text=Supplier cost', 1000, 2600));
  }),

  stages: () => scene('stages', 'creator', HERO, async (p) => {
    await wait(p, 900);
    await attempt('click', () => click(p, '#tab-tab-customer', { after: 2000 }));
    await attempt('click', () => click(p, 'button:has-text("Move to Issued")', { noWait: true }));
    await wait(p, 500); await confirmDialogIfAny(p);
    await settleNav(p, 3000);
    await attempt('click', () => click(p, 'button:has-text("Duplicate file")', { noWait: true }));
    await wait(p, 500); await confirmDialogIfAny(p);
    await settleNav(p, 3200);
  }),

  reminders: () => scene('reminders', 'leader', '/sales/bookings?list=reminder', async (p) => {
    await wait(p, 1200);
    await attempt('hover', () => hover(p, 'aside >> text=Flight reminder', 1000, 800).catch(() => {}));
    await attempt('row', () => hover(p, 'tbody tr >> nth=0', 900, 900));
    await attempt('click', () => click(p, 'button.bell', { after: 3200 }));
    await attempt('item', () => hover(p, '#popover-notifications a >> nth=0', 800, 1200));
  }),

  inquiries: () => scene('inquiries', 'leader', '/sales/inquiries', async (p) => {
    await wait(p, 1400);
    await attempt('assign', () => hover(p, 'a.secondary-button:has-text("Assign")', 1000, 900));
    await attempt('mine', () => hover(p, 'text=In progress >> nth=0', 800, 700));
    await navTo(p, '/sales/followups', 2200);
    await attempt('overdue', () => click(p, 'main >> text=Overdue >> nth=0', { after: 2200 }));
    await attempt('done', () => hover(p, 'main >> text=Completed >> nth=0', 800, 900));
  }),

  drafts: () => scene('drafts', 'creator', '/sales/drafts', async (p) => {
    await wait(p, 1600);
    await attempt('chip', () => hover(p, 'tbody tr >> nth=1', 900, 900));
    await attempt('open', () => click(p, 'tbody tr a >> nth=0', { noWait: true }));
    await settleNav(p, 2600);
  }),

  performance: () => scene('performance', 'creator', '/sales/performance', async (p) => {
    await wait(p, 1800);
    await attempt('hover', () => hover(p, 'tbody tr >> nth=0', 900, 700));
    await scrollTo(p, 560, 1600);
    await attempt('click', () => click(p, 'label.choice-pill:has-text("6 months")', { after: 2100 }));
    await attempt('click', () => click(p, 'label.choice-pill:has-text("Year")', { after: 2100 }));
    await attempt('click', () => click(p, 'label.choice-pill:has-text("Month")', { after: 1500 }));
  }),

  'performance-agent': () => scene('performance-agent', 'agent', '/sales/performance', async (p) => {
    await wait(p, 1500);
    await attempt('hover', () => hover(p, 'text=You see your own numbers only', 1000, 1600));
    await attempt('hover', () => hover(p, 'tbody tr >> nth=0', 800, 1200));
  }),

  roles: () => scene('roles', 'creator', '/people/roles/4/edit', async (p) => {
    await wait(p, 1500);
    await scrollTo(p, 260, 1200);
    const cells = p.locator('tbody label.perm-cell:not(.is-disabled)');
    for (const i of [6, 7, 13]) await attempt('switch ' + i, () => click(p, cells.nth(i), { ms: 700, after: 700 }));
    await attempt('scope', () => hover(p, 'tbody select >> nth=1', 800, 1000));
    await scrollTo(p, 900, 1800);
    await wait(p, 600);
  }),

  users: () => scene('users', 'creator', '/people/users', async (p) => {
    await wait(p, 1600);
    await attempt('online', () => hover(p, 'main >> text=Online >> nth=0', 900, 1400));
  }),

  attendance: () => scene('attendance', 'creator', '/people/attendance', async (p) => {
    await wait(p, 1600);
    await attempt('late', () => hover(p, 'td >> text=Late >> nth=2', 900, 900));
    await navTo(p, '/people/leaves', 2600);
    await attempt('ring', () => hover(p, 'main >> text=Planned left >> nth=0', 900, 1200));
  }),

  penalties: () => scene('penalties', 'creator', '/people/penalties', async (p) => {
    await wait(p, 1600);
    await attempt('row', () => hover(p, 'tbody tr >> nth=1', 900, 900));
    await attempt('rules', () => click(p, 'a:has-text("Rules")', { noWait: true }));
    await settleNav(p, 2200);
  }),

  'salary-slip': () => scene('salary-slip', 'creator', '/people/salaries/1', async (p) => {
    await wait(p, 3200);
    await attempt('reached', () => hover(p, 'text=profit >> nth=0', 900, 900));
    await scrollTo(p, 500, 1800);
    await wait(p, 1200);
  }),

  'my-salary': () => scene('my-salary', 'agent', '/people/my-salary', async (p) => {
    await wait(p, 1600);
    await attempt('hover', () => hover(p, 'tbody tr >> nth=0', 900, 900));
    await attempt('open', () => click(p, 'a:has-text("Open") >> nth=0', { noWait: true }));
    await settleNav(p, 3000);
  }),

  rates: () => scene('rates', 'creator', '/finance/rates', async (p) => {
    await wait(p, 2000);
    await attempt('hover', () => hover(p, 'main >> text=0.0028 >> nth=0', 900, 1300));
  }),

  ledger: () => scene('ledger', 'creator', '/finance/ledger', async (p) => {
    await wait(p, 2000);
    await attempt('click', () => click(p, 'a:has-text("Demo Skyline Consolidators")', { noWait: true }));
    await settleNav(p, 2400);
    for (const t of ['Print', 'PDF', 'Excel']) await attempt(t, () => hover(p, `main a:has-text("${t}") >> nth=0`, 600, 500));
    await scrollTo(p, 400, 1500);
  }),

  recon: () => scene('recon', 'creator', '/finance/reconciliation', async (p) => {
    await wait(p, 1800);
    await scrollTo(p, 380, 1400);
    await attempt('confirm', () => click(p, 'button:has-text("Confirm match") >> nth=0', { noWait: true }));
    await settleNav(p, 3000);
    await attempt('unmatched', () => hover(p, 'main >> text=Unknown transfer >> nth=0', 900, 900));
  }),

  audit: () => scene('audit', 'creator', '/admin/audit', async (p) => {
    await wait(p, 1500);
    await attempt('diff', () => click(p, 'summary:has-text("fields changed") >> nth=0', { after: 1800 }));
    await attempt('archive', () => click(p, 'a:has-text("Archive") >> nth=0', { noWait: true }));
    await settleNav(p, 2000);
  }),

  settings: () => scene('settings', 'creator', '/admin/settings', async (p) => {
    await wait(p, 1200);
    await attempt('bookings', () => click(p, 'main a:has-text("Bookings") >> nth=0', { after: 1500 }));
    await attempt('payroll', () => click(p, 'main a:has-text("Payroll") >> nth=0', { after: 1500 }));
    await navTo(p, '/admin/lookups', 1600);
    await attempt('sources', () => click(p, '[id^="tab-list-payment_source"]', { after: 1800 }));
  }),

  empty: () => scene('empty', 'creator', '/notifications', async (p) => { await wait(p, 2600); }, { cursor: false }),
  notfound: () => scene('notfound', 'creator', '/where-to-next', async (p) => { await wait(p, 3200); }, { cursor: false }),
};

const wanted = process.argv.slice(2);
if (!wanted.length) {
  console.log('Resetting the video database...');
  if (spawnSync(process.execPath, ['tools/reset-db.mjs'], { stdio: 'inherit' }).status !== 0) process.exit(1);
  await signInAll();
}
await openBrowser();
const failed = [];
for (const name of wanted.length ? wanted : Object.keys(CLIPS)) {
  if (!CLIPS[name]) { console.error('Unknown clip', name); continue; }
  try { await CLIPS[name](); } catch (e) { failed.push(name); console.error('✗', name, e.message.split('\n')[0]); }
}
await closeBrowser();
if (failed.length) { console.error('Failed clips:', failed.join(', ')); process.exit(1); }
