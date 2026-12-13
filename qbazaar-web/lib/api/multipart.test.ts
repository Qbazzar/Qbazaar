import type { AxiosAdapter, InternalAxiosRequestConfig } from 'axios';
import { describe, expect, it } from 'vitest';

import { sendImageMessage } from './messaging';
import { loadApiInstance } from './client';
import { multipartConfig, UPLOAD_TIMEOUT_MS } from './multipart';

/** Lets the real instance transform the request, then records what would go on the wire. */
async function recordRequests(): Promise<InternalAxiosRequestConfig[]> {
  const sent: InternalAxiosRequestConfig[] = [];
  const instance = await loadApiInstance();
  const adapter: AxiosAdapter = async (config) => {
    sent.push(config);
    return { data: { success: true, data: {} }, status: 200, statusText: 'OK', headers: {}, config };
  };
  instance.defaults.adapter = adapter;
  return sent;
}

describe('multipart uploads through the shared instance', () => {
  it('sends a chat photo as a form, not as JSON', async () => {
    const sent = await recordRequests();
    const image = new File(['x'], 'photo.jpg', { type: 'image/jpeg' });

    await sendImageMessage('c1', image);

    const [request] = sent;
    expect(request.data).toBeInstanceOf(FormData);
    expect((request.data as FormData).get('type')).toBe('image');
    expect((request.data as FormData).get('image')).toBeInstanceOf(File);
    expect(String(request.headers.get('Content-Type'))).toContain('multipart/form-data');
    expect(request.timeout).toBe(UPLOAD_TIMEOUT_MS);
  });

  it('still sends a plain object as JSON', async () => {
    const sent = await recordRequests();
    const instance = await loadApiInstance();

    await instance.post('/x', { a: 1 });

    expect(sent[0].data).toBe('{"a":1}');
    expect(String(sent[0].headers.get('Content-Type'))).toContain('application/json');
  });

  it('keeps the caller headers and lets the caller override the timeout', () => {
    const config = multipartConfig({ headers: { 'X-Idempotency-Key': 'k' }, timeout: 5 });

    expect(config.headers).toEqual({ 'X-Idempotency-Key': 'k', 'Content-Type': 'multipart/form-data' });
    expect(config.timeout).toBe(5);
  });
});
