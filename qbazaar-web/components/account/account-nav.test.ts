import { describe, expect, it } from 'vitest';

import { SETTINGS_NAV, isNavItemActive, isSettingsPath, settingsNav, settingsSectionFor } from './account-nav';

describe('account navigation', () => {
  it('puts the hub and the settings sections in the sidebar shell', () => {
    for (const path of ['/account', '/account/profile', '/account/security', '/account/data', '/account/blocked-users']) {
      expect(isSettingsPath(path)).toBe(true);
    }
  });

  it('renders the activity pages full width', () => {
    for (const path of ['/account/ads', '/account/ads/1/edit', '/account/orders/9', '/account/promotions', '/account/messages', '/account/support/7']) {
      expect(isSettingsPath(path)).toBe(false);
    }
  });

  it('lists Promotions between Wallet and Account Settings without putting its page in the shell', () => {
    const hrefs = SETTINGS_NAV.map((item) => item.href);
    expect(hrefs.indexOf('/account/promotions')).toBe(hrefs.indexOf('/account/wallet') + 1);
    expect(settingsSectionFor('/account/promotions').labelKey).toBe('account.nav.profile_settings');
  });

  it('drops the Wallet and Promotions rows while payments are off, and keeps the others in order', () => {
    const off = settingsNav(false).map((item) => item.href);

    expect(off).not.toContain('/account/wallet');
    expect(off).not.toContain('/account/promotions');
    expect(off).toEqual(SETTINGS_NAV.map((item) => item.href).filter((href) => href !== '/account/wallet' && href !== '/account/promotions'));
    expect(settingsNav(true)).toBe(SETTINGS_NAV);
  });

  it('matches nested routes but keeps the hub exact', () => {
    expect(isNavItemActive('/account/sessions', '/account/sessions')).toBe(true);
    expect(isNavItemActive('/account/sessions/9', '/account/sessions')).toBe(true);
    expect(isNavItemActive('/account/profile', '/account')).toBe(false);
    expect(isNavItemActive('/account/profile-extra', '/account/profile')).toBe(false);
  });

  it('puts the wallet in the shell but opens its sub-pages full width', () => {
    expect(isSettingsPath('/account/wallet')).toBe(true);
    expect(settingsSectionFor('/account/wallet').labelKey).toBe('account.nav.wallet');
    for (const path of ['/account/wallet/settlements', '/account/wallet/withdrawals', '/account/wallet/bank-accounts']) {
      expect(isSettingsPath(path)).toBe(false);
    }
  });

  it('names the section a path belongs to; the hub opens on Profile Settings', () => {
    expect(settingsSectionFor('/account/privacy').labelKey).toBe('account.nav.data_protection');
    expect(settingsSectionFor('/account/blocked-users').labelKey).toBe('account.nav.data_protection');
    expect(settingsSectionFor('/account/sessions').labelKey).toBe('account.nav.account_settings');
    expect(settingsSectionFor('/account').labelKey).toBe('account.nav.profile_settings');
  });
});
