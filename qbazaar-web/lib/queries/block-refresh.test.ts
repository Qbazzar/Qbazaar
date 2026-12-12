import { QueryClient } from '@tanstack/react-query';
import { describe, expect, it, vi } from 'vitest';

import { refreshAfterBlockChange } from './block-refresh';

describe('refreshAfterBlockChange', () => {
  it('invalidates every query that shows another user\'s content', () => {
    const client = new QueryClient();
    const spy = vi.spyOn(client, 'invalidateQueries').mockResolvedValue();

    refreshAfterBlockChange(client);

    const keys = spy.mock.calls.map(([filters]) => filters?.queryKey);
    expect(keys).toEqual(
      expect.arrayContaining([
        ['account', 'blocked-users'],
        ['ads'],
        ['search'],
        ['home'],
        ['users'],
        ['favorites'],
        ['messaging'],
      ]),
    );
  });

  it('refreshes the server-rendered pages when it gets a router', () => {
    const refresh = vi.fn();

    refreshAfterBlockChange(new QueryClient(), { refresh });

    expect(refresh).toHaveBeenCalledOnce();
  });
});
