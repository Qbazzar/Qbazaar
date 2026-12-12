import { describe, expect, it } from 'vitest';

import ar from '@/i18n/ar.json';
import en from '@/i18n/en.json';

// At launch there is no online payment gateway: the buyer pays the seller in cash at handover and QBazaar never holds money.
const BANNED: ReadonlyArray<readonly [string, RegExp]> = [
  ['Safe Pay', /safe\s?pay/i],
  ['escrow', /escrow/i],
  ['buyer protection', /buyer\s+protection/i],
  ['payment successful', /payment\s+successful/i],
  ['PayPal', /paypal/i],
  ['Apple Pay', /apple\s?pay/i],
  ['Google Pay', /google\s?pay/i],
  ['credit or debit card', /\b(credit|debit)\s+card/i],
  ['card payment', /\bpay(ing)?\s+(by|with)\s+(a\s+)?card/i],
  ['Visa or Mastercard', /\b(visa|mastercard)\b/i],
  ['الدفع الآمن', /الدفع\s+الآمن/],
  ['حماية المشتري', /حماية\s+المشتري/],
  ['تم الدفع بنجاح', /تم\s+الدفع\s+بنجاح/],
  ['ضمان', /ضمان/],
  ['بطاقة ائتمان', /بطاقة\s+(ائتمان|مصرفية|بنكية)/],
];

function leaves(node: unknown, path = ''): Array<[string, string]> {
  if (typeof node === 'string') return [[path, node]];
  if (typeof node !== 'object' || node === null) return [];
  return Object.entries(node).flatMap(([key, value]) => leaves(value, path ? `${path}.${key}` : key));
}

function offences(catalog: unknown): string[] {
  return leaves(catalog).flatMap(([path, text]) =>
    BANNED.filter(([, pattern]) => pattern.test(text)).map(([label]) => `${path} mentions "${label}"`),
  );
}

describe('honest payment copy', () => {
  it('English text never claims a payment feature QBazaar does not offer', () => {
    expect(offences(en)).toEqual([]);
  });

  it('Arabic text never claims a payment feature QBazaar does not offer', () => {
    expect(offences(ar)).toEqual([]);
  });
});
