import type { ReactNode } from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/api/ads', () => ({ getAd: vi.fn() }));

import { getAd } from '@/lib/api/ads';
import { ApiClientError } from '@/lib/api/auth';
import type { Ad, User } from '@/lib/api/types';
import { useAuthStore } from '@/store/auth';

import { adKeys } from './ads-keys';
import { useAdQuery } from './ads';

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
