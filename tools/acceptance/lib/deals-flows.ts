import fs from 'node:fs';
import path from 'node:path';

import { expect, request, type Locator, type Page } from '@playwright/test';

import { account } from './accounts';
import { API_URL } from './env';
import { sql } from './stack';
import type { Actor } from './scenario';

/**
 * Set-up and screen helpers for the deal scenarios (axis C). Data (an ad, a request, an order in a given stage) is
 * prepared through the API so a video spends its time on the behaviour under test; everything a scenario asserts is
 * done on the screen.
 */

const PHOTO = process.env.ACCEPTANCE_PHOTO ?? path.resolve(__dirname, '../../../qbazaar-api/database/seeders/Demo/design/images/cars-corolla.jpg');

/* ── API calls as an account ─────────────────────────────────────────────── */

const tokens = new Map<string, string>();

interface Reply {
  status: number;
  body: any;
}

async function bearer(key: string): Promise<string> {
  const cached = tokens.get(key);
  if (cached) return cached;
  const who = account(key);
  const response = await fetch(`${API_URL}/api/v1/auth/login`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    body: JSON.stringify({ identifier: who.email, password: who.password }),
  });
  if (response.status !== 200) throw new Error(`API sign-in of ${key} answered ${response.status}`);
  const token = ((await response.json()) as { data: { tokens: { access_token: string } } }).data.tokens.access_token;
  tokens.set(key, token);
  return token;
}

async function call(key: string | null, method: string, route: string, payload?: unknown, form?: FormData): Promise<Reply> {
  const headers: Record<string, string> = { Accept: 'application/json', 'X-Idempotency-Key': crypto.randomUUID() };
  if (key) headers.Authorization = `Bearer ${await bearer(key)}`;
  if (payload !== undefined) headers['Content-Type'] = 'application/json';
  const response = await fetch(`${API_URL}/api/v1${route}`, {
    method,
    headers,
    body: form ?? (payload === undefined ? undefined : JSON.stringify(payload)),
  });
  const text = await response.text();
  return { status: response.status, body: text ? JSON.parse(text) : null };
}

/** The API wraps most answers in `{ data }`; a few return the resource itself. */
function data(reply: Reply): any {
  return reply.body && typeof reply.body === 'object' && 'data' in reply.body ? reply.body.data : reply.body;
}

function ok(reply: Reply, what: string): Reply {
  if (reply.status < 200 || reply.status >= 300) {
    throw new Error(`Set-up failed: ${what} answered ${reply.status} ${JSON.stringify(reply.body).slice(0, 300)}`);
  }
  return reply;
}

/* ── an ad that is live ──────────────────────────────────────────────────── */

export interface Ad {
  id: string;
  title: string;
  price: number;
  sellerKey: string;
}

export function uniqueTitle(label: string): string {
  return `${label} ${Date.now().toString(36)}${Math.random().toString(36).slice(2, 5)}`;
}

let template: { category_id: string; location_id: string; custom_fields: unknown } | null = null;

/** A category, a city and custom fields that the API already accepts together: copied from a seeded live ad. */
async function listingTemplate(): Promise<NonNullable<typeof template>> {
  if (template) return template;
  const row = sql("SELECT id, category_id, location_id FROM ads WHERE status = 'active' AND deleted_at IS NULL ORDER BY published_at DESC LIMIT 1")[0];
  if (!row) throw new Error('Set-up failed: the demo data has no live ad to copy a category from');
  const seeded = data(ok(await call(null, 'GET', `/ads/${row[0]}`), 'reading a seeded ad'));
  const fields = seeded.custom_fields;
  const hasFields = fields && typeof fields === 'object' && Object.keys(fields).length > 0;
  template = { category_id: row[1], location_id: row[2], custom_fields: hasFields ? fields : null };
  return template;
}

/** Signs in to the staff screens with the moderator account and approves the ad, as a reviewer would. */
async function approveAsModerator(adId: string): Promise<void> {
  const staff = account('moderator');
  const web = await request.newContext({ baseURL: API_URL });
  try {
    const loginPage = await (await web.get('/admin/login')).text();
    const loginToken = /name="_token"\s+value="([^"]+)"/.exec(loginPage)?.[1];
    if (!loginToken) throw new Error('Set-up failed: no CSRF token on the staff sign-in page');
    await web.post('/admin/login', { form: { _token: loginToken, email: staff.email, password: staff.password } });
    const adPage = await (await web.get(`/admin/ads/${adId}`)).text();
    const csrf = /name="csrf-token"\s+content="([^"]+)"/.exec(adPage)?.[1];
    if (!csrf) throw new Error('Set-up failed: the moderator could not open the ad in the staff screens');
    const approved = await web.post(`/admin/ads/${adId}/approve`, { form: { _token: csrf } });
    if (approved.status() >= 400) throw new Error(`Set-up failed: approving the ad answered ${approved.status()}`);
  } finally {
    await web.dispose();
  }
}

/** Creates a draft with a photo, submits it for review and has the moderator approve it: the ad is live. */
export async function createLiveAd(sellerKey: string, label: string, price = 1000): Promise<Ad> {
  const base = await listingTemplate();
  const title = uniqueTitle(label);
  const created = ok(
    await call(sellerKey, 'POST', '/ads', {
      ...base,
      title,
      description: `${title}. Demo listing created by the acceptance run, cash at handover.`,
      price,
      price_type: 'fixed',
      condition: 'used',
      quantity: 1,
    }),
    'creating the ad',
  );
  const id = data(created).id as string;

  const photo = new FormData();
  photo.append('images[]', new Blob([fs.readFileSync(PHOTO)], { type: 'image/jpeg' }), 'photo.jpg');
  ok(await call(sellerKey, 'POST', `/ads/${id}/images`, undefined, photo), 'uploading the photo');
  ok(await call(sellerKey, 'POST', `/ads/${id}/publish`, { accepted_terms: true }), 'submitting the ad');
  await approveAsModerator(id);

  const live = data(ok(await call(sellerKey, 'GET', `/ads/${id}`), 'reading the ad back'));
  if (live.status !== 'active') throw new Error(`Set-up failed: the ad is "${live.status}" after approval, not "active"`);
  return { id, title, price, sellerKey };
}

/* ── a deal in a chosen stage ────────────────────────────────────────────── */

export interface Deal {
  ad: Ad;
  buyerKey: string;
  requestId: string;
  conversationId: string;
  orderId: string | null;
}

/** The buyer's purchase request, still waiting for the seller. */
export async function sendRequest(ad: Ad, buyerKey: string): Promise<Deal> {
  const reply = ok(await call(buyerKey, 'POST', `/ads/${ad.id}/purchase-requests`, { quantity: 1 }), 'sending the purchase request');
  const created = data(reply);
  return { ad, buyerKey, requestId: created.id, conversationId: created.conversation_id, orderId: null };
}

/** The seller accepts the request: an order exists, awaiting checkout. */
export async function acceptRequest(deal: Deal): Promise<Deal> {
  const reply = ok(await call(deal.ad.sellerKey, 'POST', `/purchase-requests/${deal.requestId}/accept`, {}), 'accepting the request');
  return { ...deal, orderId: data(reply).order_id as string };
}

/** The buyer checks out (cash, pickup): the order awaits handover. */
export async function checkout(deal: Deal): Promise<Deal> {
  ok(await call(deal.buyerKey, 'POST', `/orders/${deal.orderId}/checkout`, { fulfillment: 'pickup', payment_method: 'cash' }), 'checking out');
  return deal;
}

/** The seller confirms the handover: the order is completed. */
export async function handOver(deal: Deal): Promise<Deal> {
  ok(await call(deal.ad.sellerKey, 'POST', `/orders/${deal.orderId}/confirm-handover`, {}), 'confirming the handover');
  return deal;
}

export async function dealAtCheckout(ad: Ad, buyerKey: string): Promise<Deal> {
  return acceptRequest(await sendRequest(ad, buyerKey));
}

export async function dealAwaitingHandover(ad: Ad, buyerKey: string): Promise<Deal> {
  return checkout(await dealAtCheckout(ad, buyerKey));
}

export async function dealCompleted(ad: Ad, buyerKey: string): Promise<Deal> {
  return handOver(await dealAwaitingHandover(ad, buyerKey));
}

/* ── screens ─────────────────────────────────────────────────────────────── */

/** The open dialog (the product's modals are dialogs or alert dialogs). */
export function dialogOf(page: Page): Locator {
  return page.locator('[role="dialog"], [role="alertdialog"]').last();
}

/**
 * Opens a page of the signed-in area. It does not sign in again when the page lands on /login: a signed-in person sent
 * to /login is counted by the actor as a "session lost" event (see Actor) and the scenario then fails honestly.
 */
export async function gotoSignedIn(who: Actor, pathName: string): Promise<void> {
  await who.goto(pathName);
}

/**
 * A date and a time as the order pages print them: "Jun 2, 2026, 3:30 PM" (Arabic: "2 يونيو 2026، 3:30 م", Latin digits).
 * It needs a month word with a day, a four-digit year and a clock time, so a stray number cannot satisfy it.
 */
export const DATE_AND_TIME = /(?:[^\d\s,،]{3,}\.?\s+\d{1,2}|\d{1,2}\s+[^\d\s,،]{3,})[,،]?\s+\d{4}[^\d]{1,6}\d{1,2}:\d{2}/;

/** A message with a `{date}` slot as a pattern that only a real date and time can fill. */
export function messageWithDate(text: string): RegExp {
  const escaped = text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  return new RegExp(escaped.replace('\\{date\\}', DATE_AND_TIME.source));
}

/** Runs `check` again after a reload until it passes: the other side's action arrives without a live connection. */
export async function afterReload(who: Actor, check: () => Promise<void>, timeoutMs = 60_000): Promise<void> {
  await expect(async () => {
    await who.page.reload();
    await check();
  }).toPass({ timeout: timeoutMs, intervals: [1_000, 2_000, 3_000] });
}

export async function openChat(who: Actor, conversationId: string): Promise<void> {
  await gotoSignedIn(who, `/account/messages?c=${encodeURIComponent(conversationId)}`);
}

/** A card of the chat (offer, counter-offer or purchase request) that shows `text`, such as an amount. */
export function cardWith(page: Page, text: string | RegExp): Locator {
  return page.getByRole('article').filter({ hasText: text });
}

export function orderUrl(orderId: string): string {
  return `/account/orders/${orderId}`;
}

export async function openOrder(who: Actor, orderId: string): Promise<void> {
  await gotoSignedIn(who, orderUrl(orderId));
  await expect(who.page.locator('h1')).toBeVisible();
}

/** The order list entry of an ad title, opened the way a person does it (`role` is "seller" for the Sales tab). */
export async function openOrderFromList(who: Actor, title: string, role: 'buyer' | 'seller'): Promise<void> {
  await who.goto(`/account/orders?role=${role}`);
  await who.page.getByRole('link', { name: new RegExp(title.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')) }).first().click();
  await expect(who.page).toHaveURL(/\/account\/orders\/[^/?#]+/);
}

/** Money as the web prints it: Latin digits with thousands separators and two decimals. */
export function amountText(value: number): string {
  return `${value.toLocaleString('en-US')}.00`;
}

/** The order the web shows, found by its title in the signed-in person's list: returns the id from the address. */
export function orderIdFromUrl(page: Page): string {
  const id = /\/account\/orders\/([^/?#]+)/.exec(page.url())?.[1];
  if (!id) throw new Error(`Not on an order page: ${page.url()}`);
  return id;
}

/** The staff ruling form of one dispute row (Arabic screen). */
export async function ruleOnDispute(staff: Actor, adTitle: string, decision: 'seller' | 'buyer', note: string): Promise<void> {
  await staff.gotoApiPage('/admin/finance/disputes');
  const row = staff.page.getByRole('row').filter({ hasText: adTitle });
  await expect(row).toBeVisible();
  await row.locator('textarea[name="note"]').fill(note);
  await row.getByRole('button', { name: decision === 'seller' ? 'إتمام البيع لصالح البائع' : 'إلغاء البيع لصالح المشتري' }).click();
  await staff.page.locator('#qb-confirm button[data-confirm-accept="primary"]:visible').click();
  await expect(staff.page.getByText('تم تسجيل القرار في النزاع.')).toBeVisible();
}

/* ── "no electronic payment anywhere" ────────────────────────────────────── */

/** Wording and logos of electronic payment, wallets, commission and promotion, in English and Arabic. */
export const PAYMENT_TERMS = new RegExp(
  [
    'credit card|debit card|bank card|\\bvisa\\b|mastercard|paypal|apple\\s?pay|google\\s?pay|stripe|bank transfer|wire transfer',
    'online payment|pay online|electronic payment|e-wallet|wallet|commission|promot(e|ion)',
    'بطاقة ائتمان|بطاقة مصرفية|بطاقة بنكية|فيزا|ماستر ?كارد|باي ?بال|آبل ?باي|أبل ?باي|جوجل ?باي|تحويل مصرفي|تحويل بنكي|حوالة',
    'دفع إلكتروني|الدفع الإلكتروني|الدفع عبر الإنترنت|محفظة|عمولة|ترويج|سحب الرصيد|شحن الرصيد',
  ].join('|'),
  'i',
);

const PAYMENT_PATHS = /\/(wallet|promotions?|promote|payments?)(\/|$|\?)/i;

/** Everything a person could read or click on the current page, with the images' names and labels. */
async function visibleSurface(page: Page): Promise<{ texts: string[]; links: string[] }> {
  return page.evaluate(() => {
    const texts: string[] = [document.body.innerText];
    document.querySelectorAll('[alt], [aria-label], [title]').forEach((node) => {
      for (const name of ['alt', 'aria-label', 'title']) {
        const value = node.getAttribute(name);
        if (value) texts.push(value);
      }
    });
    document.querySelectorAll('img[src], source[srcset]').forEach((node) => texts.push(node.getAttribute('src') ?? node.getAttribute('srcset') ?? ''));
    const links = Array.from(document.querySelectorAll('a[href]')).map((node) => node.getAttribute('href') ?? '');
    return { texts, links };
  });
}

/** With payments switched off the page offers cash only: no payment wording, logo or wallet/promotion link. */
export async function expectCashOnly(page: Page, where: string): Promise<void> {
  await page.waitForLoadState('networkidle');
  const { texts, links } = await visibleSurface(page);
  const wording = texts.flatMap((text) => text.split('\n')).filter((line) => PAYMENT_TERMS.test(line));
  const paths = links.filter((href) => PAYMENT_PATHS.test(href));
  expect({ where, wording: wording.slice(0, 5), paths: paths.slice(0, 5) }).toEqual({ where, wording: [], paths: [] });
}
