'use client';

import type { ReactNode } from 'react';
import { usePathname } from 'next/navigation';

import { hasOwnChrome } from './own-chrome';

/**
 * Hides the server-rendered footer on routes with their own chrome (the auth pages).
 * On the notifications page it marks the footer, whose wordmark the reference draws smaller there.
 */
export function SiteFooterGate({ children }: { children: ReactNode }) {
  const pathname = usePathname() ?? '/';
  if (hasOwnChrome(pathname)) return null;
  if (!pathname.startsWith('/account/notifications')) return children;
  return (
    <div data-footer-screen="notifications" className="contents">
      {children}
    </div>
  );
}
