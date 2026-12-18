export interface DemoAccount {
  role: string;
  identifier: string;
  password: string;
  signIn: 'site' | 'admin';
  adminUrl: string | null;
}

function isText(value: unknown): value is string {
  return typeof value === 'string' && value !== '';
}

function parseEntry(raw: unknown): DemoAccount | null {
  if (typeof raw !== 'object' || raw === null) return null;
  const entry = raw as Record<string, unknown>;
  if (!isText(entry.role) || !isText(entry.identifier) || !isText(entry.password)) return null;
  const signIn = entry.sign_in === 'admin' ? 'admin' : 'site';
  const adminUrl = isText(entry.admin_url) && /^https?:\/\//.test(entry.admin_url) ? entry.admin_url : null;
  // A staff row without a place to sign in would be a dead end.
  if (signIn === 'admin' && adminUrl === null) return null;
  return { role: entry.role, identifier: entry.identifier, password: entry.password, signIn, adminUrl };
}

/** `data.demo_accounts` of the public settings; the key is absent while the box is off. */
export function parseDemoAccounts(data: unknown): DemoAccount[] {
  if (typeof data !== 'object' || data === null) return [];
  const list = (data as { demo_accounts?: unknown }).demo_accounts;
  if (!Array.isArray(list)) return [];
  return list.map(parseEntry).filter((entry): entry is DemoAccount => entry !== null);
}
