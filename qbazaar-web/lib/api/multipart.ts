import type { AxiosRequestConfig } from 'axios';

// The shared client gives up after 15 s, which a photo on a slow mobile link
// can exceed even after the browser shrank it.
export const UPLOAD_TIMEOUT_MS = 120_000;

/**
 * Config for every call that posts a `FormData`. The shared instance defaults to a JSON
 * content type, and axios turns a FormData into JSON under that header, so the file is lost.
 * Naming multipart here keeps the body a form (the browser adds the boundary itself).
 */
export function multipartConfig<D = unknown>(config: AxiosRequestConfig<D> = {}): AxiosRequestConfig<D> {
  return {
    timeout: UPLOAD_TIMEOUT_MS,
    ...config,
    headers: { ...config.headers, 'Content-Type': 'multipart/form-data' },
  };
}
