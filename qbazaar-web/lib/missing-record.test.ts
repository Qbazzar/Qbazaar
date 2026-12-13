// @vitest-environment node
import { beforeEach, describe, expect, it, vi } from 'vitest';

const cookieNames = new Set<string>();
vi.mock('next/headers', () => ({ cookies: async () => ({ has: (name: string) => cookieNames.has(name) }) }));
vi.mock('next/navigation', () => ({
  notFound: () => {
    throw new Error('NEXT_NOT_FOUND');
  },
}));

import { rejectMissing } from './missing-record';

beforeEach(() => cookieNames.clear());

describe('rejectMissing', () => {
  it('answers 404 for a record the API says is gone when the visitor has no session', async () => {
    await expect(rejectMissing({ data: null, missing: true })).rejects.toThrow('NEXT_NOT_FOUND');
  });

  it('lets a signed-in visitor through and flags the record as missing, so the page can stay out of search', async () => {
    cookieNames.add('qb_refresh_token');

    await expect(rejectMissing({ data: null, missing: true })).resolves.toBe(true);
  });

  it('never answers 404 for a read that failed, or for a record that exists', async () => {
    await expect(rejectMissing({ data: null, missing: false })).resolves.toBe(false);
    await expect(rejectMissing({ data: { id: 1 }, missing: false })).resolves.toBe(false);
  });
});
