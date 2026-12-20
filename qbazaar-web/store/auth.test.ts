import { beforeEach, describe, expect, it } from 'vitest';
import type { User } from '@/lib/api/types';
import { isImpersonating } from '@/lib/auth/impersonation';
import {
  clearAuthNonReactive,
  getAccessToken,
  setAccessTokenNonReactive,
  setPhoneVerifiedNonReactive,
  useAuthStore,
} from '@/store/auth';
import { useFailedMessagesStore } from '@/store/failed-messages';

const fakeUser = { id: 'u1', full_name: 'Tester', email: 't@example.com' } as User;

beforeEach(() => {
  useAuthStore.setState({
    user: null,
    accessToken: null,
    isLoading: false,
    isHydrated: false,
  });
});

describe('auth store', () => {
  it('setAuth populates user + token without touching isHydrated', () => {
    useAuthStore.getState().setAuth({ user: fakeUser, accessToken: 'AT' });

    const state = useAuthStore.getState();
    expect(state.user?.id).toBe('u1');
    expect(state.accessToken).toBe('AT');
    // setAuth alone must not flip hydration — the bootstrap/forms own that.
    expect(state.isHydrated).toBe(false);
  });

  it('getAccessToken / setAccessTokenNonReactive read + write the in-memory token', () => {
    expect(getAccessToken()).toBeNull();
    setAccessTokenNonReactive('AT2');
    expect(getAccessToken()).toBe('AT2');
  });

  it('clearAuth drops the chat messages the account could not send, so the next sign-in never sees them', () => {
    useFailedMessagesStore.getState().add({ conversationId: 'c1', body: 'Hello', type: 'text', idempotencyKey: 'send-key-0000000000009' });
    expect(useFailedMessagesStore.getState().items).toHaveLength(1);

    clearAuthNonReactive();

    expect(useFailedMessagesStore.getState().items).toEqual([]);
  });

  it('clearAuth wipes user + token but leaves isHydrated intact', () => {
    useAuthStore.setState({
      user: fakeUser,
      accessToken: 'AT',
      isHydrated: true,
    });

    clearAuthNonReactive();

    const state = useAuthStore.getState();
    expect(state.user).toBeNull();
    expect(state.accessToken).toBeNull();
    // After logout the header must show the login CTA, not a loading state.
    expect(state.isHydrated).toBe(true);
  });

  it('setHydrated toggles the hydration flag', () => {
    useAuthStore.getState().setHydrated(true);
    expect(useAuthStore.getState().isHydrated).toBe(true);
  });

  it('setPhoneVerified patches the cached user so gates open immediately', () => {
    useAuthStore.setState({ user: { ...fakeUser, phone_verified: false } });

    setPhoneVerifiedNonReactive(true);

    expect(useAuthStore.getState().user?.phone_verified).toBe(true);
    expect(useAuthStore.getState().user?.id).toBe('u1');
  });

  it('setPhoneVerified is a no-op without a signed-in user', () => {
    setPhoneVerifiedNonReactive(true);
    expect(useAuthStore.getState().user).toBeNull();
  });

  describe('impersonation flag', () => {
    it('is set only by a borrowed sign-in', () => {
      useAuthStore.getState().setAuth({ user: fakeUser, accessToken: 'AT', impersonating: 'Tester' });
      expect(isImpersonating()).toBe(true);
    });

    it('ends with the sign-out', () => {
      useAuthStore.getState().setAuth({ user: fakeUser, accessToken: 'AT', impersonating: 'Tester' });
      clearAuthNonReactive();
      expect(isImpersonating()).toBe(false);
    });

    it('ends when a normal sign-in replaces the session', () => {
      useAuthStore.getState().setAuth({ user: fakeUser, accessToken: 'AT', impersonating: 'Tester' });
      useAuthStore.getState().setAuth({ user: fakeUser, accessToken: 'OTHER' });
      expect(isImpersonating()).toBe(false);
    });
  });
});
