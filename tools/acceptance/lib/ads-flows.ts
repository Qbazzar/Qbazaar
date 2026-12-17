import { expect, request, type Locator, type Page } from '@playwright/test';

import { account } from './accounts';
import { API_URL } from './env';
import type { Locale } from './i18n';
import { gradientPng } from './messaging-flows';
import type { Actor } from './scenario';
import { sql } from './stack';

/**
 * Set-up and screen helpers for axis B (ads). Data that a scenario is not about (a ready-made ad) is prepared
 * through the API and the staff HTTP routes; the behaviour under test is always driven through the screens.
 */

/* ── small utilities ─────────────────────────────────────────────────────── */

export function uniqueTitle(label: string): string {
  return `${label} ${Date.now().toString(36)}${Math.random().toString(36).slice(2, 5)}`;
}

/** A distinct, decodable PNG per index (the gradient is the same shape, so a size offset tells photos apart). */
export function photoFiles(count: number): { name: string; mimeType: string; buffer: Buffer }[] {
  return Array.from({ length: count }, (_, index) => ({
    name: `acceptance-photo-${index + 1}.png`,
    mimeType: 'image/png',
    buffer: gradientPng(320 + index * 16, 240),
  }));
}

export const DESCRIPTION = 'Created by the acceptance run to check the ad lifecycle, pickup only, in good condition.';

/* ── what the public API says about categories and places ────────────────── */

interface CategoryNode {
  id: string;
  name: string | { en?: string; ar?: string };
  children?: CategoryNode[];
}

function nameOf(node: CategoryNode, locale: string): string {
  return typeof node.name === 'string' ? node.name : (node.name[locale as 'en' | 'ar'] ?? node.name.en ?? '');
}

function pathTo(nodes: CategoryNode[], id: string, locale: string, trail: string[] = []): string[] | null {
  for (const node of nodes) {
    const here = [...trail, nameOf(node, locale)];
    if (node.id === id) return here;
    const deeper = pathTo(node.children ?? [], id, locale, here);
    if (deeper) return deeper;
  }
  return null;
}

let template: { categoryId: string; locationId: string; customFields: unknown } | null = null;

/** A category, a place and custom fields that the API already accepts together: copied from a seeded live ad. */
export async function listingTemplate(): Promise<NonNullable<typeof template>> {
  if (template) return template;
  const row = sql("SELECT id, category_id, location_id FROM ads WHERE status = 'active' AND deleted_at IS NULL ORDER BY published_at DESC LIMIT 1")[0];
  if (!row) throw new Error('Set-up failed: the demo data has no live ad to copy a category from');
  const response = await fetch(`${API_URL}/api/v1/ads/${row[0]}`, { headers: { Accept: 'application/json' } });
  const body = (await response.json()) as { data?: { custom_fields?: unknown }; custom_fields?: unknown };
  const fields = body.data?.custom_fields ?? body.custom_fields;
  const hasFields = fields && typeof fields === 'object' && Object.keys(fields).length > 0;
  template = { categoryId: row[1], locationId: row[2], customFields: hasFields ? fields : null };
  return template;
}

/** The names a person clicks in the category picker, root first, in the actor's language. */
export async function categoryPath(locale: string): Promise<string[]> {
  const { categoryId } = await listingTemplate();
  const response = await fetch(`${API_URL}/api/v1/categories/tree`, { headers: { Accept: 'application/json', 'Accept-Language': locale } });
  const body = (await response.json()) as { data: CategoryNode[] };
  const trail = pathTo(body.data, categoryId, locale);
  if (!trail) throw new Error('Set-up failed: the category of the demo ad is not in the public category tree');
  return trail;
}

/** Names of some other leaf category than the demo ad's one, for scenarios that change their mind. */
export async function otherCategoryPath(locale: string): Promise<string[]> {
  const { categoryId } = await listingTemplate();
  const response = await fetch(`${API_URL}/api/v1/categories/tree`, { headers: { Accept: 'application/json', 'Accept-Language': locale } });
  const body = (await response.json()) as { data: CategoryNode[] };
  const leaves: string[][] = [];
  const walk = (nodes: CategoryNode[], trail: string[]): void => {
    for (const node of nodes) {
      const here = [...trail, nameOf(node, locale)];
      if (node.children?.length) walk(node.children, here);
      else if (node.id !== categoryId) leaves.push(here);
    }
  };
  walk(body.data, []);
  if (!leaves[0]) throw new Error('Set-up failed: the category tree has no second leaf');
  return leaves[leaves.length - 1];
}

/* ── a seller over HTTP (multipart needs more than the shared JSON client) ─ */

type Reply = { status: number; body: any };

const tokens = new Map<string, string>();

async function tokenOf(key: string): Promise<string> {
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

async function call(key: string, method: string, path: string, payload?: unknown, form?: FormData): Promise<Reply> {
  const send = async () =>
    fetch(`${API_URL}/api/v1${path}`, {
      method,
      headers: {
        Accept: 'application/json',
        Authorization: `Bearer ${await tokenOf(key)}`,
        ...(payload === undefined ? {} : { 'Content-Type': 'application/json' }),
        ...(method === 'POST' ? { 'X-Idempotency-Key': crypto.randomUUID() } : {}),
      },
      body: form ?? (payload === undefined ? undefined : JSON.stringify(payload)),
    });
  let response = await send();
  if (response.status === 401) {
    tokens.delete(key);
    response = await send();
  }
  const text = await response.text();
  return { status: response.status, body: text ? JSON.parse(text) : null };
}

function ok(reply: Reply, what: string): Reply {
  if (reply.status < 200 || reply.status >= 300) {
    throw new Error(`Set-up failed: ${what} answered ${reply.status} ${JSON.stringify(reply.body).slice(0, 300)}`);
  }
  return reply;
}

const idOf = (reply: Reply): string => (reply.body?.data?.id ?? reply.body?.id) as string;

export interface OwnAd {
  id: string;
  title: string;
  status: string;
  status_reason?: { code: string; label: string } | null;
}

/** The seller's own ads (the same list the My ads screen reads), optionally of one status. */
/** `locale` asks for the labels in that language, as the website does; without it they follow the account. */
export async function ownAds(sellerKey: string, status?: string, locale?: Locale): Promise<OwnAd[]> {
  const query = `per_page=100${status ? `&status=${status}` : ''}${locale ? `&lang=${locale}` : ''}`;
  const reply = ok(await call(sellerKey, 'GET', `/account/ads?${query}`), 'listing own ads');
  return reply.body.data as OwnAd[];
}

export async function findOwnAd(sellerKey: string, title: string, locale?: Locale): Promise<OwnAd | undefined> {
  return (await ownAds(sellerKey, undefined, locale)).find((ad) => ad.title === title);
}

export async function createDraft(sellerKey: string, title: string, price = 500): Promise<string> {
  const base = await listingTemplate();
  const reply = ok(
    await call(sellerKey, 'POST', '/ads', {
      category_id: base.categoryId,
      location_id: base.locationId,
      ...(base.customFields ? { custom_fields: base.customFields } : {}),
      title,
      description: `${title}. ${DESCRIPTION}`,
      price,
      price_type: 'fixed',
      condition: 'used',
    }),
    'creating the draft',
  );
  return idOf(reply);
}

export async function uploadPhotos(sellerKey: string, adId: string, count = 1): Promise<void> {
  const form = new FormData();
  for (const file of photoFiles(count)) form.append('images[]', new Blob([file.buffer], { type: file.mimeType }), file.name);
  ok(await call(sellerKey, 'POST', `/ads/${adId}/images`, undefined, form), 'uploading photos');
}

export async function submitForReview(sellerKey: string, adId: string): Promise<void> {
  ok(await call(sellerKey, 'POST', `/ads/${adId}/publish`, { accepted_terms: true }), 'submitting the ad');
}

export async function adStatus(sellerKey: string, adId: string): Promise<string> {
  return (ok(await call(sellerKey, 'GET', `/ads/${adId}`), 'reading the ad').body?.data?.status ?? '') as string;
}

/** A draft with a photo, submitted: waiting in the review queue. */
export async function createPendingAd(sellerKey: string, label: string, price = 500): Promise<{ id: string; title: string }> {
  const title = uniqueTitle(label);
  const id = await createDraft(sellerKey, title, price);
  await uploadPhotos(sellerKey, id, 1);
  await submitForReview(sellerKey, id);
  return { id, title };
}

/** Approves like the moderator's button does, through the real route, without a browser (set-up only). */
export async function approveAdOverHttp(adId: string): Promise<void> {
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

/** An ad that is live: created, photographed, submitted and approved. */
export async function createLiveAd(sellerKey: string, label: string, price = 500): Promise<{ id: string; title: string }> {
  const ad = await createPendingAd(sellerKey, label, price);
  await approveAdOverHttp(ad.id);
  const status = await adStatus(sellerKey, ad.id);
  if (status !== 'active') throw new Error(`Set-up failed: the ad is "${status}" after approval, not "active"`);
  return ad;
}

/** A purchase request of a buyer on an ad; returns the request and the chat it opened. */
export async function sendPurchaseRequest(buyerKey: string, adId: string): Promise<{ id: string; conversationId: string }> {
  const reply = ok(await call(buyerKey, 'POST', `/ads/${adId}/purchase-requests`, { quantity: 1 }), 'sending the purchase request');
  const data = reply.body?.data ?? reply.body;
  return { id: data.id as string, conversationId: data.conversation_id as string };
}

export function purchaseRequestStatus(requestId: string): string {
  return sql(`SELECT status FROM purchase_requests WHERE id = '${requestId}'`)[0]?.[0] ?? '';
}

/* ── the staff screens (Arabic, server-rendered, on the API origin) ──────── */

/** Every staff confirmation uses one shared dialog; if a button opened it, the confirm button is pressed. */
async function confirmStaffDialog(page: Page): Promise<void> {
  const dialog = page.locator('#qb-confirm');
  await expect(dialog).toBeVisible();
  await dialog.locator('button[value="confirm"]:visible').click();
}

export async function openAdInAdmin(staff: Actor, adId: string): Promise<void> {
  await staff.gotoApiPage(`/admin/ads/${adId}`);
  await expect(staff.page).toHaveURL(new RegExp(`/admin/ads/${adId}`));
}

export async function adminApproveAd(staff: Actor, adId: string): Promise<void> {
  await openAdInAdmin(staff, adId);
  await staff.page.getByRole('button', { name: 'اعتماد الإعلان' }).click();
  await expect(staff.page.getByRole('button', { name: 'اعتماد الإعلان' })).toHaveCount(0);
}

/** Rejects with one of the sanction reasons ("misleading", "spam", ...) and a staff note nobody but staff sees. */
export async function adminRejectAd(staff: Actor, adId: string, reasonCode: string, note: string): Promise<void> {
  await openAdInAdmin(staff, adId);
  await staff.page.locator('#ad-reject summary').click();
  await staff.page.locator('#ad-reject-reason').selectOption(reasonCode);
  await staff.page.locator('#ad-reject-note').fill(note);
  await staff.page.locator('#ad-reject form button[type="submit"]').click();
  await confirmStaffDialog(staff.page);
  await expect(staff.page.locator('#ad-reject')).toHaveCount(0);
}

export async function adminForceExpire(staff: Actor, adId: string): Promise<void> {
  await openAdInAdmin(staff, adId);
  await staff.page.getByRole('button', { name: 'إنهاء الصلاحية' }).click();
  await confirmStaffDialog(staff.page);
  await expect(staff.page.getByRole('button', { name: 'إنهاء الصلاحية' })).toHaveCount(0);
}

/* ── the post-an-ad screen ───────────────────────────────────────────────── */

export interface AdForm {
  title: string;
  description?: string;
  price?: string;
  photos?: number;
}

/** Opens the category picker and clicks one name per level, then "Add". */
export async function chooseCategory(person: Actor, trail: string[]): Promise<void> {
  const { page } = person;
  await page.locator('#post-ad-categoryId').click();
  const dialog = page.getByRole('dialog');
  await expect(dialog).toBeVisible();
  for (const [level, name] of trail.entries()) {
    // One list per level, labelled by the heading `post-ad-picker-level-<n>`; on a phone only one is shown at a time.
    const list = dialog.locator(`ul[aria-labelledby="post-ad-picker-level-${level}"]`);
    // Reopened on a phone, the picker shows only the level of the current choice: step back until this one is shown.
    for (let step = 0; step < trail.length && !(await list.isVisible()); step += 1) {
      await dialog.getByRole('button', { name: person.tr('post_ad.picker.back') }).click();
    }
    const option = list.getByRole('button', { name, exact: true });
    await expect(option).toBeVisible();
    await option.click();
  }
  await dialog.getByRole('button', { name: person.tr('post_ad.picker.add') }).click();
  await expect(dialog).toBeHidden();
}

/** Opens a field select and clicks the first entry until the list closes (a city is a valid choice on its own). */
export async function chooseFirstOption(page: Page, trigger: Locator): Promise<void> {
  await trigger.click();
  for (let depth = 0; depth < 4; depth += 1) {
    if ((await trigger.getAttribute('aria-expanded')) !== 'true') return;
    const entry = page.locator('[role="tree"] [role="treeitem"]:visible, [role="listbox"] [role="option"]:visible').first();
    await entry.click();
  }
  await expect(trigger).toHaveAttribute('aria-expanded', 'false');
}

/** Custom fields of the chosen category that are required: any plausible value will do. */
async function fillRequiredDetails(person: Actor): Promise<void> {
  const { page } = person;
  const inputs = page.locator('input[aria-required="true"]:visible');
  for (let index = 0; index < (await inputs.count()); index += 1) {
    const input = inputs.nth(index);
    if (await input.inputValue()) continue;
    const type = await input.getAttribute('type');
    const numeric = (await input.getAttribute('inputmode')) === 'decimal';
    await input.fill(type === 'date' ? '2030-01-01' : numeric ? '5' : 'Acceptance');
  }
  const placeholder = person.tr('post_ad.details.choose');
  const selects = page.locator('button[role="combobox"][aria-required="true"]:visible');
  for (let index = 0; index < (await selects.count()); index += 1) {
    const select = selects.nth(index);
    if ((await select.innerText()).trim() !== placeholder) continue;
    await select.click();
    // The first entry of a custom select is the empty choice, so the last one is a real value.
    await page.locator('[role="listbox"] [role="option"]:visible').last().click();
  }
}

/** Fills the whole form: text, category, price, place, photos. */
export async function fillAdForm(person: Actor, form: AdForm): Promise<void> {
  const { page } = person;
  await page.locator('#post-ad-title').fill(form.title);
  await page.locator('#post-ad-description').fill(form.description ?? `${form.title}. ${DESCRIPTION}`);
  await chooseCategory(person, await categoryPath(person.locale));
  await page.locator('#post-ad-price').fill(form.price ?? '500');
  await chooseFirstOption(page, page.locator('#post-ad-locationId'));
  await fillRequiredDetails(person);
  await addPhotos(person, form.photos ?? 2);
}

export async function addPhotos(person: Actor, count: number): Promise<void> {
  const { page } = person;
  const tiles = page.getByRole('list', { name: person.tr('post_ad.photos.list_label') }).getByRole('listitem');
  const before = await tiles.count();
  await page.locator('#post-ad-photos').setInputFiles(photoFiles(count).map((file) => ({ ...file, name: `${before}-${file.name}` })));
  await expect(tiles).toHaveCount(before + count);
}

export function reviewHeading(person: Actor): Locator {
  const titles = [person.tr('post_ad.review.title'), person.tr('post_ad.review.live_title')];
  return person.page.getByRole('heading', { name: new RegExp(titles.map((t) => t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|')) });
}

/** "Add Ads" → accept the terms → "Confirm & Publish" → the ad is under review (or live). */
export async function publishFromForm(person: Actor, { confirm = true }: { confirm?: boolean } = {}): Promise<void> {
  const { page } = person;
  await page.getByRole('button', { name: person.tr('post_ad.actions.add_ads') }).click();
  await page.locator('#post-ad-terms').check();
  if (!confirm) return;
  await page.getByRole('button', { name: person.tr('post_ad.actions.confirm_publish') }).click();
  await expect(reviewHeading(person)).toBeVisible();
}

/* ── the My ads screen and the public screens ────────────────────────────── */

export async function openMyAds(person: Actor, tab?: 'all' | 'active' | 'drafts' | 'sold' | 'expired'): Promise<void> {
  await person.goto('/account/ads');
  if (tab && tab !== 'all') await person.page.getByRole('tab', { name: person.tr(`ads.my.tabs.${tab === 'drafts' ? 'draft' : tab}`) }).click();
}

/** The row of one ad in My ads, found by its (unique) title. */
export function myAdRow(person: Actor, title: string): Locator {
  return person.page.locator('article').filter({ hasText: title });
}

export function statusPattern(person: Actor, ...statuses: string[]): RegExp {
  return new RegExp(statuses.map((status) => person.tr(`ads.status.${status}`).replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|'));
}

/** Search finds (or no longer finds) an ad by its title; the index fills asynchronously, so the page is reloaded. */
export async function expectSearchResult(person: Actor, title: string, present: boolean): Promise<void> {
  await expect(async () => {
    await person.goto(`/search?q=${encodeURIComponent(title)}`);
    const link = person.page.locator('main a[href^="/ads/"]').filter({ hasText: title });
    await expect(link).toHaveCount(present ? 1 : 0, { timeout: 4_000 });
  }).toPass({ timeout: 90_000, intervals: [2_000, 4_000, 8_000] });
}
