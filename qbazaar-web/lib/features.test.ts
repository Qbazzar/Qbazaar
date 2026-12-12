import { describe, expect, it } from 'vitest';

import { isPaymentsPath, notificationTarget, parsePaymentsFlag, pushTarget, safeLocalPath } from './features';

describe('the payments switch', () => {
  it('is on only when the API says payments is true', () => {
    expect(parsePaymentsFlag({ features: { payments: true } })).toBe(true);
  });

  it.each([
    ['a missing field', {}],
    ['no features block', { site_name: 'QBazaar' }],
    ['false', { features: { payments: false } }],
    ['a string', { features: { payments: 'true' } }],
    ['a number', { features: { payments: 1 } }],
    ['null', null],
    ['an error answer', undefined],
  ])('is off for %s', (_label, data) => {
    expect(parsePaymentsFlag(data)).toBe(false);
  });
});

describe('the pages that exist only with payments', () => {
  it.each(['/account/wallet', '/account/wallet/bank-accounts', '/account/wallet/settlements', '/account/wallet/withdrawals', '/account/promotions', '/account/ads/01J9/promote'])(
    '%s is one of them',
    (path) => expect(isPaymentsPath(path)).toBe(true),
  );

  it.each(['/account', '/account/ads', '/account/ads/01J9/edit', '/account/orders', '/account/orders/01J9', '/checkout/01J9', '/account/walletx'])(
    '%s is not',
    (path) => expect(isPaymentsPath(path)).toBe(false),
  );
});

describe('where a notification opens', () => {
  it('keeps every link while payments are on', () => {
    expect(notificationTarget('/account/wallet', true)).toBe('/account/wallet');
  });

  it('keeps a link to the order or the ad while payments are off', () => {
    expect(notificationTarget('/account/orders/01J9', false)).toBe('/account/orders/01J9');
    expect(notificationTarget('/ads/01J9', false)).toBe('/ads/01J9');
  });

  it('opens nothing for a wallet or promotions link while payments are off', () => {
    expect(notificationTarget('/account/wallet/settlements', false)).toBeNull();
    expect(notificationTarget('https://qbazaar.qa/account/promotions?x=1', false)).toBeNull();
  });

  it('opens the ad instead of its promote page while payments are off', () => {
    expect(notificationTarget('/account/ads/01J9/promote?type=featured', false)).toBe('/ads/01J9');
  });

  it('has no target when the notification has no link', () => {
    expect(notificationTarget(null, false)).toBeNull();
  });
});

describe('where a delivered push opens', () => {
  it('keeps the link while payments are on', () => {
    expect(pushTarget('/account/wallet', true)).toBe('/account/wallet');
  });

  it('turns a promote link into the ad and a wallet or promotions link into the notifications while off', () => {
    expect(pushTarget('/account/ads/01J9/promote', false)).toBe('/ads/01J9');
    expect(pushTarget('/account/wallet/settlements', false)).toBe('/account/notifications');
    expect(pushTarget('/account/promotions', false)).toBe('/account/notifications');
  });

  it('leaves every other link alone while off', () => {
    expect(pushTarget('/account/orders/01J9', false)).toBe('/account/orders/01J9');
  });
});

describe('safeLocalPath', () => {
  it.each(['/account/wallet', '/ads/1?x=2'])('keeps %s', (path) => {
    expect(safeLocalPath(path)).toBe(path);
  });

  it.each(['//evil.example', 'https://evil.example', '/\\evil.example', '', undefined, 42])('turns %s into the home page', (value) => {
    expect(safeLocalPath(value)).toBe('/');
  });
});
