import { expect, type Locator, type Page } from '@playwright/test';

import { account, apiAs, type ApiResult } from './accounts';
import { signInAdmin } from './admin';
import { sql } from './stack';
import { openConversation, typeAndSend } from './messaging-flows';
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
  // The reporter's chat about the ad must not be reported either: the server refuses a second report within days.
  const row = sql(
    `SELECT a.id, a.title FROM ads a
     WHERE a.status = 'active' AND a.deleted_at IS NULL AND a.user_id NOT IN (${acceptanceIds(ACCOUNT_KEYS)}) ${skip}
       AND a.id NOT IN (SELECT target_id FROM reports WHERE reporter_id = '${reporter}' AND target_type = 'ad')
       AND NOT EXISTS (SELECT 1 FROM conversations c JOIN reports r ON r.target_type = 'conversation' AND r.target_id = c.id
                       WHERE c.ad_id = a.id AND c.buyer_id = '${reporter}' AND r.reporter_id = '${reporter}')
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
/** An ad nobody has agreed on yet: the server refuses new offers on an ad with an accepted offer or an order. */
const NO_DEAL_YET = `NOT EXISTS (SELECT 1 FROM offers o WHERE o.ad_id = ads.id AND o.status = 'accepted')
  AND NOT EXISTS (SELECT 1 FROM orders r WHERE r.ad_id = ads.id)`;

export function adOwnedBy(ownerKey: string): PickedRow {
  const owner = account(ownerKey).id;
  const own = sql(`SELECT id, title FROM ads WHERE user_id = '${owner}' AND status = 'active' AND deleted_at IS NULL AND ${NO_DEAL_YET} LIMIT 1`)[0];
  if (own) return { id: own[0], title: own[1] };

  const donor = sql(
    `SELECT id, title FROM ads WHERE status = 'active' AND deleted_at IS NULL AND user_id NOT IN (${acceptanceIds(ACCOUNT_KEYS)})
       AND ${NO_DEAL_YET}
     ORDER BY RAND() LIMIT 1`,
  )[0];
  if (!donor) throw new Error('No active demo ad to hand to the account');
  sql(`UPDATE ads SET user_id = '${owner}' WHERE id = '${donor[0]}'`);
  return { id: donor[0], title: donor[1] };
}

/** The caller's own reports, newest first, with the status label in `locale` (`lang` wins over the account's saved language). */
export async function reportsOf(key: string, locale: Locale): Promise<ReportRow[]> {
  const result = await apiAs(key).request<{ data: ReportRow[] }>('GET', `/account/reports?lang=${locale}`, undefined, { 'Accept-Language': locale });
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

/** One press, like a person: a press before the session is restored waits and then opens the dialog (PR #373), so there is no retry here. */
export async function openDialogBy(trigger: Locator, dialogTitle: Locator): Promise<void> {
  await trigger.click();
  await expect(dialogTitle).toBeVisible();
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

/**
 * The exact refusals of the API (qbazaar-api/app/Exceptions/ErrorCode.php, status groups at lines 288-360):
 * a block is MSG_001 (403, line 89; a deal that already exists answers USER_006, line 47), a hidden member is
 * USER_001 (404, line 42), a hidden ad is AD_001 (404, line 65), a chat that is not the reporter's is REPORT_003
 * (422, line 119) and a report about oneself is REPORT_001 (422, line 117).
 */
export const REFUSED = {
  blocked: { status: 403, code: 'MSG_001' },
  memberHidden: { status: 404, code: 'USER_001' },
  adHidden: { status: 404, code: 'AD_001' },
  notYourChat: { status: 422, code: 'REPORT_003' },
  ownReport: { status: 422, code: 'REPORT_001' },
} as const;

export interface Expected {
  status: number;
  code?: string;
}

/** The answer must be exactly this status and error code: a validation error (422, VALIDATION_FAILED) never passes for a block. */
export function expectRefusal(result: ApiResult, expected: Expected, what: string): void {
  const actual = { status: result.status, code: errorCode(result) };
  expect(actual, `${what} answered ${actual.status} ${actual.code ?? ''}`.trim()).toEqual(expected);
}

/** The control of a refusal: the same call is accepted when nothing stands in the way. */
export function expectAccepted(result: ApiResult, what: string): void {
  expect(result.status, `${what} answered ${errorCode(result) ?? result.status}`).toBeLessThan(300);
}

/** What the screen's own request got from the API. */
export interface ScreenAnswer {
  status: number;
  code?: string;
}

/** Runs `act` on the screen and reads the answer of the POST it sends to `…${pathEnd}`. */
export async function answerOf(page: Page, pathEnd: string, act: () => Promise<void>): Promise<ScreenAnswer> {
  const [response] = await Promise.all([
    page.waitForResponse((reply) => reply.request().method() === 'POST' && new URL(reply.url()).pathname.endsWith(pathEnd)),
    act(),
  ]);
  const body = (await response.json().catch(() => null)) as { error?: { code?: string } } | null;
  return { status: response.status(), code: body?.error?.code };
}

export function expectAnswer(answer: ScreenAnswer, expected: Expected, what: string): void {
  expect(answer, `${what} answered ${answer.status} ${answer.code ?? ''}`.trim()).toEqual(expected);
}

/** An alert on the page that says `text` (the refusal as the person reads it). */
export function alertSaying(page: Page, text: string): Locator {
  return page.getByRole('alert').filter({ hasText: text });
}

/** Types a message in the open chat of `person` and returns what the API answered. */
export async function sendInChat(person: Actor, conversationId: string, text: string): Promise<ScreenAnswer> {
  await openConversation(person, conversationId);
  return answerOf(person.page, `/conversations/${conversationId}/messages`, () => typeAndSend(person, text));
}

/** Where the offer form stops: `start` is the chat it opens first, `offer` the offer itself. */
export type OfferStage = 'start' | 'offer';

/** Fills the "Make an offer" page of an ad and sends it; returns the answer of the request of `stage`. */
export async function offerOnScreen(person: Actor, adId: string, stage: OfferStage): Promise<ScreenAnswer> {
  await person.goto(`/ads/${adId}/offer`);
  await person.page.getByLabel(person.tr('orders.deal.your_offer')).fill('800');
  const send = person.page.getByRole('button', { name: person.tr('orders.deal.send_offer') });
  return answerOf(person.page, stage === 'start' ? '/conversations' : '/offers', () => send.click());
}

/** Sends the "Buy now" request of an ad from its page and returns what the API answered. */
export async function requestOnScreen(person: Actor, adId: string): Promise<ScreenAnswer> {
  await person.goto(`/ads/${adId}/buy`);
  const send = person.page.getByRole('button', { name: person.tr('orders.deal.send_request') });
  return answerOf(person.page, `/ads/${adId}/purchase-requests`, () => send.click());
}

/** Sets the ad up so the offer and buy pages let a buyer through (live offering, price, one piece, not reserved). */
export function makeDealable(adId: string): void {
  sql(
    `UPDATE ads SET ad_type = 'offering', price_type = 'negotiable', quantity = 1, reserved_at = NULL,
       price = IF(price IS NULL OR price <= 0, 1000, price) WHERE id = '${adId}'`,
  );
}

/** Takes back the control offer of a buyer, so a second run starts clean. */
export async function withdrawOpenOffers(buyerKey: string, adId: string): Promise<void> {
  const rows = sql(`SELECT id FROM offers WHERE ad_id = '${adId}' AND buyer_id = '${account(buyerKey).id}' AND status = 'pending'`);
  for (const [id] of rows) expectAccepted(await apiAs(buyerKey).post(`/offers/${id}/withdraw`), 'withdrawing the control offer');
}

/** Cancels the control purchase request of a buyer. */
export async function cancelOpenRequests(buyerKey: string, adId: string): Promise<void> {
  const rows = sql(`SELECT id FROM purchase_requests WHERE ad_id = '${adId}' AND buyer_id = '${account(buyerKey).id}' AND status = 'pending'`);
  for (const [id] of rows) expectAccepted(await apiAs(buyerKey).post(`/purchase-requests/${id}/cancel`), 'cancelling the control request');
}

/**
 * Waits until a result list (search or category) has finished loading: nothing is busy and either the cards or
 * the empty notice is on screen, so "the ad is not there" is read from a rendered list, not an empty first paint.
 */
export async function expectResultsRendered(page: Page, emptyText: string): Promise<void> {
  await page.waitForLoadState('networkidle');
  const main = page.locator('main');
  await expect(main.locator('[aria-busy="true"]')).toHaveCount(0);
  // Not `.or()`: a page with no results still lists recommended ads, so both sides match and strict mode throws.
  await expect(async () => {
    const cards = await main.locator('ul[aria-label] a[href^="/ads/"]').count();
    const emptyShown = await main.getByText(emptyText).first().isVisible();
    expect(cards > 0 || emptyShown, 'a result list or the empty notice is on screen').toBe(true);
  }).toPass({ timeout: 15_000 });
}
