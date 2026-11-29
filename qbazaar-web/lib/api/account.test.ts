import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/api/client', () => ({ api: { put: vi.fn(), delete: vi.fn() } }));

import { changePassword, requestAccountDeletion } from '@/lib/api/account';
import { api } from '@/lib/api/client';

beforeEach(() => {
  vi.clearAllMocks();
  vi.mocked(api.put).mockResolvedValue({ status: 204, data: '' } as never);
  vi.mocked(api.delete).mockResolvedValue({ status: 202, data: {} } as never);
});

// The API refuses a request carrying both proofs, so each body names exactly one.
describe('changePassword', () => {
  it('sends the current password alone', async () => {
    await changePassword({ proof: { password: 'Old-pass1!' }, new_password: 'New-pass1!', password_confirmation: 'New-pass1!' });

    expect(api.put).toHaveBeenCalledWith('/api/v1/account/password', {
      current_password: 'Old-pass1!',
      password: 'New-pass1!',
      password_confirmation: 'New-pass1!',
    });
  });

  it('sends the emailed code alone', async () => {
    await changePassword({ proof: { reauth_code: '123456' }, new_password: 'New-pass1!', password_confirmation: 'New-pass1!' });

    expect(api.put).toHaveBeenCalledWith('/api/v1/account/password', {
      reauth_code: '123456',
      password: 'New-pass1!',
      password_confirmation: 'New-pass1!',
    });
  });
});

describe('requestAccountDeletion', () => {
  it('sends the password alone', async () => {
    await requestAccountDeletion({ proof: { password: 'secret' }, reason: null });

    expect(api.delete).toHaveBeenCalledWith('/api/v1/account/delete-request', {
      data: { password: 'secret', reason: null },
    });
  });

  it('sends the emailed code alone', async () => {
    await requestAccountDeletion({ proof: { reauth_code: '654321' }, reason: 'Moving away' });

    expect(api.delete).toHaveBeenCalledWith('/api/v1/account/delete-request', {
      data: { reauth_code: '654321', reason: 'Moving away' },
    });
  });
});
