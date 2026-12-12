import { beforeEach, describe, expect, it, vi } from 'vitest';

const getPaymentsEnabled = vi.hoisted(() => vi.fn());
const redirect = vi.hoisted(() => vi.fn());
vi.mock('@/lib/features-server', () => ({ getPaymentsEnabled }));
vi.mock('next/navigation', () => ({ redirect }));

import PushLinkPage from './page';

const open = async (to: string | string[] | undefined, payments: boolean) => {
  getPaymentsEnabled.mockResolvedValue(payments);
  await PushLinkPage({ searchParams: Promise.resolve({ to }) });
};

beforeEach(() => vi.clearAllMocks());

describe('the push link page', () => {
  it('opens the wallet page of a push while payments are on', async () => {
    await open('/account/wallet/settlements', true);

    expect(redirect).toHaveBeenCalledWith('/account/wallet/settlements');
  });

  it('opens the ad for a promote push and the notifications for a wallet push while payments are off', async () => {
    await open('/account/ads/01J9/promote', false);
    await open('/account/wallet', false);

    expect(redirect).toHaveBeenNthCalledWith(1, '/ads/01J9');
    expect(redirect).toHaveBeenNthCalledWith(2, '/account/notifications');
  });

  it.each(['//evil.example', 'https://evil.example', '/\\evil.example', '/\t/evil.example', '/\n/evil.example', undefined])(
    'never sends anyone to another site (%j)',
    async (to) => {
      await open(to, true);

      expect(redirect).toHaveBeenCalledWith('/');
    },
  );
});
