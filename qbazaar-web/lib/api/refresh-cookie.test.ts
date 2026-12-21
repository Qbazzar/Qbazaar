import { afterEach, describe, expect, it, vi } from 'vitest';

import { getUpstreamApiUrl } from './refresh-cookie';

afterEach(() => vi.unstubAllEnvs());

describe('getUpstreamApiUrl', () => {
  it('prefers the server-only url', () => {
    vi.stubEnv('QBAZAAR_API_URL', 'http://127.0.0.1:8000');
    vi.stubEnv('NEXT_PUBLIC_API_URL', 'https://api.example.test');
    expect(getUpstreamApiUrl()).toBe('http://127.0.0.1:8000');
  });

  it('falls back to the public url when the server one is unset', () => {
    vi.stubEnv('QBAZAAR_API_URL', undefined);
    vi.stubEnv('NEXT_PUBLIC_API_URL', 'https://api.example.test');
    expect(getUpstreamApiUrl()).toBe('https://api.example.test');
  });

  it('treats a blank server url like an unset one', () => {
    vi.stubEnv('QBAZAAR_API_URL', '');
    vi.stubEnv('NEXT_PUBLIC_API_URL', 'https://api.example.test');
    expect(getUpstreamApiUrl()).toBe('https://api.example.test');
  });

  it('uses the local default when both are blank or unset', () => {
    vi.stubEnv('QBAZAAR_API_URL', '');
    vi.stubEnv('NEXT_PUBLIC_API_URL', '');
    expect(getUpstreamApiUrl()).toBe('http://localhost:4010');
  });
});
