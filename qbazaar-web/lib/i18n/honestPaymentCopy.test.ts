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
  ['guarantee', /guarantee/i],
  ['protection', /\bprotect(ed|ion|s)?\b/i],
  ['secure', /\bsecur(e|ely)\b/i],
  ['multiplier', /\b\d+\s?x\b|\d+\s*ضعف|أضعاف/i],
  ['instant money', /instant(ly)?\s+(pay|payout|refund|money|transfer)|(دفع|تحويل|استرداد|أرباح)\s+فوري/i],
  ['payment received', /payment\s+received|تم\s+استلام\s+الدفع/i],
  ['trusted by', /trusted\s+by|الملايين/i],
  ['حماية / محمي', /حماية|محمي/],
  ['آمن', /آمن|بأمان/],
];

// Keys where a flagged word is true: each one says why. Anything new that trips a pattern must be reworded or added here with a reason.
const ALLOWED: Readonly<Record<string, string>> = {
  'auth.reset_password.subtitle': 'account security: a stronger password protects the login, not a payment',
  'account.nav.data_protection': 'data protection (privacy) page title',
  'account.security.subtitle': 'account security advice about the login',
  'account.data.export.body': 'the data export link is a signed, expiring download',
  'layout.footer.links.youth_protection': 'youth protection policy link',
  'reviews.comment_placeholder': 'asks reviewers to protect personal data, not a payment claim',
  'orders.bank.proof_hint': 'real payout: confirming the bank account belongs to the seller before a transfer',
};

function leaves(node: unknown, path = ''): Array<[string, string]> {
  if (typeof node === 'string') return [[path, node]];
  if (typeof node !== 'object' || node === null) return [];
  return Object.entries(node).flatMap(([key, value]) => leaves(value, path ? `${path}.${key}` : key));
}

function offences(catalog: unknown): string[] {
  return leaves(catalog).flatMap(([path, text]) =>
    ALLOWED[path] !== undefined
      ? []
      : BANNED.filter(([, pattern]) => pattern.test(text)).map(([label]) => `${path} mentions "${label}"`),
  );
}

describe('honest payment copy', () => {
  it('only allows keys that exist and explains each', () => {
    const known = new Set(leaves(en).map(([path]) => path));
    for (const [key, reason] of Object.entries(ALLOWED)) {
      expect(known.has(key), key).toBe(true);
      expect(reason.length).toBeGreaterThan(10);
    }
  });

  it('English text never claims a payment feature QBazaar does not offer', () => {
    expect(offences(en)).toEqual([]);
  });

  it('Arabic text never claims a payment feature QBazaar does not offer', () => {
    expect(offences(ar)).toEqual([]);
  });
});
