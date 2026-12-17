import { account } from './accounts';
import { API_URL, assertThrowawayStack, WEB_URL } from './env';

/** Fails closed before any page opens, then proves the stack answers. */
export default async function globalSetup(): Promise<void> {
  assertThrowawayStack();

  const api = await fetch(`${API_URL}/up`);
  if (!api.ok) throw new Error(`The local API did not answer /up (${api.status})`);
  const web = await fetch(`${WEB_URL}/login`);
  if (!web.ok) throw new Error(`The local web did not answer /login (${web.status})`);

  // Reads the credentials file once so a missing file stops the run here.
  account('buyer1');
}
