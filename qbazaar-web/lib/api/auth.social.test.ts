import { afterEach, describe, expect, it, vi } from 'vitest';

import { api } from '@/lib/api/client';
import { ApiClientError, socialSignIn } from '@/lib/api/auth';

afterEach(() => {
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
});

const session = {
  success: true,
  data: {
    user: { id: 'u1' },
    tokens: { access_token: 'AT', refresh_token: 'RT', token_type: 'Bearer', expires_in: 900 },
  },
};

describe('socialSignIn()', () => {
  it('posts the credential to the provider route and stores the session', async () => {
    const post = vi.spyOn(api, 'post').mockResolvedValue({ status: 200, data: session });
    const fetchMock = vi.fn(() => Promise.resolve(new Response(null, { status: 204 })));
    vi.stubGlobal('fetch', fetchMock);

    const result = await socialSignIn('google', { code: 'one-time' });

    expect(post).toHaveBeenCalledWith('/api/v1/auth/social/google', { code: 'one-time' });
    expect(result.status).toBe('signed_in');
    expect(fetchMock).toHaveBeenCalledTimes(1);
  });

  it('hands a new-device challenge back without storing anything', async () => {
    vi.spyOn(api, 'post').mockResolvedValue({
      status: 202,
      data: {
        success: true,
        data: { device_verification_required: true, challenge_token: 'c', sent_to: '+974****45', expires_in: 300, can_resend_in: 60 },
      },
    });
    const fetchMock = vi.fn();
    vi.stubGlobal('fetch', fetchMock);

    const result = await socialSignIn('apple', { id_token: 'x', nonce: 'n' });

    expect(result).toMatchObject({ status: 'device_check', challenge: { challenge_token: 'c' } });
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it('keeps the ticket of a sign-up that still needs details', async () => {
    vi.spyOn(api, 'post').mockRejectedValue(
      Object.assign(new Error('x'), {
        isAxiosError: true,
        response: {
          status: 422,
          data: { success: false, error: { code: 'AUTH_011', message_key: 'k', message: 'm', details: { ticket: 'tk' } } },
        },
      }),
    );

    const error = await socialSignIn('facebook', { access_token: 'a' }).catch((e: unknown) => e);

    expect(error).toBeInstanceOf(ApiClientError);
    expect((error as ApiClientError).code).toBe('AUTH_011');
    expect((error as ApiClientError).details).toEqual({ ticket: 'tk' });
  });
});
