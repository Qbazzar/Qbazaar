import type { ReactNode } from 'react';
import Link from 'next/link';

import type { BreadcrumbItem } from '@/components/design-system/Breadcrumb';
import { buttonVariants } from '@/components/design-system/Button';
import { SearchXIcon } from '@/components/design-system/icons';
import { PageShell } from '@/components/design-system/PageShell';
import { StateIcon, StatePanel } from '@/components/design-system/StatePanel';
import { t } from '@/lib/i18n/messages';

interface NotFoundViewProps {
  /** Crumbs before the current page; the trail always starts at Home. */
  trail?: BreadcrumbItem[];
  heading?: string;
  description?: string;
  /** Replaces the default "Back to home" and "Search" links. */
  actions?: ReactNode;
}

/** Missing page or record, built like the "Search Not Found" screens (655:55973, 655:55238, 608:26579). */
export function NotFoundView({ trail = [], heading, description, actions }: NotFoundViewProps) {
  const title = t('errors.not_found_title');

  return (
    <PageShell breadcrumb={[{ label: t('home.breadcrumb'), href: '/' }, ...trail, { label: title }]} title={title}>
      <StatePanel
        icon={<StateIcon icon={SearchXIcon} tone="muted" />}
        title={heading ?? t('errors.not_found_heading')}
        description={description ?? t('errors.not_found_body')}
        action={
          <div className="flex flex-wrap justify-center gap-3">
            {actions ?? (
              <>
                <Link href="/" className={buttonVariants({ size: 'sm' })}>
                  {t('errors.back_home')}
                </Link>
                <Link href="/search" className={buttonVariants({ variant: 'outline', size: 'sm' })}>
                  {t('errors.search_site')}
                </Link>
              </>
            )}
          </div>
        }
      />
    </PageShell>
  );
}
