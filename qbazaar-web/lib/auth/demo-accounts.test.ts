import { describe, expect, it } from 'vitest';

import { parseDemoAccounts } from './demo-accounts';

const site = { role: 'buyer_1', identifier: 'a@demo.example', password: 'pw-1', sign_in: 'site', admin_url: null };
const staff = { role: 'moderator', identifier: 'm@demo.example', password: 'pw-2', sign_in: 'admin', admin_url: 'https://admin.example/login' };

describe('parseDemoAccounts', () => {
  it('reads the list the public settings carry', () => {
    expect(parseDemoAccounts({ demo_accounts: [site, staff] })).toEqual([
      { role: 'buyer_1', identifier: 'a@demo.example', password: 'pw-1', signIn: 'site', adminUrl: null },
      { role: 'moderator', identifier: 'm@demo.example', password: 'pw-2', signIn: 'admin', adminUrl: 'https://admin.example/login' },
    ]);
  });

  it('gives an empty list when the key is absent or malformed', () => {
    expect(parseDemoAccounts(null)).toEqual([]);
    expect(parseDemoAccounts({})).toEqual([]);
    expect(parseDemoAccounts({ demo_accounts: 'x' })).toEqual([]);
  });

  it('drops rows that cannot be used', () => {
    const noPassword = { ...site, password: '' };
    const staffWithoutLink = { ...staff, admin_url: 'javascript:alert(1)' };
    expect(parseDemoAccounts({ demo_accounts: [noPassword, staffWithoutLink, 7, site] })).toHaveLength(1);
  });
});
