import { AlertCircleDotIcon, FlagReportIcon, GearIcon, MailNavIcon, MegaphoneIcon, ShieldCheckDataIcon, TrashIcon, UserNavIcon, WalletIcon, type IconGlyph } from '@/components/design-system/icons';

export interface AccountNavItem {
  href: string;
  labelKey: string;
  icon: IconGlyph;
  /** Only the page itself sits in the settings shell; its sub-pages are full-width pages. */
  exact?: boolean;
  /** Other settings pages opened from this section's rows ("Active sessions" under Account Settings). */
  subPages?: readonly string[];
  /** A row that only links out to a full-width page, so it never owns a section of the shell. */
  link?: boolean;
}

export const ACCOUNT_HUB_PATH = '/account';

/**
 * The "Settings" menu of account.html (accountNavDefs): the sidebar from the
 * tablet layout up, the hub rows on phones. "Billing Info" has no API yet, so
 * it is left out. "Promotions" is not in the design; it is a link row so the
 * paid promotions list stays reachable.
 */
export const SETTINGS_NAV: readonly AccountNavItem[] = [
  { href: '/account/profile', labelKey: 'account.nav.profile_settings', icon: UserNavIcon },
  { href: '/account/wallet', labelKey: 'account.nav.wallet', icon: WalletIcon, exact: true },
  { href: '/account/promotions', labelKey: 'account.nav.promotions', icon: MegaphoneIcon, link: true },
  { href: '/account/reports', labelKey: 'account.nav.my_reports', icon: FlagReportIcon, link: true },
  {
    href: '/account/security',
    labelKey: 'account.nav.account_settings',
    icon: GearIcon,
    subPages: ['/account/sessions', '/account/verification', '/account/email-change'],
  },
  {
    href: '/account/privacy',
    labelKey: 'account.nav.data_protection',
    icon: ShieldCheckDataIcon,
    subPages: ['/account/blocked-users'],
  },
  { href: '/account/email-messages', labelKey: 'account.nav.email_message', icon: MailNavIcon },
  { href: '/account/marketplace', labelKey: 'account.nav.marketplace_info', icon: AlertCircleDotIcon },
  { href: '/account/data', labelKey: 'account.nav.delete_account', icon: TrashIcon },
];

/** Rows that only exist while payments are on. */
const PAYMENT_NAV_HREFS: readonly string[] = ['/account/wallet', '/account/promotions'];

/** The menu to show: without payments there is no wallet and no paid promotions row. */
export function settingsNav(paymentsEnabled: boolean): readonly AccountNavItem[] {
  return paymentsEnabled ? SETTINGS_NAV : SETTINGS_NAV.filter((item) => !PAYMENT_NAV_HREFS.includes(item.href));
}

/** The section the hub stands for from the tablet layout up, where `/account` opens on it. */
export const HUB_SECTION = SETTINGS_NAV[0];

export function isNavItemActive(pathname: string, href: string): boolean {
  if (href === ACCOUNT_HUB_PATH) return pathname === ACCOUNT_HUB_PATH;
  return pathname === href || pathname.startsWith(`${href}/`);
}

function isInSection(pathname: string, item: AccountNavItem): boolean {
  if (item.link) return false;
  if (item.exact ? pathname === item.href : isNavItemActive(pathname, item.href)) return true;
  return item.subPages?.some((page) => isNavItemActive(pathname, page)) ?? false;
}

/** Settings routes render inside the sidebar shell; the others are full-width pages. */
export function isSettingsPath(pathname: string): boolean {
  return pathname === ACCOUNT_HUB_PATH || SETTINGS_NAV.some((item) => isInSection(pathname, item));
}

/** The settings section a path belongs to; the hub opens on Profile Settings. */
export function settingsSectionFor(pathname: string): AccountNavItem {
  return SETTINGS_NAV.find((item) => isInSection(pathname, item)) ?? HUB_SECTION;
}
