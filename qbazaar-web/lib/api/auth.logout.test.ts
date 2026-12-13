import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { api } from '@/lib/api/client';
import { login, logout, refresh } from '@/lib/api/auth';
import { useAuthStore } from '@/store/auth';

const token = { access_token: 'NEW', token_type: 'Bearer', expires_in: 900 };

let landRefresh: ((response: Response) => void) | undefined;
let sessionCalls: string[];

/** The refresh route answers when the test says so; the session route at once. */
function stubRoutes() {
  sessionCalls = [];
  vi.stubGlobal(
    'fetch',
    vi.fn((url: string, init?: RequestInit) => {
      if (url === '/api/auth/session') {
        sessionCalls.push(init?.method ?? 'GET');
        return Promise.resolve(new Response(null, { status: 204 }));
      }
      return new Promise<Response>((resolve) => (landRefresh = resolve));
    }),
  );
}

function bearers(post: { mock: { calls: unknown[][] } }): string[] {
  return post.mock.calls.map((call) => (call[2] as { headers: { Authorization: string } }).headers.Authorization);
}

beforeEach(() => {
  vi.useFakeTimers();
  useAuthStore.setState({ user: null, accessToken: null });
  stubRoutes();
});

async function flush(): Promise<void> {
  for (let i = 0; i < 5; i++) await vi.advanceTimersByTimeAsync(0);
}

afterEach(async () => {
  // Let a refresh the test left running finish, so the next test starts clean.
  landRefresh?.(new Response(null, { status: 204 }));
  await flush();
  vi.useRealTimers();
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
});

describe('logout()', () => {
  it('ends the session with the given token and clears the cookie', async () => {
    const post = vi.spyOn(api, 'post').mockResolvedValue({ status: 204 });

    await logout('OLD');

    expect(bearers(post)).toEqual(['Bearer OLD']);
    expect(sessionCalls).toEqual(['DELETE']);
  });

  it('uses the new token when a running refresh lands within the wait', async () => {
    const post = vi.spyOn(api, 'post').mockResolvedValue({ status: 204 });
    const refreshing = refresh();

    const done = logout('OLD');
    landRefresh?.(Response.json({ success: true, data: { token } }));
    await done;
    await refreshing;

    expect(bearers(post)).toEqual(['Bearer NEW']);
    // At once, and again because the refresh landed meanwhile.
    expect(sessionCalls).toEqual(['DELETE', 'DELETE']);
  });

  it('does not wait more than a few seconds for a refresh that is still running', async () => {
    const post = vi.spyOn(api, 'post').mockResolvedValue({ status: 204 });
    void refresh();

    const done = logout('OLD');
    await vi.advanceTimersByTimeAsync(2900);
    expect(post).not.toHaveBeenCalled();
    await vi.advanceTimersByTimeAsync(200);
    await done;

    expect(bearers(post)).toEqual(['Bearer OLD']);
    expect(sessionCalls).toEqual(['DELETE']);
  });

  it('ends a session that lands late and clears the cookie again', async () => {
    const post = vi.spyOn(api, 'post').mockResolvedValue({ status: 204 });
    void refresh();

    const done = logout('OLD');
    await vi.advanceTimersByTimeAsync(3100);
    await done;
    landRefresh?.(Response.json({ success: true, data: { token } }));
    await flush();

    expect(bearers(post)).toEqual(['Bearer OLD', 'Bearer NEW']);
    expect(sessionCalls).toEqual(['DELETE', 'DELETE']);
  });

  it('clears the cookie at once, before waiting for a running refresh', async () => {
    vi.spyOn(api, 'post').mockResolvedValue({ status: 204 });
    void refresh();

    void logout('OLD');
    await flush();

    expect(sessionCalls).toEqual(['DELETE']);
  });

  it('keeps the cookie of a sign-in that happened while sign-out waited, even before the store is filled', async () => {
    const signedIn = { success: true, data: { user: { id: 'u2' }, tokens: { access_token: 'AT2', refresh_token: 'RT2', token_type: 'Bearer', expires_in: 900 } } };
    vi.spyOn(api, 'post').mockImplementation((async (url: string) =>
      url.includes('login') ? { status: 200, data: signedIn } : { status: 204 }) as never);
    void refresh();

    const out = logout('OLD');
    const signIn = login({ identifier: 'a@b.qa', password: 'x' });
    await vi.advanceTimersByTimeAsync(3100);
    await out;
    await signIn;
    landRefresh?.(Response.json({ success: true, data: { token } }));
    await flush();

    // Cleared at once, then only the new session's cookie was written.
    expect(sessionCalls).toEqual(['DELETE', 'POST']);
  });

  it('writes a new sign-in cookie only after a refresh still running has landed', async () => {
    const signedIn = { success: true, data: { user: { id: 'u2' }, tokens: { access_token: 'AT2', refresh_token: 'RT2', token_type: 'Bearer', expires_in: 900 } } };
    vi.spyOn(api, 'post').mockResolvedValue({ status: 200, data: signedIn });
    void refresh();

    const signIn = login({ identifier: 'a@b.qa', password: 'x' });
    await flush();
    expect(sessionCalls).toEqual([]);

    landRefresh?.(Response.json({ success: true, data: { token } }));
    await signIn;

    expect(sessionCalls).toEqual(['POST']);
  });

  it('still ends the late session when the old token was already deleted (401)', async () => {
    const post = vi
      .spyOn(api, 'post')
      .mockRejectedValueOnce({ isAxiosError: true, response: { status: 401 } })
      .mockResolvedValue({ status: 204 });
    void refresh();

    const done = logout('OLD');
    await vi.advanceTimersByTimeAsync(3100);
    await done;
    landRefresh?.(Response.json({ success: true, data: { token } }));
    await flush();

    expect(bearers(post)).toEqual(['Bearer OLD', 'Bearer NEW']);
  });

  it('leaves the cookie alone when someone else signed in before the late refresh landed', async () => {
    vi.spyOn(api, 'post').mockResolvedValue({ status: 204 });
    void refresh();

    const done = logout('OLD');
    await vi.advanceTimersByTimeAsync(3100);
    await done;
    useAuthStore.setState({ accessToken: 'OTHER' });
    landRefresh?.(Response.json({ success: true, data: { token } }));
    await flush();

    expect(sessionCalls).toEqual(['DELETE']);
  });
});

describe('refresh() time limit', () => {
  it('gives up on a request that never answers and counts it as temporary', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn((_url: string, init?: RequestInit) =>
        new Promise<Response>((_resolve, reject) => {
          init?.signal?.addEventListener('abort', () => reject(new Error('aborted')));
        }),
      ),
    );

    const pending = refresh();
    await vi.runAllTimersAsync();

    expect(await pending).toEqual({ status: 'unavailable' });
  });
});
