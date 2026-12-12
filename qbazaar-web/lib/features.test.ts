import { describe, expect, it } from 'vitest';

import { isPaymentsPath, notificationTarget, parsePaymentsFlag } from './features';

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
