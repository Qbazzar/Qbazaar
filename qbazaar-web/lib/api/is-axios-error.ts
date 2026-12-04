import type { isAxiosError as axiosIsAxiosError } from 'axios';

/**
 * axios's own isAxiosError, which only reads the flag every AxiosError carries. Importing it from
 * axios would put all of axios, and the Buffer polyfill it brings, into the first JavaScript of
 * every page that reaches an API module, while axios itself now loads with the first request
 * (lib/api/client.ts).
 */
export const isAxiosError = ((payload: unknown): boolean =>
  typeof payload === 'object' &&
  payload !== null &&
  (payload as { isAxiosError?: unknown }).isAxiosError === true) as typeof axiosIsAxiosError;
