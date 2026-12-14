import type { ReactNode } from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/api/ads', () => ({ getAd: vi.fn(), markSold: vi.fn(), updateAd: vi.fn() }));

import { getAd, markSold, updateAd } from '@/lib/api/ads';
import { ApiClientError } from '@/lib/api/auth';
import type { Ad, User } from '@/lib/api/types';
import { useAuthStore } from '@/store/auth';

import { adKeys } from './ads-keys';
import { useAdQuery, useMarkSoldMutation, useUpdateAdMutation } from './ads';

const serverCopy = { id: 'a', title: 'Guest copy' } as Ad;

function wrapperFor(client: QueryClient) {
  return function Wrapper({ children }: { children: ReactNode }) {
    return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
  };
}

beforeEach(() => {
  vi.clearAllMocks();
  useAuthStore.setState({ user: null, accessToken: null, isHydrated: true });
});

describe('useAdQuery', () => {
  it('keeps the guest copy and the viewer copy of an ad apart', async () => {
    const client = new QueryClient();
    vi.mocked(getAd).mockResolvedValueOnce(serverCopy).mockResolvedValue({ id: 'a', title: 'Viewer copy' } as Ad);
    const { result } = renderHook(() => useAdQuery('a', serverCopy), { wrapper: wrapperFor(client) });
    await waitFor(() => expect(getAd).toHaveBeenCalledTimes(1));

    act(() => useAuthStore.setState({ user: { id: 'u1' } as User, accessToken: 't' }));

    await waitFor(() => expect(result.current.data?.title).toBe('Viewer copy'));
    expect(client.getQueryData(adKeys.viewerDetail('a', 'u1'))).toMatchObject({ title: 'Viewer copy' });
    expect(client.getQueryData(adKeys.viewerDetail('a', 'guest'))).toEqual(serverCopy);
  });

  it('is found by the key an invalidation uses for every viewer', () => {
    const client = new QueryClient();
    client.setQueryData(adKeys.viewerDetail('a', 'u1'), serverCopy);

    expect(client.getQueryCache().findAll({ queryKey: adKeys.detail('a') })).toHaveLength(1);
  });

  it('asks once for an ad the API says does not exist', async () => {
    const client = new QueryClient();
    vi.mocked(getAd).mockRejectedValue(new ApiClientError({ status: 404, code: 'NOT_FOUND', messageKey: 'x', message: 'x' }));
    const { result } = renderHook(() => useAdQuery('gone'), { wrapper: wrapperFor(client) });

    await waitFor(() => expect(result.current.isError).toBe(true));

    expect(getAd).toHaveBeenCalledTimes(1);
  });
});

describe('what the ad mutations save', () => {
  async function pageShows(client: QueryClient, saved: Ad, run: () => Promise<unknown>) {
    useAuthStore.setState({ user: { id: 'u1' } as User, accessToken: 't' });
    vi.mocked(getAd).mockResolvedValue({ id: 'a', status: 'active' } as Ad);
    const page = renderHook(() => useAdQuery('a'), { wrapper: wrapperFor(client) });
    await waitFor(() => expect(page.result.current.data?.status).toBe('active'));
    vi.mocked(getAd).mockClear();

    await act(run);

    await waitFor(() => expect(page.result.current.data).toEqual(saved));
  }

  it('shows an ad marked sold to the page that reads the viewer copy', async () => {
    const saved = { id: 'a', status: 'sold' } as Ad;
    vi.mocked(markSold).mockResolvedValue(saved);
    const client = new QueryClient();
    const { result } = renderHook(() => useMarkSoldMutation(), { wrapper: wrapperFor(client) });

    await pageShows(client, saved, () => result.current.mutateAsync('a'));
  });

  it('shows an edited ad to the page that reads the viewer copy', async () => {
    const saved = { id: 'a', status: 'active', title: 'Edited' } as Ad;
    vi.mocked(updateAd).mockResolvedValue(saved);
    const client = new QueryClient();
    const { result } = renderHook(() => useUpdateAdMutation(), { wrapper: wrapperFor(client) });

    await pageShows(client, saved, () => result.current.mutateAsync({ id: 'a', payload: {} }));
  });

  it('keeps the owner-only answer out of the guest copy on the device', async () => {
    const guestAd = { id: 'a', status: 'active' } as Ad;
    const saved = { id: 'a', status: 'sold', rejection_reason: 'owner only' } as unknown as Ad;
    vi.mocked(markSold).mockResolvedValue(saved);
    const client = new QueryClient();
    client.setQueryData(adKeys.viewerDetail('a', 'guest'), guestAd);
    useAuthStore.setState({ user: { id: 'u1' } as User, accessToken: 't' });
    const { result } = renderHook(() => useMarkSoldMutation(), { wrapper: wrapperFor(client) });

    await act(() => result.current.mutateAsync('a'));

    expect(client.getQueryData(adKeys.viewerDetail('a', 'u1'))).toEqual(saved);
    expect(client.getQueryData(adKeys.viewerDetail('a', 'guest'))).toEqual(guestAd);
    expect(client.getQueryState(adKeys.viewerDetail('a', 'guest'))?.isInvalidated).toBe(true);
  });

  it('stores the answer under the viewer who started it, even after a sign-out', async () => {
    let finish: (ad: Ad) => void = () => {};
    vi.mocked(markSold).mockReturnValue(new Promise<Ad>((resolve) => (finish = resolve)));
    const saved = { id: 'a', status: 'sold', rejection_reason: 'owner only' } as unknown as Ad;
    const client = new QueryClient();
    useAuthStore.setState({ user: { id: 'u1' } as User, accessToken: 't' });
    const { result } = renderHook(() => useMarkSoldMutation(), { wrapper: wrapperFor(client) });

    let running: Promise<unknown> = Promise.resolve();
    act(() => {
      running = result.current.mutateAsync('a');
    });
    act(() => useAuthStore.setState({ user: null, accessToken: null }));
    await act(async () => {
      finish(saved);
      await running;
    });

    expect(client.getQueryData(adKeys.viewerDetail('a', 'u1'))).toEqual(saved);
    expect(client.getQueryData(adKeys.viewerDetail('a', 'guest'))).toBeUndefined();
  });
});
