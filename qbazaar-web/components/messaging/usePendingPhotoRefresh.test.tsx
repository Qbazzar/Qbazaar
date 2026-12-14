import { act, renderHook } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import type { Message } from '@/lib/api/types';

import { pendingPhotoKey, usePendingPhotoRefresh } from './usePendingPhotoRefresh';

function setHidden(hidden: boolean) {
  Object.defineProperty(document, 'hidden', { configurable: true, get: () => hidden });
  document.dispatchEvent(new Event('visibilitychange'));
}

function photo(id: string, isReady?: boolean): Message {
  return {
    id,
    type: 'image',
    media: { id: '1', url: 'u', original_url: null, is_ready: isReady, mime_type: 'image/jpeg', size_bytes: 1 },
  } as Message;
}

beforeEach(() => {
  vi.useFakeTimers();
  setHidden(false);
});
afterEach(() => {
  vi.useRealTimers();
});

describe('pendingPhotoKey', () => {
  it('names only photos that are not ready, and treats a missing flag as ready', () => {
    expect(pendingPhotoKey([photo('a', false), photo('b', true), photo('c')])).toBe('a');
    expect(pendingPhotoKey([photo('b', true)])).toBe('');
  });
});

describe('usePendingPhotoRefresh', () => {
  it('does nothing while no photo is pending', async () => {
    const refresh = vi.fn().mockResolvedValue(undefined);
    renderHook(() => usePendingPhotoRefresh('', refresh));

    await act(() => vi.advanceTimersByTimeAsync(60000));

    expect(refresh).not.toHaveBeenCalled();
  });

  it('refetches after 1, 2, 4 and 8 seconds, then every 15 seconds', async () => {
    const refresh = vi.fn().mockResolvedValue(undefined);
    renderHook(() => usePendingPhotoRefresh('a', refresh));

    await act(() => vi.advanceTimersByTimeAsync(999));
    expect(refresh).toHaveBeenCalledTimes(0);
    await act(() => vi.advanceTimersByTimeAsync(1));
    expect(refresh).toHaveBeenCalledTimes(1);
    await act(() => vi.advanceTimersByTimeAsync(2000 + 4000 + 8000));
    expect(refresh).toHaveBeenCalledTimes(4);
    await act(() => vi.advanceTimersByTimeAsync(14999));
    expect(refresh).toHaveBeenCalledTimes(4);
    await act(() => vi.advanceTimersByTimeAsync(1));
    expect(refresh).toHaveBeenCalledTimes(5);
  });

  it('gives up after about two minutes', async () => {
    const refresh = vi.fn().mockResolvedValue(undefined);
    renderHook(() => usePendingPhotoRefresh('a', refresh));

    await act(() => vi.advanceTimersByTimeAsync(130000));
    const calls = refresh.mock.calls.length;
    await act(() => vi.advanceTimersByTimeAsync(300000));

    expect(refresh).toHaveBeenCalledTimes(calls);
  });

  it('keeps going after a failed refetch', async () => {
    const refresh = vi.fn().mockRejectedValue(new Error('offline'));
    renderHook(() => usePendingPhotoRefresh('a', refresh));

    await act(() => vi.advanceTimersByTimeAsync(3000));

    expect(refresh).toHaveBeenCalledTimes(2);
  });

  it('waits while the tab is hidden and resumes when it is shown', async () => {
    const refresh = vi.fn().mockResolvedValue(undefined);
    setHidden(true);
    renderHook(() => usePendingPhotoRefresh('a', refresh));

    await act(() => vi.advanceTimersByTimeAsync(20000));
    expect(refresh).not.toHaveBeenCalled();

    act(() => setHidden(false));
    await act(() => vi.advanceTimersByTimeAsync(1000));
    expect(refresh).toHaveBeenCalledTimes(1);
  });

  it('starts the backoff over for a new pending photo', async () => {
    const refresh = vi.fn().mockResolvedValue(undefined);
    const { rerender } = renderHook(({ key }) => usePendingPhotoRefresh(key, refresh), { initialProps: { key: 'a' } });
    await act(() => vi.advanceTimersByTimeAsync(1000 + 2000 + 4000));
    expect(refresh).toHaveBeenCalledTimes(3);

    rerender({ key: 'a,b' });
    await act(() => vi.advanceTimersByTimeAsync(1000));

    expect(refresh).toHaveBeenCalledTimes(4);
  });

  it('clears the timer when the thread closes', async () => {
    const refresh = vi.fn().mockResolvedValue(undefined);
    const { unmount } = renderHook(() => usePendingPhotoRefresh('a', refresh));

    unmount();
    await act(() => vi.advanceTimersByTimeAsync(60000));

    expect(refresh).not.toHaveBeenCalled();
    expect(vi.getTimerCount()).toBe(0);
  });
});
