import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

import { API_LOG } from './env';

/**
 * Reading the throwaway stack from the side: its database through the mysql client and its log file. This is how
 * one-time codes and reset links reach the tests, exactly as they reach a developer on a local machine: no real
 * SMS or email provider exists in this stack (log drivers only).
 */
const DB_NAME = process.env.ACCEPTANCE_DB_NAME ?? 'qbazaar_acceptance';

/** One value per line, tab separated columns, no header. Never call with text a user typed. */
export function sql(statement: string): string[][] {
  const out = execFileSync(
    'mysql',
    ['--protocol=tcp', '-h', '127.0.0.1', '-u', 'root', DB_NAME, '-N', '-B', '-e', statement],
    { encoding: 'utf8' },
  );
  return out
    .split('\n')
    .filter((line) => line.length > 0)
    .map((line) => line.split('\t'));
}

export function sqlScalar(statement: string): string | null {
  return sql(statement)[0]?.[0] ?? null;
}

/** A position in the API log: later reads only look at what the API wrote after this point. */
export interface LogMark {
  offset: number;
}

export function logMark(): LogMark {
  return { offset: fs.statSync(API_LOG).size };
}

export function logSince(mark: LogMark): string {
  const size = fs.statSync(API_LOG).size;
  if (size <= mark.offset) return '';
  const fd = fs.openSync(API_LOG, 'r');
  try {
    const buffer = Buffer.alloc(size - mark.offset);
    fs.readSync(fd, buffer, 0, buffer.length, mark.offset);
    return buffer.toString('utf8');
  } finally {
    fs.closeSync(fd);
  }
}

const ARABIC_INDIC = '٠١٢٣٤٥٦٧٨٩';

function toLatinDigits(text: string): string {
  return text.replace(/[٠-٩]/g, (digit) => String(ARABIC_INDIC.indexOf(digit)));
}

/** The six digits of the last SMS the log driver wrote after `mark`, or null. `purpose` is the OtpPurpose value. */
export function smsCodeSince(mark: LogMark, purpose?: string): string | null {
  const lines = logSince(mark).split('\n').filter((line) => line.includes('sms.log_driver'));
  const wanted = purpose ? lines.filter((line) => line.includes(`"purpose":"${purpose}"`)) : lines;
  const last = wanted.at(-1);
  if (!last) return null;
  const body = toLatinDigits(last.slice(last.indexOf('"body"')));
  return body.match(/(?<!\d)(\d{6})(?!\d)/)?.[1] ?? null;
}

/** Polls `read` until it returns a value (the queue worker sends codes a moment after the request). */
export async function eventually<T>(read: () => T | null | undefined, what: string, timeoutMs = 30_000): Promise<T> {
  const deadline = Date.now() + timeoutMs;
  for (;;) {
    const value = read();
    if (value !== null && value !== undefined) return value;
    if (Date.now() > deadline) throw new Error(`Timed out after ${timeoutMs / 1000}s waiting for ${what}`);
    await new Promise((resolve) => setTimeout(resolve, 500));
  }
}

/** Waits for a code sent by SMS after `mark`. */
export function waitForSmsCode(mark: LogMark, purpose?: string): Promise<string> {
  return eventually(() => smsCodeSince(mark, purpose), `the ${purpose ?? 'SMS'} code in the local API log`);
}

/** The text of the last mail the log mailer wrote after `mark` that contains `needle` (a reset link, a code). */
export function mailSince(mark: LogMark, needle: string | RegExp): string | null {
  const text = logSince(mark);
  const parts = text.split(/(?=Message-ID:|\nFrom: )/i);
  const hits = parts.filter((part) => (typeof needle === 'string' ? part.includes(needle) : needle.test(part)));
  return hits.at(-1) ?? null;
}

/**
 * Every scenario starts with empty throttles. The sign-in limit is five tries a minute per account (a product rule),
 * and a run signs the same accounts in many times, so the limiter store (the file cache of this throwaway stack)
 * is emptied between scenarios. A scenario about a limit still meets it: it triggers it inside its own body.
 */
export function resetThrottles(): void {
  const dir = process.env.ACCEPTANCE_API_DIR;
  if (!dir) throw new Error('ACCEPTANCE_API_DIR is not set');
  execFileSync('php', ['artisan', 'cache:clear'], { cwd: dir, stdio: 'ignore' });
}
