import { expect, type Locator, type Page } from '@playwright/test';

import { account, apiAs, type ApiResult } from './accounts';
import { signInAdmin } from './admin';
import { sql } from './stack';
import type { Actor } from './scenario';
import type { Locale } from './i18n';

/**
 * Shared pieces of the axis E scenarios (reports, support, blocking): fixtures picked from the demo data of the
 * throwaway database, small readers of the API envelope, and the staff decisions on the Arabic admin screens.
 */

export interface PickedRow {
  id: string;
  title: string;
}

export interface ReportRow {
  id: string;
  reference: string;
  target_type: string;
  target_id: string;
  category: string;
  status: string;
  status_label: string;
}

export function randomSuffix(): string {
  return Math.random().toString(36).slice(2, 8);
}

/** `{ data: x }` or the bare resource: the API uses both shapes. */
export function unwrap<T = Record<string, unknown>>(result: ApiResult): T {
  const body = result.body as { data?: unknown } | null;
  return (body && typeof body === 'object' && 'data' in body ? body.data : body) as T;
}

export function errorCode(result: ApiResult): string | undefined {
  return (result.body as { error?: { code?: string } } | null)?.error?.code;
}

/** The ids of every acceptance account, so a fixture is never picked from one of them. */
function acceptanceIds(keys: string[]): string {
  return keys.map((key) => `'${account(key).id}'`).join(',');
}

const ACCOUNT_KEYS = [
  'buyer1', 'buyer2', 'seller_individual', 'seller_business', 'moderator', 'support', 'admin',
  'a_user', 'a_reset', 'a_other', 'b_seller', 'b_buyer', 'c_buyer', 'c_buyer2', 'c_seller', 'c_seller_biz',
  'd_buyer', 'd_seller', 'e_reporter', 'e_seller', 'e_blocker', 'e_blocked', 'e_ticket', 'f_user',
];

/** An active demo ad that `reporterKey` has not reported yet (a repeat inside the duplicate window is refused). */
export function pickAdToReport(reporterKey: string, avoid: string[] = []): PickedRow {
  const reporter = account(reporterKey).id;
  const skip = avoid.length > 0 ? `AND a.id NOT IN (${avoid.map((id) => `'${id}'`).join(',')})` : '';
  const row = sql(
    `SELECT a.id, a.title FROM ads a
     WHERE a.status = 'active' AND a.deleted_at IS NULL AND a.user_id NOT IN (${acceptanceIds(ACCOUNT_KEYS)}) ${skip}
       AND a.id NOT IN (SELECT target_id FROM reports WHERE reporter_id = '${reporter}' AND target_type = 'ad')
     ORDER BY RAND() LIMIT 1`,
  )[0];
  if (!row) throw new Error('No active demo ad is left to report');
  return { id: row[0], title: row[1] };
}

/** An active demo member that `reporterKey` has not reported yet. */
export function pickUserToReport(reporterKey: string): PickedRow {
  const reporter = account(reporterKey).id;
  const row = sql(
    `SELECT u.id, u.full_name FROM users u
     WHERE u.status = 'active' AND u.deleted_at IS NULL AND u.email LIKE '%@demo.qbazaar.qa'
       AND u.id NOT IN (${acceptanceIds(ACCOUNT_KEYS)})
       AND u.id NOT IN (SELECT target_id FROM reports WHERE reporter_id = '${reporter}' AND target_type = 'user')
     ORDER BY RAND() LIMIT 1`,
  )[0];
  if (!row) throw new Error('No demo member is left to report');
  return { id: row[0], title: row[1] };
}

/**
 * An active ad that belongs to `ownerKey`. The first call hands the account one of the demo ads (a fixture of this
 * throwaway database); later calls return the same ad, so the data of a scenario is stable and independent.
 */
export function adOwnedBy(ownerKey: string): PickedRow {
  const owner = account(ownerKey).id;
  const own = sql(`SELECT id, title FROM ads WHERE user_id = '${owner}' AND status = 'active' AND deleted_at IS NULL LIMIT 1`)[0];
  if (own) return { id: own[0], title: own[1] };

  const donor = sql(
    `SELECT id, title FROM ads WHERE status = 'active' AND deleted_at IS NULL AND user_id NOT IN (${acceptanceIds(ACCOUNT_KEYS)})
     ORDER BY RAND() LIMIT 1`,
  )[0];
  if (!donor) throw new Error('No active demo ad to hand to the account');
  sql(`UPDATE ads SET user_id = '${owner}' WHERE id = '${donor[0]}'`);
  return { id: donor[0], title: donor[1] };
}

/** The caller's own reports, newest first, with the status label in `locale`. */
export async function reportsOf(key: string, locale: Locale): Promise<ReportRow[]> {
  const result = await apiAs(key).request<{ data: ReportRow[] }>('GET', '/account/reports', undefined, { 'Accept-Language': locale });
  expect(result.status).toBe(200);
  return result.body.data;
}

export async function reportByReference(key: string, locale: Locale, reference: string): Promise<ReportRow> {
  const found = (await reportsOf(key, locale)).find((report) => report.reference === reference);
  if (!found) throw new Error(`The report ${reference} is not in the list of ${key}`);
  return found;
}

/** Files a report through the API (a setup step; the filing itself is shown through the screen in E1 and E7). */
export async function fileReport(key: string, targetType: string, targetId: string, category: string, locale: Locale): Promise<ReportRow> {
  const result = await apiAs(key).post('/reports', { target_type: targetType, target_id: targetId, category });
  expect(result.status, `filing the report answered ${errorCode(result) ?? result.status}`).toBe(201);
  return reportByReference(key, locale, unwrap<{ reference: string }>(result).reference);
}

/** Opens a page again until `target` shows (a thing the other side did a moment ago). */
export async function reloadUntilVisible(page: Page, target: () => Locator): Promise<void> {
  await expect(async () => {
    await page.reload();
    await expect(target()).toBeVisible({ timeout: 4_000 });
  }).toPass({ timeout: 45_000, intervals: [1_000, 2_000, 3_000] });
}

/** Clicks the trigger until the dialog is up: a click before the page is ready to react is ignored by the product. */
export async function openDialogBy(trigger: Locator, dialogTitle: Locator): Promise<void> {
  await expect(async () => {
    if (!(await dialogTitle.isVisible())) await trigger.click();
    await expect(dialogTitle).toBeVisible({ timeout: 3_000 });
  }).toPass({ timeout: 30_000, intervals: [500, 1_000, 2_000] });
}

export type ReportDecision = 'dismiss' | 'resolve' | 'action';

/** A staff decision on the report screen of the admin panel; every decision carries a written reason. */
export async function decideReport(staff: Actor, reportId: string, decision: ReportDecision, reason: string): Promise<void> {
  await staff.gotoApiPage(`/admin/reports/${reportId}`);
  if (decision === 'action') {
    await staff.page.locator('form[action$="/action"] textarea[name="admin_notes"]').fill(reason);
    await staff.page.locator('form[action$="/action"]').getByRole('button', { name: 'تم اتخاذ إجراء' }).click();
  } else {
    await staff.page.locator('form[action$="/resolve"] textarea[name="reason"]').fill(reason);
    const label = decision === 'dismiss' ? 'رفض البلاغ' : 'تعليم كمراجَع';
    await staff.page.locator('form[action$="/resolve"]').getByRole('button', { name: label }).click();
  }
  await expect(staff.page.locator('section[aria-labelledby="report-decisions-title"]')).toContainText(reason);
}

export async function signInStaff(staff: Actor): Promise<void> {
  await signInAdmin(staff);
}

/** Makes sure no block stands between two accounts, in both directions (used first and in `finally`). */
export async function ensureUnblocked(firstKey: string, secondKey: string): Promise<void> {
  await apiAs(firstKey).delete(`/users/${account(secondKey).id}/block`);
  await apiAs(secondKey).delete(`/users/${account(firstKey).id}/block`);
}

/** Starts (or resolves) the conversation of `buyerKey` about an ad and returns its id. */
export async function startConversation(buyerKey: string, adId: string): Promise<string> {
  const result = await apiAs(buyerKey).post('/conversations', { ad_id: adId });
  expect(result.status, `starting the conversation answered ${errorCode(result) ?? result.status}`).toBeLessThan(300);
  return unwrap<{ id: string }>(result).id;
}

/** True when the API refused with a 4xx (not a success, not a crash). */
export function isRefusal(result: ApiResult): boolean {
  return result.status >= 400 && result.status < 500;
}
