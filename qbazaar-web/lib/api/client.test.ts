import type { AxiosInstance } from 'axios';
import { afterEach, describe, expect, it, vi } from 'vitest';

/** A client module of its own, so each test starts before the instance exists. */
async function freshClient() {
  vi.resetModules();
  return import('./client');
}

describe('api client', () => {
  afterEach(() => vi.restoreAllMocks());

  it('creates one instance with the API settings', async () => {
    const { loadApiInstance } = await freshClient();

    const [first, second] = await Promise.all([loadApiInstance(), loadApiInstance()]);

    expect(first).toBe(second);
    expect(first.defaults.timeout).toBe(15_000);
    expect(first.defaults.withCredentials).toBe(false);
    expect(first.defaults.headers.Accept).toBe('application/json');
  });

  it('sets the instance up before its first request', async () => {
    const { api, onApiInstance } = await freshClient();
    const setup = vi.fn((instance: AxiosInstance) => {
      vi.spyOn(instance, 'get').mockResolvedValue({ data: 'ok' });
    });
    onApiInstance(setup);
    expect(setup).not.toHaveBeenCalled();

    // The stub answers only if the setup ran before the request went out.
    await expect(api.get('/api/v1/ads')).resolves.toEqual({ data: 'ok' });
    expect(setup).toHaveBeenCalledTimes(1);
  });

  it('sets up at once an instance that already exists', async () => {
    const { loadApiInstance, onApiInstance } = await freshClient();
    const instance = await loadApiInstance();
    const setup = vi.fn();

    onApiInstance(setup);

    expect(setup).toHaveBeenCalledWith(instance);
  });

  it('hands every verb its arguments unchanged', async () => {
    const { api, loadApiInstance } = await freshClient();
    const instance = await loadApiInstance();
    const config = { params: { page: 2 } };
    const reply = { data: 'ok' };
    const request = vi.spyOn(instance, 'request').mockResolvedValue(reply);
    const get = vi.spyOn(instance, 'get').mockResolvedValue(reply);
    const del = vi.spyOn(instance, 'delete').mockResolvedValue(reply);
    const post = vi.spyOn(instance, 'post').mockResolvedValue(reply);
    const put = vi.spyOn(instance, 'put').mockResolvedValue(reply);
    const patch = vi.spyOn(instance, 'patch').mockResolvedValue(reply);

    await expect(api.request({ url: '/a', method: 'get' })).resolves.toBe(reply);
    await expect(api.get('/a', config)).resolves.toBe(reply);
    await expect(api.delete('/a', config)).resolves.toBe(reply);
    await expect(api.post('/a', { x: 1 }, config)).resolves.toBe(reply);
    await expect(api.put('/a', { x: 1 }, config)).resolves.toBe(reply);
    await expect(api.patch('/a', { x: 1 }, config)).resolves.toBe(reply);

    expect(request).toHaveBeenCalledWith({ url: '/a', method: 'get' });
    expect(get).toHaveBeenCalledWith('/a', config);
    expect(del).toHaveBeenCalledWith('/a', config);
    expect(post).toHaveBeenCalledWith('/a', { x: 1 }, config);
    expect(put).toHaveBeenCalledWith('/a', { x: 1 }, config);
    expect(patch).toHaveBeenCalledWith('/a', { x: 1 }, config);
  });
});
