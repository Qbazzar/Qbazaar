import { act, renderHook } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/toast', () => ({ toast: { error: vi.fn(), success: vi.fn(), info: vi.fn() } }));

import { toast } from '@/lib/toast';
import { SESSION_WAIT_MS } from '@/lib/auth/session-ready';
import type { User } from '@/lib/api/types';
import { useAuthStore } from '@/store/auth';

import { useSessionGate } from './useSessionGate';

const member = { user: { id: 'u1' } as User, accessToken: 'AT', isHydrated: true };

beforeEach(() => {
  vi.useFakeTimers();
  vi.clearAllMocks();
  useAuthStore.setState({ user: null, accessToken: null, isHydrated: false });
  window.history.replaceState({}, '', '/users/7');
});
afterEach(() => vi.useRealTimers());

describe('useSessionGate', () => {
  it('runs at once when the session is already known', () => {
    useAuthStore.setState(member);
    const action = vi.fn();
    const { result } = renderHook(() => useSessionGate());

    result.current(action);

    expect(action).toHaveBeenCalledTimes(1);
    expect(action).toHaveBeenCalledWith(true);
  });

  it('waits for a member, then runs once as a member even if pressed twice', () => {
    const action = vi.fn();
    const { result } = renderHook(() => useSessionGate());

    result.current(action);
    result.current(action);
    expect(action).not.toHaveBeenCalled();
    act(() => useAuthStore.setState(member));

    expect(action).toHaveBeenCalledTimes(1);
    expect(action).toHaveBeenCalledWith(true);
  });

  it('runs as a guest when the session turns out to be none', () => {
    const action = vi.fn();
    const { result } = renderHook(() => useSessionGate());

    result.current(action);
    act(() => useAuthStore.setState({ isHydrated: true }));

    expect(action).toHaveBeenCalledWith(false);
  });

  it('does not run after unmount', () => {
    const action = vi.fn();
    const { result, unmount } = renderHook(() => useSessionGate());

    result.current(action);
    unmount();
    act(() => useAuthStore.setState(member));
    vi.advanceTimersByTime(SESSION_WAIT_MS);

    expect(action).not.toHaveBeenCalled();
    expect(toast.error).not.toHaveBeenCalled();
  });

  it('does not run after the page changed', () => {
    const action = vi.fn();
    const { result } = renderHook(() => useSessionGate());

    result.current(action);
    window.history.replaceState({}, '', '/ads/9');
    act(() => useAuthStore.setState(member));

    expect(action).not.toHaveBeenCalled();
  });

  it('tells the person, once, when the session takes too long, and a late session opens nothing', () => {
    const action = vi.fn();
    const { result } = renderHook(() => useSessionGate());

    result.current(action);
    act(() => vi.advanceTimersByTime(SESSION_WAIT_MS));
    act(() => useAuthStore.setState(member));

    expect(toast.error).toHaveBeenCalledTimes(1);
    expect(action).not.toHaveBeenCalled();
  });

  it('can be pressed again after it gave up', () => {
    const action = vi.fn();
    const { result } = renderHook(() => useSessionGate());

    result.current(action);
    act(() => vi.advanceTimersByTime(SESSION_WAIT_MS));
    result.current(action);
    act(() => useAuthStore.setState(member));

    expect(action).toHaveBeenCalledTimes(1);
  });

  it('reports an action that fails without breaking the session restore, and can be pressed again', () => {
    const action = vi.fn();
    const { result } = renderHook(() => useSessionGate());

    result.current(() => {
      throw new Error('action failed');
    });
    expect(() => act(() => useAuthStore.setState(member))).not.toThrow();
    expect(() => vi.runOnlyPendingTimers()).toThrow('action failed');
    result.current(action);

    expect(action).toHaveBeenCalledTimes(1);
  });
});
