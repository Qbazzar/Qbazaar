import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const patchAccountLanguage = vi.hoisted(() => vi.fn());
vi.mock('@/lib/api/account', () => ({ patchAccountLanguage }));

import { useAuthStore } from '@/store/auth';
import { resetLocaleSwitch, switchLocale } from './switch-locale';
import { IMPERSONATION_KEY } from '@/lib/auth/impersonation';

const reload = vi.fn();
const signIn = () => useAuthStore.setState({ accessToken: 'AT' });

beforeEach(() => {
  vi.useFakeTimers();
  vi.stubGlobal('location', { reload });
  useAuthStore.setState({ accessToken: null });
  resetLocaleSwitch();
  sessionStorage.clear();
});

afterEach(() => {
  vi.useRealTimers();
  vi.unstubAllGlobals();
  vi.clearAllMocks();
});

describe('switching the page language', () => {
  it('saves the new language on the account of a signed-in member, then reloads', async () => {
    signIn();
    patchAccountLanguage.mockResolvedValue(undefined);

    switchLocale('en');
    await vi.advanceTimersByTimeAsync(0);

    expect(patchAccountLanguage).toHaveBeenCalledWith('en', expect.any(Number));
    expect(reload).toHaveBeenCalledTimes(1);
    expect(document.cookie).toContain('NEXT_LOCALE=en');
  });

  it('still reloads when saving on the account fails', async () => {
    signIn();
    patchAccountLanguage.mockRejectedValue(new Error('network'));

    switchLocale('ar');
    await vi.advanceTimersByTimeAsync(0);

    expect(reload).toHaveBeenCalledTimes(1);
  });

  it('still reloads when saving on the account never answers', async () => {
    signIn();
    patchAccountLanguage.mockReturnValue(new Promise(() => undefined));

    switchLocale('en');
    await vi.advanceTimersByTimeAsync(100);
    expect(reload).not.toHaveBeenCalled();

    await vi.advanceTimersByTimeAsync(2000);
    expect(reload).toHaveBeenCalledTimes(1);
  });

  it('sends nothing to the account for a visitor who is not signed in, and reloads at once', async () => {
    switchLocale('en');
    await vi.advanceTimersByTimeAsync(0);

    expect(patchAccountLanguage).not.toHaveBeenCalled();
    expect(reload).toHaveBeenCalledTimes(1);
  });

  it('does not change the saved language of a member while staff are signed in as that member', async () => {
    signIn();
    sessionStorage.setItem(IMPERSONATION_KEY, 'Some Member');

    switchLocale('en');
    await vi.advanceTimersByTimeAsync(0);

    expect(patchAccountLanguage).not.toHaveBeenCalled();
    expect(reload).toHaveBeenCalledTimes(1);
  });

  it('still saves and reloads when the browser blocks its storage', async () => {
    signIn();
    patchAccountLanguage.mockResolvedValue(undefined);
    vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
      throw new Error('blocked');
    });

    switchLocale('en');
    await vi.advanceTimersByTimeAsync(0);

    expect(patchAccountLanguage).toHaveBeenCalledTimes(1);
    expect(reload).toHaveBeenCalledTimes(1);
    vi.restoreAllMocks();
  });

  it('ignores a second switch while the first one is still saving', async () => {
    signIn();
    patchAccountLanguage.mockReturnValue(new Promise(() => undefined));

    switchLocale('en');
    switchLocale('ar');
    await vi.advanceTimersByTimeAsync(2000);

    expect(patchAccountLanguage).toHaveBeenCalledTimes(1);
    expect(patchAccountLanguage).toHaveBeenCalledWith('en', expect.any(Number));
    expect(reload).toHaveBeenCalledTimes(1);
    expect(document.cookie).toContain('NEXT_LOCALE=en');
  });
});
