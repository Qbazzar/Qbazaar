/**
 * Answers of the API's refresh call that no retry can fix: the account is
 * suspended, or the token is expired or invalid. Shared by the refresh route
 * (which wipes the cookie) and the browser (which signs the visitor out).
 */
const TERMINAL_REFRESH_CODES: readonly string[] = ['AUTH_002', 'AUTH_009', 'AUTH_010'];

export function isTerminalRefreshBody(body: unknown): boolean {
  const code = (body as { error?: { code?: unknown } } | null)?.error?.code;
  return typeof code === 'string' && TERMINAL_REFRESH_CODES.includes(code);
}
