import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

type StateHandler = (states: { previous: string; current: string }) => void;

const built = vi.hoisted(() => ({ count: 0, disconnects: 0, throwOnDisconnect: false, handlers: [] as StateHandler[] }));

vi.mock('laravel-echo', () => ({
  default: class FakeEcho {
    connector = {
      pusher: {
        connection: {
          state: 'connecting',
          bind: (_event: string, cb: StateHandler) => built.handlers.push(cb),
          unbind: (_event: string, cb: StateHandler) => {
            built.handlers = built.handlers.filter((h) => h !== cb);
          },
        },
      },
    };
    constructor() {
      built.count += 1;
    }
    disconnect() {
      built.disconnects += 1;
      if (built.throwOnDisconnect) throw new Error('already closed');
    }
  },
}));
vi.mock('pusher-js', () => ({ default: class FakePusher {} }));
vi.mock('@/lib/api/client', () => ({ api: { post: vi.fn() } }));

import { disconnectEcho, getEcho, onEchoReconnect } from './client';

beforeEach(() => {
  vi.stubEnv('NEXT_PUBLIC_REVERB_APP_KEY', 'key');
  vi.stubEnv('NEXT_PUBLIC_REVERB_HOST', 'localhost');
  built.count = 0;
  built.disconnects = 0;
  built.throwOnDisconnect = false;
  built.handlers = [];
});

afterEach(() => {
  disconnectEcho();
  vi.unstubAllEnvs();
});

describe('getEcho', () => {
  it('builds one instance for callers that start in the same tick', async () => {
    const [a, b, c] = await Promise.all([getEcho(), getEcho(), getEcho()]);

    expect(built.count).toBe(1);
    expect(a).not.toBeNull();
    expect(b).toBe(a);
    expect(c).toBe(a);
  });

  it('closes the socket on disconnect and builds a fresh one after', async () => {
    await getEcho();
    disconnectEcho();
    await getEcho();

    expect(built.disconnects).toBe(1);
    expect(built.count).toBe(2);
  });

  it('closes an instance that was still being built when the sign-out came', async () => {
    const pending = getEcho();
    disconnectEcho();

    expect(await pending).toBeNull();
    expect(built.disconnects).toBe(1);
  });

  it('swallows a throw from closing a stale build', async () => {
    built.throwOnDisconnect = true;
    const pending = getEcho();
    disconnectEcho();

    expect(await pending).toBeNull();
    expect(built.disconnects).toBe(1);
  });

  it('keeps the newer instance when an older build finishes after a sign-out', async () => {
    const old = getEcho();
    disconnectEcho();
    const fresh = await getEcho();
    await old;

    expect(fresh).not.toBeNull();
    expect(await getEcho()).toBe(fresh);
    expect(built.disconnects).toBe(1);
  });
});

describe('onEchoReconnect', () => {
  it('fires after a drop and a return, not on the first connect', async () => {
    const echo = await getEcho();
    const onReconnect = vi.fn();
    onEchoReconnect((echo as NonNullable<typeof echo>), onReconnect);
    const emit: StateHandler = (states) => built.handlers.forEach((h) => h(states));

    emit({ previous: 'connecting', current: 'connected' });
    expect(onReconnect).not.toHaveBeenCalled();

    emit({ previous: 'connected', current: 'unavailable' });
    emit({ previous: 'unavailable', current: 'connected' });
    expect(onReconnect).toHaveBeenCalledTimes(1);
  });

  it('fires once for a quick connected, connecting, connected blip', async () => {
    const echo = await getEcho();
    const onReconnect = vi.fn();
    onEchoReconnect(echo as NonNullable<typeof echo>, onReconnect);
    const emit: StateHandler = (states) => built.handlers.forEach((h) => h(states));

    emit({ previous: 'connecting', current: 'connected' });
    emit({ previous: 'connected', current: 'connecting' });
    emit({ previous: 'connecting', current: 'connected' });

    expect(onReconnect).toHaveBeenCalledTimes(1);
  });

  it('stops after the returned unbind', async () => {
    const echo = await getEcho();
    const unbind = onEchoReconnect((echo as NonNullable<typeof echo>), vi.fn());
    unbind();

    expect(built.handlers).toHaveLength(0);
  });
});
