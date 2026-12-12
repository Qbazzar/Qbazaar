import { QueryClient } from '@tanstack/react-query';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';

import { useAuthStore } from '@/store/auth';

import { clearCacheWhenAccountEnds } from './account-cache';

const alice = { id: 'u1', full_name: 'Alice' } as never;
const bob = { id: 'u2', full_name: 'Bob' } as never;

let client: QueryClient;
let stop: () => void;

beforeEach(() => {
  useAuthStore.setState({ user: null, accessToken: null });
  client = new QueryClient();
  client.setQueryData(['favorites', 'list'], { data: ['mine'] });
  stop = clearCacheWhenAccountEnds(client);
});

afterEach(() => stop());

describe('clearCacheWhenAccountEnds', () => {
  it('keeps the cache when a guest signs in', () => {
    useAuthStore.setState({ user: alice, accessToken: 'a' });

    expect(client.getQueryData(['favorites', 'list'])).toBeDefined();
  });

  it('keeps the cache while the same account refreshes its token or profile', () => {
    useAuthStore.setState({ user: alice, accessToken: 'a' });
    useAuthStore.setState({ user: { ...alice, full_name: 'Alice B' } as never, accessToken: 'b' });

    expect(client.getQueryData(['favorites', 'list'])).toBeDefined();
  });

  it('empties the cache on sign-out', () => {
    useAuthStore.setState({ user: alice, accessToken: 'a' });
    useAuthStore.getState().clearAuth();

    expect(client.getQueryData(['favorites', 'list'])).toBeUndefined();
  });

  it('empties the cache when another account takes over in the same tab', () => {
    useAuthStore.setState({ user: alice, accessToken: 'a' });
    useAuthStore.setState({ user: bob, accessToken: 'b' });

    expect(client.getQueryData(['favorites', 'list'])).toBeUndefined();
  });
});
