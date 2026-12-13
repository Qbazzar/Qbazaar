import fs from 'node:fs';
import path from 'node:path';
import { randomBytes, randomInt } from 'node:crypto';

import { expect } from '@playwright/test';

import { API_URL, EVIDENCE_DIR, WEB_URL } from './env';
import { tr, trPattern, type Locale } from './i18n';
import type { Actor } from './scenario';
import { eventually, logSince, sqlScalar, type LogMark } from './stack';

/** A person created for one run of one scenario. The password is random and never printed. */
export interface FreshPerson {
  fullName: string;
  email: string;
  phone: string;
  password: string;
}

/** Meets the sign-up rules: upper, lower, number and symbol, at least 8 characters. */
export function strongPassword(): string {
  return `Aa1!${randomBytes(8).toString('hex')}`;
}

/** A new Qatari mobile number that no account uses yet (+974 6xxxxxxx; the seeded accounts avoid that block). */
export function freshPhone(): string {
  for (;;) {
    const phone = `+9746${String(randomInt(0, 10_000_000)).padStart(7, '0')}`;
    if (sqlScalar(`SELECT COUNT(*) FROM users WHERE phone = '${phone}'`) === '0') return phone;
  }
}

export function freshPerson(tag: string): FreshPerson {
  const suffix = randomBytes(4).toString('hex');
  return {
    fullName: `Acceptance ${tag} ${suffix}`,
    email: `${tag}-${suffix}@acceptance.invalid`.toLowerCase(),
    phone: freshPhone(),
    password: strongPassword(),
  };
}

/** The 8 digits typed in the phone field (the +974 prefix is fixed by the form). */
export function localDigits(phone: string): string {
  return phone.replace('+974', '');
}

/** Creates the account through the API (set-up only), unverified phone, no session in any browser. */
export async function registerViaApi(person: FreshPerson, language: Locale): Promise<void> {
  const response = await fetch(`${API_URL}/api/v1/auth/register`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    body: JSON.stringify({
      full_name: person.fullName,
      email: person.email,
      phone: person.phone,
      password: person.password,
      account_type: 'private',
      language,
      accepted_terms: true,
    }),
  });
  if (response.status !== 201 && response.status !== 200) {
    throw new Error(`API sign-up answered ${response.status}: ${(await response.text()).slice(0, 300)}`);
  }
}

/** Fills the sign-in form that is already open and sends it. */
export async function submitSignInForm(actor: Actor, identifier: string, password: string): Promise<void> {
  await actor.page.locator('input[autocomplete="username"]').fill(identifier);
  await actor.page.locator('input[type="password"]').fill(password);
  await actor.page.getByRole('button', { name: actor.tr('auth.login.submit'), exact: true }).click();
}

/** Types a six digit code into the six boxes (focus selects a box, so typing also replaces a wrong code). */
export async function typeCode(actor: Actor, code: string): Promise<void> {
  const boxes = actor.page.getByRole('group', { name: actor.tr('auth.verify_otp.code_label') });
  await expect(boxes).toBeVisible();
  const inputs = boxes.locator('input');
  // The boxes are disabled while the page sends the previous code; typing into them then loses digits.
  for (let index = 0; index < 6; index += 1) await expect(inputs.nth(index)).toBeEnabled();
  // The page submits as soon as six digits are in the boxes, so typing over an old full code would send mixed codes; empty them first.
  for (let index = 0; index < 6; index += 1) await inputs.nth(index).fill('');
  await inputs.first().click();
  await actor.page.keyboard.type(code);
}

/** The code with its last digit changed, so it is certainly not the one that was sent. */
export function wrongCodeFor(code: string): string {
  const last = Number(code.at(-1));
  return `${code.slice(0, 5)}${(last + 1) % 10}`;
}

/** Signs out through the menu a person really uses: the avatar menu on a desktop, the drawer on a phone. */
export async function signOutViaMenu(actor: Actor, phone: boolean): Promise<void> {
  if (phone) {
    await actor.page.getByRole('button', { name: actor.tr('layout.menu.open') }).click();
  } else {
    await actor.page.getByRole('link', { name: trPattern(actor.locale, 'layout.header.account_named') }).first().hover();
  }
  actor.markSignedOut();
  await actor.page.getByRole('button', { name: actor.tr('layout.menu.log_out') }).first().click();
}

/** Mail bodies are quoted-printable in the log: undo the soft line breaks and =XX escapes. */
export function decodeQuotedPrintable(text: string): string {
  return text
    .replace(/=\r?\n/g, '')
    .replace(/=([0-9A-F]{2})/g, (_, hex: string) => String.fromCharCode(parseInt(hex, 16)));
}

/** Arabic mail bodies may be written as base64 instead of quoted-printable: decode those parts too, so the link can be read. */
export function decodeMailLog(raw: string): string {
  const base64Parts = [...raw.matchAll(/Content-Transfer-Encoding: base64\r?\n(?:[A-Za-z-]+: [^\n]*\r?\n)*\r?\n([A-Za-z0-9+\/=\r\n]+)/gi)];
  const decoded = base64Parts.map((match) => Buffer.from(match[1].replace(/\s+/g, ''), 'base64').toString('utf8'));
  return [decodeQuotedPrintable(raw), ...decoded].join('\n');
}

/** The token of the reset link of the last password-reset mail written to the log after `mark` for this address. */
export function resetTokenSince(mark: LogMark, email: string): string | null {
  const text = decodeMailLog(logSince(mark)).replace(/&amp;/g, '&');
  const mail = email.toLowerCase();
  let found: string | null = null;
  for (const match of text.matchAll(/reset-password\?token=([A-Za-z0-9]+)&email=([^&\s"'<>)\]]+)/g)) {
    if (decodeURIComponent(match[2]).toLowerCase() === mail) found = match[1];
  }
  return found;
}

/** Keeps the mail part of the log (tokens, codes and long strings masked) so a missing link can be inspected afterwards. */
function saveMailExcerpt(raw: string): void {
  const dir = path.join(EVIDENCE_DIR, 'debug');
  fs.mkdirSync(dir, { recursive: true });
  const masked = raw.replace(/[A-Za-z0-9%_-]{40,}/g, '***').replace(/(?<!\d)\d{6}(?!\d)/g, '[code]');
  fs.writeFileSync(path.join(dir, `reset-mail-log-${Date.now()}.txt`), masked.slice(-20_000));
}

/** What the log shows when no reset link turned up, so a failure says where the mail got lost (no token is printed). */
function resetMailDiagnosis(mark: LogMark, email: string): string {
  const raw = logSince(mark);
  saveMailExcerpt(raw);
  const text = decodeMailLog(raw);
  const encodings = [...new Set([...raw.matchAll(/Content-Transfer-Encoding: (\S+)/gi)].map((match) => match[1].toLowerCase()))].join(',');
  const errors = text.split('\n').filter((line) => /\.(ERROR|CRITICAL)\b|Exception/.test(line)).slice(0, 5);
  const facts = [
    `mail encodings: ${encodings || 'none'}`,
    `address in log: ${text.toLowerCase().includes(email.toLowerCase())}`,
    `reset mails in log: ${(text.match(/Reset your QBazaar password|reset-password\?token=/g) ?? []).length}`,
    `failed jobs: ${sqlScalar('SELECT COUNT(*) FROM failed_jobs')}`,
    `waiting jobs: ${sqlScalar('SELECT COUNT(*) FROM jobs')}`,
  ];
  return `${facts.join('; ')}; errors: ${errors.map((line) => line.slice(0, 200).replace(/[A-Za-z0-9]{40,}/g, '***')).join(' | ') || 'none'}`;
}

export async function waitForResetToken(mark: LogMark, email: string): Promise<string> {
  try {
    return await eventually(() => resetTokenSince(mark, email), 'the password reset link in the local mail log', 60_000);
  } catch (error) {
    throw new Error(`${(error as Error).message} (${resetMailDiagnosis(mark, email)})`);
  }
}

export function resetLink(token: string, email: string): string {
  return `${WEB_URL}/reset-password?token=${encodeURIComponent(token)}&email=${encodeURIComponent(email)}`;
}

/** Makes the active, unused code of a phone count as expired (a day in the past, whatever the time zone). */
export function expireActiveCode(phone: string): void {
  sqlScalar(`UPDATE otp_codes SET expires_at = NOW() - INTERVAL 1 DAY WHERE recipient = '${phone}' AND used_at IS NULL; SELECT ROW_COUNT()`);
}

export function phoneIsVerified(phone: string): boolean {
  return sqlScalar(`SELECT phone_verified FROM users WHERE phone = '${phone}'`) === '1';
}

export { tr };
