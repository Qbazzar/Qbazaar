'use client';

import { useEffect, useId, useState } from 'react';
import Link from 'next/link';
import { usePathname } from 'next/navigation';

import { buttonVariants } from '@/components/design-system/Button';
import { focusRing } from '@/components/design-system/focus-ring';
import { Icon } from '@/components/design-system/Icon';
import { BellOutlineIcon, CategoriesDrawerIcon, HeartDrawerIcon, HomeDrawerIcon, LogOutIcon, MessagesDrawerIcon, MyAdsDrawerIcon, PercentCircleIcon, PlusIcon, SearchDrawerIcon, SettingsDrawerIcon, WalletDrawerIcon, type IconGlyph } from '@/components/design-system/icons';
import { Sheet } from '@/components/design-system/Modal';
import { useSignOut } from '@/components/account/useSignOut';
import { usePaymentsEnabled } from '@/components/features/FeaturesProvider';
import { t } from '@/lib/i18n/messages';
import { cn } from '@/lib/utils';

import { SiteLogo } from './SiteLogo';

interface NavItem {
  href: string;
  label: string;
  icon: IconGlyph;
}

/**
 * Guests get the browsing rows (741:46578); members also get their own pages
 * (648:47458), where the reference's "Sales Overview" is the orders page.
 */
function navItems(signedIn: boolean, paymentsEnabled: boolean): NavItem[] {
  const browsing: NavItem[] = [
    { href: '/', label: t('layout.menu.home', 'الرئيسية'), icon: HomeDrawerIcon },
    { href: '/categories', label: t('layout.menu.categories', 'الأقسام'), icon: CategoriesDrawerIcon },
    { href: '/account/favorites', label: t('layout.menu.favorites', 'المفضلة'), icon: HeartDrawerIcon },
    { href: '/account/messages', label: t('account.nav.messages', 'الرسائل'), icon: MessagesDrawerIcon },
  ];
  const savedSearches: NavItem = {
    href: '/account/saved-searches',
    label: t('layout.menu.saved_search', 'البحث المحفوظ'),
    icon: SearchDrawerIcon,
  };
  if (!signedIn) return [...browsing, savedSearches];
  return [
    ...browsing,
    { href: '/account/notifications', label: t('account.nav.notifications', 'الإشعارات'), icon: BellOutlineIcon },
    savedSearches,
    { href: '/account/ads', label: t('layout.menu.my_ads', 'إعلاناتي'), icon: MyAdsDrawerIcon },
    // The reference's "Sales Overview" row draws the percent circle (mobilemenu.js I.chart), as the avatar menu does.
    { href: '/account/orders', label: t('account.nav.orders', 'طلباتي'), icon: PercentCircleIcon },
    { href: '/account', label: t('layout.menu.account', 'إعدادات الحساب'), icon: SettingsDrawerIcon },
    ...(paymentsEnabled ? [{ href: '/account/wallet', label: t('account.nav.wallet', 'المحفظة'), icon: WalletDrawerIcon }] : []),
  ];
}

const row = 'flex w-full items-center gap-3.5 rounded-qb-lg px-3.5 py-[13px] text-qb-body-sm font-medium';
/** The reference's drawer buttons keep a 16 px icon, where the large button size draws 20. */
const footerButton = 'h-auto py-3.5 text-qb-body-sm [&_svg]:size-4';

interface MobileMenuDrawerProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  signedIn: boolean;
}

/** The slide-in navigation drawer of phones and small tablets (mobilemenu.js of the reference). */
export function MobileMenuDrawer({ open, onOpenChange, signedIn }: MobileMenuDrawerProps) {
  const pathname = usePathname() ?? '/';
  const captionId = useId();
  const paymentsEnabled = usePaymentsEnabled();
  const close = () => onOpenChange(false);
  // The drawer loads on the first tap, already open. A dialog mounted open skips its entrance,
  // so it opens one frame after mounting and slides in like the later openings.
  const [mounted, setMounted] = useState(false);
  useEffect(() => {
    const frame = requestAnimationFrame(() => setMounted(true));
    return () => cancelAnimationFrame(frame);
  }, []);

  return (
    <Sheet
      side="start"
      open={open && mounted}
      onOpenChange={onOpenChange}
      title={t('layout.menu.title', 'القائمة')}
      heading={<SiteLogo width={80} height={30} />}
    >
      {/* The visible MENU caption (`.qb-mdrawer-hd`) names the navigation. */}
      <nav aria-labelledby={captionId} className="flex flex-1 flex-col">
        <p id={captionId} className="px-5 pt-3.5 pb-1.5 text-qb-micro font-semibold text-qb-ink-caption uppercase ltr:tracking-[0.08em]">
          {t('layout.menu.title', 'القائمة')}
        </p>
        <ul className="flex-1 px-3 pt-1.5 pb-3">
          {navItems(signedIn, paymentsEnabled).map((item) => (
            <li key={item.href} className="mb-0.5">
              <MenuLink item={item} active={pathname === item.href} onNavigate={close} />
            </li>
          ))}
          {signedIn ? (
            <li>
              <SignOutRow />
            </li>
          ) : null}
        </ul>
        <div className="flex flex-col gap-3 border-t border-qb-line px-5 pt-3.5 pb-[22px]">
          {signedIn ? (
            <Link href="/post-ad" onClick={close} className={cn(buttonVariants({ size: 'lg', fullWidth: true }), footerButton)}>
              {/* The reference's plus keeps 6 px of its own beside the button's gap. */}
              <Icon icon={PlusIcon} strokeWidth={2.2} className="me-1.5" />
              {t('layout.header.add_ad', 'أضف إعلاناً')}
            </Link>
          ) : (
            <>
              <Link href="/register" onClick={close} className={cn(buttonVariants({ size: 'lg', fullWidth: true }), footerButton)}>
                {t('layout.header.sign_up', 'إنشاء حساب')}
              </Link>
              <Link
                href="/login"
                onClick={close}
                className={cn(buttonVariants({ variant: 'secondary', size: 'lg', fullWidth: true }), footerButton)}
              >
                {t('layout.header.login', 'تسجيل الدخول')}
              </Link>
            </>
          )}
        </div>
      </nav>
    </Sheet>
  );
}

function MenuLink({ item, active, onNavigate }: { item: NavItem; active: boolean; onNavigate: () => void }) {
  return (
    <Link
      href={item.href}
      onClick={onNavigate}
      aria-current={active ? 'page' : undefined}
      className={cn(row, focusRing, active ? 'bg-qb-brand text-qb-on-brand' : 'text-qb-ink-title hover:bg-qb-hover')}
    >
      <Icon icon={item.icon} strokeWidth={1.7} className="size-[21px]" />
      <span className="flex-1">{item.label}</span>
      <RowChevron className={active ? 'text-qb-on-brand/80' : undefined} />
    </Link>
  );
}

/** The reference's `›` character (`.chev`), turned to point left in Arabic. */
function RowChevron({ className }: { className?: string }) {
  return (
    <span aria-hidden="true" className={cn('inline-block text-qb-icon-muted rtl:-scale-x-100', className)}>
      ›
    </span>
  );
}

function SignOutRow() {
  const { signOut, pending } = useSignOut();
  return (
    <button type="button" onClick={signOut} disabled={pending} className={cn(row, focusRing, 'cursor-pointer text-qb-brand hover:bg-qb-hover')}>
      <Icon icon={LogOutIcon} strokeWidth={1.7} flipInRtl className="size-[21px]" />
      <span className="flex-1 text-start">{t('layout.menu.log_out', 'تسجيل الخروج')}</span>
      <RowChevron />
    </button>
  );
}
