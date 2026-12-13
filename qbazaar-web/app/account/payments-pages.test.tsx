import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const fetchApiData = vi.hoisted(() => vi.fn());
vi.mock('@/lib/seo', () => ({ fetchApiData }));
vi.mock('next/navigation', () => ({
  notFound: () => {
    throw new Error('NEXT_NOT_FOUND');
  },
}));
vi.mock('@/components/wallet/WalletView', () => ({ WalletView: () => null }));
vi.mock('@/components/wallet/BankAccountsView', () => ({ BankAccountsView: () => null }));
vi.mock('@/components/wallet/SettlementView', () => ({ SettlementView: () => null }));
vi.mock('@/components/wallet/WithdrawalView', () => ({ WithdrawalView: () => null }));
vi.mock('@/components/promotions/PromotionsView', () => ({ PromotionsView: () => null }));
vi.mock('@/components/promotions/PromoteAdView', () => ({ PromoteAdView: () => null }));

import PromotePage from './ads/[id]/promote/page';
import PromotionsPage from './promotions/page';
import WalletPage from './wallet/page';
import BankAccountsPage from './wallet/bank-accounts/page';
import SettlementPage from './wallet/settlements/page';
import WithdrawalPage from './wallet/withdrawals/page';

const promoteProps = { params: Promise.resolve({ id: '01J9' }), searchParams: Promise.resolve({}) };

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
