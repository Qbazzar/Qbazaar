import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const fetchApiData = vi.hoisted(() => vi.fn());
vi.mock('@/lib/seo', () => ({ fetchApiData }));
vi.mock('next/navigation', () => ({
  notFound: () => {
    throw new Error('NEXT_NOT_FOUND');
  },
}));
vi.mock('@/lib/i18n/server', () => ({ resolveServerLocale: async () => 'en' }));
vi.mock('@/components/wallet/WalletView', () => ({ WalletView: () => null }));
vi.mock('@/components/wallet/BankAccountsView', () => ({ BankAccountsView: () => null }));
vi.mock('@/components/wallet/SettlementView', () => ({ SettlementView: () => null }));
vi.mock('@/components/wallet/WithdrawalView', () => ({ WithdrawalView: () => null }));
vi.mock('@/components/promotions/PromotionsView', () => ({ PromotionsView: () => null }));
vi.mock('@/components/promotions/PromoteAdView', () => ({ PromoteAdView: () => null }));

import * as PromoteModule from './ads/[id]/promote/page';
import * as PromotionsModule from './promotions/page';
import * as WalletModule from './wallet/page';
import * as BankAccountsModule from './wallet/bank-accounts/page';
import * as SettlementModule from './wallet/settlements/page';
import * as WithdrawalModule from './wallet/withdrawals/page';
import PromotePage, { generateMetadata as PromotePageMetadata } from './ads/[id]/promote/page';
import PromotionsPage, { generateMetadata as PromotionsPageMetadata } from './promotions/page';
import WalletPage, { generateMetadata as WalletPageMetadata } from './wallet/page';
import BankAccountsPage, { generateMetadata as BankAccountsPageMetadata } from './wallet/bank-accounts/page';
import SettlementPage, { generateMetadata as SettlementPageMetadata } from './wallet/settlements/page';
import WithdrawalPage, { generateMetadata as WithdrawalPageMetadata } from './wallet/withdrawals/page';

const promoteProps = { params: Promise.resolve({ id: '01J9' }), searchParams: Promise.resolve({}) };

const METADATA: Array<[string, () => Promise<{ title?: unknown }>]> = [
  ['/account/wallet', () => WalletPageMetadata()],
  ['/account/wallet/bank-accounts', () => BankAccountsPageMetadata()],
  ['/account/wallet/settlements', () => SettlementPageMetadata()],
  ['/account/wallet/withdrawals', () => WithdrawalPageMetadata()],
  ['/account/promotions', () => PromotionsPageMetadata()],
  ['/account/ads/{id}/promote', () => PromotePageMetadata()],
];

const PAGES: Array<[string, () => Promise<unknown>]> = [
  ['/account/wallet', () => WalletPage()],
  ['/account/wallet/bank-accounts', () => BankAccountsPage()],
  ['/account/wallet/settlements', () => SettlementPage()],
  ['/account/wallet/withdrawals', () => WithdrawalPage()],
  ['/account/promotions', () => PromotionsPage()],
  ['/account/ads/{id}/promote', () => PromotePage(promoteProps)],
];

// A failed answer is remembered for a few seconds; every test starts after that.
let now = Date.parse('2026-12-12T10:00:00Z');
beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'] });
  now += 60_000;
  vi.setSystemTime(now);
});
afterEach(() => vi.useRealTimers());

describe.each(PAGES)('%s', (_path, render) => {
  it('is the normal 404 page while payments are off', async () => {
    fetchApiData.mockResolvedValue({ features: { payments: false } });
    await expect(render()).rejects.toThrow('NEXT_NOT_FOUND');
  });

  it('is the normal 404 page when the API does not know the switch', async () => {
    fetchApiData.mockResolvedValue({});
    await expect(render()).rejects.toThrow('NEXT_NOT_FOUND');
  });

  it('is the normal 404 page when the API does not answer', async () => {
    fetchApiData.mockResolvedValue(null);
    await expect(render()).rejects.toThrow('NEXT_NOT_FOUND');
  });

  it('opens while payments are on', async () => {
    fetchApiData.mockResolvedValue({ features: { payments: true } });
    await expect(render()).resolves.toBeTruthy();
  });
});

describe.each(METADATA)('%s browser tab title', (_path, metadata) => {
  it('does not name the hidden feature while payments are off', async () => {
    fetchApiData.mockResolvedValue({ features: { payments: false } });
    await expect(metadata()).rejects.toThrow('NEXT_NOT_FOUND');
  });

  it('names the page while payments are on', async () => {
    fetchApiData.mockResolvedValue({ features: { payments: true } });
    const result = await metadata();
    expect(typeof result.title).toBe('string');
    expect(result.title).not.toBe('');
  });
});

// Static generation would wait for the settings request in the build, and the
// answer changes at run time anyway.
describe.each([
  ['/account/wallet', WalletModule],
  ['/account/wallet/bank-accounts', BankAccountsModule],
  ['/account/wallet/settlements', SettlementModule],
  ['/account/wallet/withdrawals', WithdrawalModule],
  ['/account/promotions', PromotionsModule],
  ['/account/ads/{id}/promote', PromoteModule],
])('%s', (_path, page) => {
  it('is rendered per request, never in the build', () => {
    expect(page.dynamic).toBe('force-dynamic');
  });
});
