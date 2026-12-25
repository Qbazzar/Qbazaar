import { execFileSync } from 'node:child_process';
import http from 'node:http';

import { signInAdmin } from '../lib/admin';
import { account } from '../lib/accounts';
import { API_URL, WEB_URL } from '../lib/env';
import { expect, scenario, type Actor, type ScenarioContext } from '../lib/scenario';
import { sqlScalar } from '../lib/stack';

/*
 * The staff screens run under a strict script policy, so every script-driven control is used here in a real
 * browser. The scenario itself fails on any policy violation (lib/scenario.ts) and on any uncaught script error.
 */

scenario(
  {
    id: 'F9',
    axis: 'F',
    titleEn: 'Every scripted control of the staff screens works under the script policy',
    titleAr: 'كل أدوات لوحة الإدارة تعمل تحت سياسة السكربتات',
    variants: [{ locale: 'en', device: 'desktop' }],
  },
  async (ctx) => {
    const staff = await ctx.actor('admin', 'admin', { device: 'desktop' });
    // Leaving a half-filled form asks first; a person would accept.
    staff.page.on('dialog', (dialog) => void dialog.accept());

    await ctx.step('Sign in', () => signInAdmin(staff));
    await ctx.step('The policy is enforced and reported: an inline handler added to the page does not run', () => probePolicy(staff, ctx.cspViolations));
    await ctx.step('Dashboard: chart tooltip, donut legend, inbox link, narrow-screen drawer', () => dashboard(staff));
    await ctx.step('A new page: editor, date picker, save, toast and its close button', () => createPageThenDelete(staff));
    await ctx.step('A new help article: the editor works', () => typeInEditor(staff, '/admin/help-articles/create'));
    await ctx.step('A member: tabs, row menu, impersonation in a new tab', () => memberScreen(staff));
    await ctx.step('A category field: the type decides which sections show', () => categoryField(staff));
    await ctx.step('Settings: the provider decides which fields show', () => emailSettings(staff));
    await ctx.step('Support mail: the message frame and the mark-read call', () => supportMail(staff));
    await ctx.step('An unknown address answers 404', async () => {
      const response = await staff.page.goto(`${API_URL}/admin/no-such-page`);
      expect(response?.status()).toBe(404);
      await expect(staff.page.locator('body')).toContainText('404');
    });
    // Last, because the fake clock stays on the browser context.
    await ctx.step('The bell polls a minute later and shows the answer', () => bellPoll(staff, ctx));

    expect(ctx.pageErrors, 'no script may throw').toEqual([]);
  },
);

/** Proves the collector sees a violation, so an empty list at the end means something. */
async function probePolicy(staff: Actor, violations: string[]): Promise<void> {
  expect(violations, 'nothing was blocked before the probe').toEqual([]);
  await staff.page.evaluate(() => document.body.insertAdjacentHTML('afterbegin', '<button id="csp-probe" onclick="window.cspProbe=1">probe</button>'));
  await staff.page.locator('#csp-probe').click({ force: true });
  await expect.poll(() => violations.filter((line) => line.includes('CSP-VIOLATION script-src')).length).toBeGreaterThan(0);
  expect(await staff.page.evaluate(() => 'cspProbe' in window)).toBe(false);
  violations.splice(0);
}

async function dashboard(staff: Actor): Promise<void> {
  const { page } = staff;
  await staff.gotoApiPage('/admin');

  const chart = page.locator('[data-viz-lines]').filter({ has: page.locator('[data-plot]') }).first();
  await chart.locator('[data-plot]').hover();
  await expect(chart.locator('[data-tip]')).toBeVisible();

  const donut = page.locator('[data-viz-donut]').filter({ has: page.locator('[data-legend]') }).first();
  const row = donut.locator('[data-legend]').first();
  await row.hover();
  await expect(donut.locator('[data-center-label]')).toHaveText((await row.getAttribute('data-label')) ?? '');
  await staff.shot('dashboard with a chart tooltip');

  await page.locator('[data-staff-bell]').click();
  await expect(page).toHaveURL(/\/admin\/inbox/);

  await page.setViewportSize({ width: 390, height: 844 });
  await page.locator('#admin-nav-toggle').click();
  await expect(page.locator('#admin-nav')).toHaveAttribute('data-open', '');
  await page.keyboard.press('Escape');
  await expect(page.locator('#admin-nav')).not.toHaveAttribute('data-open', '');
  await page.setViewportSize({ width: 1440, height: 900 });
}

async function bellPoll(staff: Actor, ctx: ScenarioContext): Promise<void> {
  const { page } = staff;
  await page.clock.install();
  await staff.gotoApiPage('/admin');
  const number = page.locator('[data-staff-bell-number]');
  // The bell swallows its own errors, so only a redrawn number proves the answer was used.
  await number.evaluate((element) => (element.textContent = 'stale'));

  const consoleErrors: string[] = [];
  page.on('console', (message) => {
    if (message.type() === 'error') consoleErrors.push(message.text());
  });
  const polled = page.waitForResponse((response) => new URL(response.url()).pathname === '/admin/inbox/summary', { timeout: 15_000 });
  await page.clock.runFor(61_000);
  const response = await polled;

  expect(response.status(), 'the poll is answered').toBe(200);
  const { unread } = (await response.json()) as { unread: number };
  await expect(number).toHaveText(unread > 99 ? '99+' : String(unread));
  expect(ctx.cspViolations, 'the policy lets the poll through').toEqual([]);
  expect(consoleErrors, 'the poll logs no error').toEqual([]);
  expect(ctx.pageErrors, 'the poll throws nothing').toEqual([]);
  console.log(`bell poll: ${response.request().method()} /admin/inbox/summary -> ${response.status()}, badge redrawn with unread=${unread}`);
}

async function typeInEditor(staff: Actor, pathName: string): Promise<void> {
  const { page } = staff;
  await staff.gotoApiPage(pathName);

  await expect(page.locator('[data-rich-editor] [role="toolbar"]')).toHaveCount(2);
  await page.locator('[data-rich-editor] .qb-rte-content').first().click();
  await page.keyboard.type('Acceptance text');
  await expect(page.locator('textarea[name="body_ar"]')).toHaveValue(/Acceptance text/);
}

async function createPageThenDelete(staff: Actor): Promise<void> {
  const { page } = staff;
  const slug = `acceptance-csp-${Date.now()}`;
  await typeInEditor(staff, '/admin/pages/create');

  await page.locator('[data-dp-trigger]').click();
  const picker = page.getByRole('dialog').filter({ has: page.locator('[data-d]') });
  await expect(picker).toBeVisible();
  await picker.locator('[data-d]:not([disabled])').nth(10).click();
  await picker.locator('[data-a="done"]').click();
  await expect(page.locator('input[name="published_at"]')).not.toHaveValue('');

  await page.locator('input[name="title_ar"]').fill(slug);
  await page.locator('input[name="slug"]').fill(slug);
  await page.locator('form[data-qb-page] button[type="submit"]:visible').first().click();

  const toast = page.locator('[data-toast]');
  await expect(toast).toBeVisible();
  await staff.shot('toast after saving a page');
  await toast.locator('button').click();
  // Well before the five seconds after which it would leave by itself.
  await expect(toast).toHaveCount(0, { timeout: 2000 });

  await bulkDeletePage(staff, slug);
}

async function bulkDeletePage(staff: Actor, slug: string): Promise<void> {
  const { page } = staff;
  await staff.gotoApiPage(`/admin/pages?q=${slug}`);
  const bar = page.locator('#qb-bulk-form');
  await expect(bar).toBeHidden();
  await page.locator('[data-bulk-item]').first().check();
  await expect(bar.locator('[data-bulk-count]')).toHaveText('1');

  await bar.locator('button').click();
  const confirm = page.locator('#qb-confirm');
  await expect(confirm).toBeVisible();
  await confirm.locator('button[value="cancel"]').click();
  await expect(confirm).toBeHidden();

  await bar.locator('button').click();
  await confirm.locator('button[value="confirm"]:visible').click();
  await expect(page.locator('[data-bulk-item]')).toHaveCount(0);
}

async function memberScreen(staff: Actor): Promise<void> {
  const { page } = staff;
  await staff.gotoApiPage(`/admin/users/${account('buyer2').id}`);

  await page.locator('#user-tabs-tab-ads').click();
  await expect(page.locator('#user-tabs-panel-ads')).toBeVisible();
  await expect(page.locator('#user-tabs-panel-profile')).toBeHidden();
  await expect(page.locator('#user-tabs-panel-ads')).not.toHaveAttribute('data-qb-lazy', /.*/);

  const menu = page.locator('details[data-qb-menu]').first();
  await menu.locator('summary').click();
  await expect(menu).toHaveAttribute('open', '');
  await page.keyboard.press('Escape');
  await expect(menu).not.toHaveAttribute('open', '');

  await page.locator('#impersonation-reason').fill('Acceptance check of the sign-in hand-off');
  await page.locator('form[target="_blank"]').filter({ has: page.locator('#impersonation-reason') }).locator('button[type="submit"]').click();
  const opened = staff.context.waitForEvent('page');
  await page.locator('#qb-confirm button[value="confirm"]:visible').click();
  const tab = await opened;
  await expect(tab).toHaveURL(new RegExp(`^${WEB_URL}/account`), { timeout: 45_000 });
  await tab.close();
}

async function categoryField(staff: Actor): Promise<void> {
  const { page } = staff;
  const id = sqlScalar('SELECT id FROM categories LIMIT 1');
  await staff.gotoApiPage(`/admin/categories/${id}/fields/create`);

  const type = page.locator('[data-qb-field-type]');
  const options = page.locator('[data-qb-for-types="select multiselect"]');
  const bounds = page.locator('[data-qb-for-types="number range"]');
  await type.selectOption('select');
  await expect(options).toBeVisible();
  await expect(bounds).toBeHidden();
  await type.selectOption('number');
  await expect(options).toBeHidden();
  await expect(bounds).toBeVisible();
}

async function emailSettings(staff: Actor): Promise<void> {
  const { page } = staff;
  await staff.gotoApiPage('/admin/settings#email');

  const provider = page.locator('[name="integrations[email_provider]"]');
  const host = page.locator('[name="integrations[email_smtp_host]"]');
  await provider.selectOption('smtp');
  await expect(host).toBeVisible();
  await provider.selectOption('auto');
  await expect(host).toBeHidden();
}

/** The mailbox reads this stand-in instead of the provider (see the workflow's RESEND_API_URL). */
function mailStandIn(calls: string[]): http.Server {
  const message = {
    id: 'mail-1',
    direction: 'inbound',
    from: 'sender@acceptance.invalid',
    to: ['support@acceptance.invalid'],
    subject: 'Acceptance question',
    html: '<p>Hello from the acceptance run</p>',
    read: false,
    received_at: new Date().toISOString(),
  };

  return http.createServer((request, response) => {
    calls.push(`${request.method} ${request.url?.split('?')[0]}`);
    const rows = request.url?.includes('/threads/thread-1/emails') ? [message] : [];
    response.writeHead(200, { 'Content-Type': 'application/json' });
    response.end(JSON.stringify({ data: rows, has_more: false }));
  });
}

/** Turns the mailbox on only for this step, so no other screen of the run calls it. */
function mailboxSetting(statement: string): void {
  execFileSync('php', ['artisan', 'tinker', `--execute=${statement}`], { cwd: process.env.ACCEPTANCE_API_DIR, stdio: 'pipe' });
}

async function supportMail(staff: Actor): Promise<void> {
  const { page } = staff;
  const calls: string[] = [];
  const server = mailStandIn(calls);
  await new Promise<void>((resolve, reject) => server.once('error', reject).listen(8025, '127.0.0.1', resolve));
  const setting = 'App\\Enums\\IntegrationSetting::RESEND_INBOX_ID';
  const store = 'app(App\\Services\\Settings\\IntegrationSettings::class)';

  try {
    mailboxSetting(`${store}->put(${setting}, 'acceptance-inbox', App\\Models\\User::findOrFail('${account('admin').id}'));`);
    const marked = page.waitForResponse((response) => response.url().endsWith('/admin/mail/thread-1/read'));
    await staff.gotoApiPage('/admin/mail/thread-1');
    expect((await marked).status()).toBe(204);
    expect(calls).toContain('PATCH /inboxes/acceptance-inbox/threads/thread-1');
    await page.locator('iframe[srcdoc]').scrollIntoViewIfNeeded();
    await expect(page.frameLocator('iframe[srcdoc]').getByText('Hello from the acceptance run')).toBeVisible();
    await staff.shot('support mail with its message');
  } finally {
    try {
      mailboxSetting(`${store}->forget(${setting});`);
    } finally {
      server.close();
    }
  }
}
