import fs from 'node:fs';

import { API_URL } from './env';

export interface Account {
  key: string;
  id: string;
  kind: 'buyer' | 'individual_seller' | 'business_seller' | 'staff';
  role: string | null;
  name: string;
  language: 'en' | 'ar';
  email: string;
  phone: string;
  /** Random per run, masked in the CI log. Never put it in a screenshot, a title or an assertion message. */
  password: string;
}

let cache: Record<string, Account> | null = null;

function load(): Record<string, Account> {
  if (cache) return cache;
  const file = process.env.ACCEPTANCE_CREDENTIALS_FILE;
  if (!file) throw new Error('ACCEPTANCE_CREDENTIALS_FILE is not set');
  const raw = JSON.parse(fs.readFileSync(file, 'utf8')) as Record<string, Omit<Account, 'key'>>;
  cache = Object.fromEntries(Object.entries(raw).map(([key, value]) => [key, { key, ...value }]));
  return cache;
}

export function account(key: string): Account {
  const found = load()[key];
  if (!found) throw new Error(`No acceptance account "${key}" in accounts.spec.json`);
  return found;
}

/** Every password of the run, for the reporter to scrub from any text it writes. */
export function allPasswords(): string[] {
  try {
    return Object.values(load()).map((entry) => entry.password);
  } catch {
    return [];
  }
}

/** The JSON envelope of the API: `{ data, meta? }` on success, `{ error: { code, message, details } }` otherwise. */
export interface ApiResult<T = unknown> {
  status: number;
  body: T;
}

/**
 * A signed-in API client for SETTING UP data (an ad, an offer) so a scenario can spend its video on the behaviour
 * it is about. The behaviour under test is always driven through the screen.
 */
export class ApiClient {
  private token: string | null = null;

  constructor(private readonly who: Account) {}

  async signIn(): Promise<this> {
    const response = await fetch(`${API_URL}/api/v1/auth/login`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({ identifier: this.who.email, password: this.who.password }),
    });
    if (response.status !== 200) throw new Error(`API sign-in of ${this.who.key} answered ${response.status}`);
    const body = (await response.json()) as { data: { tokens: { access_token: string } } };
    this.token = body.data.tokens.access_token;
    return this;
  }

  async request<T = unknown>(method: string, path: string, payload?: unknown, headers: Record<string, string> = {}): Promise<ApiResult<T>> {
    if (!this.token) await this.signIn();
    const response = await fetch(`${API_URL}/api/v1${path}`, {
      method,
      headers: {
        Accept: 'application/json',
        Authorization: `Bearer ${this.token}`,
        'Accept-Language': this.who.language,
        ...(payload === undefined ? {} : { 'Content-Type': 'application/json' }),
        ...headers,
      },
      body: payload === undefined ? undefined : JSON.stringify(payload),
    });
    const text = await response.text();
    return { status: response.status, body: (text ? JSON.parse(text) : null) as T };
  }

  get<T = unknown>(path: string) {
    return this.request<T>('GET', path);
  }

  post<T = unknown>(path: string, payload?: unknown) {
    return this.request<T>('POST', path, payload ?? {}, { 'X-Idempotency-Key': crypto.randomUUID() });
  }

  put<T = unknown>(path: string, payload?: unknown) {
    return this.request<T>('PUT', path, payload ?? {});
  }

  delete<T = unknown>(path: string) {
    return this.request<T>('DELETE', path);
  }
}

export function apiAs(key: string): ApiClient {
  return new ApiClient(account(key));
}
