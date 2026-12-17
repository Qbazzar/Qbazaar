import { deflateSync } from 'node:zlib';

import { expect, type Locator } from '@playwright/test';

import { account, ApiClient, type ApiResult } from './accounts';
import { sql, sqlScalar } from './stack';
import { tr } from './i18n';
import type { Actor } from './scenario';

/**
 * Set-up and waiting helpers for axis D (messages, favourites, notifications). Data is prepared through the API so
 * the video of a scenario spends its time on the behaviour under test, which is always driven through the screen.
 */

// One signed-in client per account for the whole run: sign-ins are rate limited like a real person's.
const clients = new Map<string, ApiClient>();

function client(key: string): ApiClient {
  let found = clients.get(key);
  if (!found) {
    found = new ApiClient(account(key));
    clients.set(key, found);
  }
  return found;
}

type Envelope<T> = { data: T };

function idOf(result: ApiResult<unknown>): string {
  const body = result.body as { data?: { id?: string }; id?: string } | null;
  const id = body?.data?.id ?? body?.id;
  if (!id) throw new Error(`The API answered ${result.status} without an id`);
  return id;
}

function expectOk(result: ApiResult<unknown>, what: string): void {
  if (result.status < 200 || result.status >= 300) {
    throw new Error(`Set-up step "${what}" was refused with HTTP ${result.status}: ${JSON.stringify(result.body).slice(0, 300)}`);
  }
}

export function uniqueToken(): string {
  return Math.random().toString(36).slice(2, 8);
}

export interface TestAd {
  id: string;
  title: string;
}

/**
 * A listed ad of `sellerKey`. The draft is created through the API; it is then switched to "active" in the throwaway
 * database, because publishing goes through staff review and a daily limit that this scenario is not about.
 * Category and place are borrowed from an ad of the demo seed, so every required field is valid.
 */
export async function createActiveAd(sellerKey: string, options: { title?: string; price?: number } = {}): Promise<TestAd> {
  const donor = sql(
    "SELECT category_id, location_id, HEX(custom_fields) FROM ads WHERE status = 'active' AND custom_fields IS NOT NULL ORDER BY created_at LIMIT 1",
  )[0];
  if (!donor) throw new Error('The demo seed has no active ad to borrow a category from');
  const [categoryId, locationId, customHex] = donor;
  const customFields = customHex && customHex !== 'NULL' ? (JSON.parse(Buffer.from(customHex, 'hex').toString('utf8')) as unknown) : null;

  const title = options.title ?? `Acceptance D ad ${uniqueToken()}`;
  const created = await client(sellerKey).post<Envelope<{ id: string }>>('/ads', {
    category_id: categoryId,
    location_id: locationId,
    title,
    description: 'Created by the acceptance run to check messages, saved ads and notifications.',
    price: options.price ?? 1000,
    price_type: 'negotiable',
    condition: 'used',
    ...(customFields ? { custom_fields: customFields } : {}),
  });
  expectOk(created, 'create the ad');
  const id = idOf(created);

  sql(
    `UPDATE ads SET status = 'active', published_at = NOW(), expires_at = DATE_ADD(NOW(), INTERVAL 30 DAY) WHERE id = '${id}'`,
  );
  // The seller page pages over the stored counter, which the SQL activation above bypasses.
  sql(
    `UPDATE users SET active_ads_count = (SELECT COUNT(*) FROM ads WHERE ads.user_id = users.id AND ads.status = 'active') WHERE id = (SELECT user_id FROM ads WHERE id = '${id}')`,
  );
  if (sqlScalar(`SELECT status FROM ads WHERE id = '${id}'`) !== 'active') throw new Error('The ad could not be listed');
  return { id, title };
}

export async function favourite(buyerKey: string, adId: string): Promise<void> {
  expectOk(await client(buyerKey).put(`/ads/${adId}/favorite`), 'save the ad');
}

export async function startConversation(buyerKey: string, adId: string): Promise<string> {
  const result = await client(buyerKey).post<Envelope<{ id: string }>>('/conversations', { ad_id: adId });
  expectOk(result, 'start the conversation');
  return idOf(result);
}

export async function sendMessage(senderKey: string, conversationId: string, body: string): Promise<void> {
  expectOk(await client(senderKey).post(`/conversations/${conversationId}/messages`, { body }), 'send a message');
}

export async function makeOffer(buyerKey: string, conversationId: string, amount: number): Promise<void> {
  expectOk(await client(buyerKey).post(`/conversations/${conversationId}/offers`, { amount }), 'make an offer');
}

export async function lowerPrice(sellerKey: string, adId: string, price: number): Promise<void> {
  expectOk(await client(sellerKey).put(`/ads/${adId}`, { price }), 'lower the price');
}

export async function markSold(sellerKey: string, adId: string): Promise<void> {
  expectOk(await client(sellerKey).post(`/ads/${adId}/mark-sold`), 'mark the ad as sold');
}

export async function deleteAd(sellerKey: string, adId: string): Promise<void> {
  expectOk(await client(sellerKey).delete(`/ads/${adId}`), 'delete the ad');
}

/** How many photo messages the API holds for a conversation. */
export async function photoMessageCount(key: string, conversationId: string): Promise<number> {
  const result = await client(key).get<{ data: { type?: string }[] }>(`/conversations/${conversationId}/messages?per_page=50`);
  expectOk(result, 'read the messages');
  return result.body.data.filter((message) => message.type === 'image').length;
}

/** Bodies of the messages of a conversation, oldest first, as the API stores them. */
export async function messageBodies(key: string, conversationId: string): Promise<string[]> {
  const result = await client(key).get<{ data: { id: string; body: string | null; type?: string }[] }>(`/conversations/${conversationId}/messages?per_page=50`);
  expectOk(result, 'read the messages');
  // The API lists newest first; ids are time-ordered, and created_at ties within a second, so order by id.
  return [...result.body.data].sort((a, b) => a.id.localeCompare(b.id)).map((message) => message.body ?? '');
}

/* ── Screens ─────────────────────────────────────────────────────────────── */

export function conversationIdFromUrl(url: string): string {
  const id = new URL(url).searchParams.get('c');
  if (!id) throw new Error(`No conversation in ${url}`);
  return id;
}

export function thread(person: Actor): Locator {
  return person.page.getByRole('group', { name: person.tr('messaging.thread_label') });
}

export async function openConversation(person: Actor, conversationId: string): Promise<void> {
  await person.goto(`/account/messages?c=${conversationId}`);
  await expect(thread(person)).toBeVisible();
}

/** Types a message and sends it with the send button. */
export async function typeAndSend(person: Actor, text: string): Promise<void> {
  await person.page.getByRole('textbox', { name: person.tr('messaging.placeholder') }).fill(text);
  await person.page.getByRole('button', { name: person.tr('messaging.send'), exact: true }).click();
}

/**
 * Waits for text from the other person. The stack has no live channel (broadcast is off), so the thread is opened
 * again until the message shows: the same thing a person does by reopening the chat.
 */
export async function expectMessageArrives(person: Actor, conversationId: string, text: string): Promise<void> {
  await expect(async () => {
    await openConversation(person, conversationId);
    await expect(thread(person).getByText(text, { exact: false }).first()).toBeVisible({ timeout: 2_000 });
  }).toPass({ timeout: 45_000, intervals: [1_000, 2_000, 3_000] });
}

/** Opens a list page again until a row mentioning `text` is there (notifications are written by the queue worker). */
export async function expectRowEventually(person: Actor, path: string, rows: () => Locator): Promise<void> {
  await expect(async () => {
    await person.goto(path);
    await expect(rows().first()).toBeVisible({ timeout: 3_000 });
  }).toPass({ timeout: 60_000, intervals: [1_500, 3_000, 5_000] });
}

/** Opens a notifications list and waits until it has rendered: the "select all" box only exists once the list has loaded. */
export async function openNotifications(person: Actor, path: string): Promise<void> {
  await person.goto(path);
  await expect(person.page.getByRole('checkbox', { name: person.tr('notifications.select_all') })).toBeVisible();
}

/** A notification card of the notifications page that mentions the ad. */
export function notificationAbout(person: Actor, adTitle: string): Locator {
  return person.page.locator('article').filter({ hasText: adTitle });
}

export function trFor(person: Actor, key: string, vars?: Record<string, string | number>): string {
  return tr(person.locale, key, vars);
}

/* ── A small photo ───────────────────────────────────────────────────────── */

const CRC_TABLE = Array.from({ length: 256 }, (_, n) => {
  let c = n;
  for (let k = 0; k < 8; k += 1) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
  return c >>> 0;
});

function crc32(bytes: Buffer): number {
  let c = 0xffffffff;
  for (const byte of bytes) c = CRC_TABLE[(c ^ byte) & 0xff] ^ (c >>> 8);
  return (c ^ 0xffffffff) >>> 0;
}

function chunk(type: string, data: Buffer): Buffer {
  const head = Buffer.alloc(4);
  head.writeUInt32BE(data.length);
  const body = Buffer.concat([Buffer.from(type, 'ascii'), data]);
  const tail = Buffer.alloc(4);
  tail.writeUInt32BE(crc32(body));
  return Buffer.concat([head, body, tail]);
}

/** A real, decodable PNG (a colour gradient), generated here so no binary file is kept in the repository. */
export function gradientPng(width = 640, height = 400): Buffer {
  const header = Buffer.alloc(13);
  header.writeUInt32BE(width, 0);
  header.writeUInt32BE(height, 4);
  header.writeUInt8(8, 8); // bit depth
  header.writeUInt8(2, 9); // RGB
  const rows: Buffer[] = [];
  for (let y = 0; y < height; y += 1) {
    const row = Buffer.alloc(1 + width * 3);
    for (let x = 0; x < width; x += 1) {
      row[1 + x * 3] = Math.round((x / width) * 255);
      row[2 + x * 3] = Math.round((y / height) * 255);
      row[3 + x * 3] = 160;
    }
    rows.push(row);
  }
  return Buffer.concat([
    Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]),
    chunk('IHDR', header),
    chunk('IDAT', deflateSync(Buffer.concat(rows))),
    chunk('IEND', Buffer.alloc(0)),
  ]);
}
