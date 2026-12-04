'use client';

import { Dialog } from '@base-ui/react/dialog';

import { Icon } from '@/components/design-system/Icon';
import { InfoSquareIcon } from '@/components/design-system/icons';
import type { Locale } from '@/lib/i18n/locale';
import { t } from '@/lib/i18n/messages';
import { cn } from '@/lib/utils';
import type { BusinessProfile } from '@/lib/api/types';

import { cardSheet } from './card-sheet';
import { CompanyInfoList, companyInfoTitle } from './CompanyInfoCard';

interface CompanyInfoSheetProps {
  business: BusinessProfile;
  locale: Locale;
  className?: string;
}

/**
 * Below 1001 px the company's "Info" card leaves the page: an "Info ⓘ"
 * trigger under the tabs slides it up from the bottom (mobilemenu.js
 * .qb-cardsheet): r22 top corners, the darker backdrop, a 0.34 s slide.
 * Esc and the backdrop close it.
 */
export function CompanyInfoSheet({ business, locale, className }: CompanyInfoSheetProps) {
  return (
    <Dialog.Root>
      {/* "Info" is one of the words the reference sets at 500 (typo.js). */}
      <Dialog.Trigger className={cn(cardSheet.trigger, 'font-medium', className)}>
        {t('users.profile.info')}
        <Icon icon={InfoSquareIcon} className="size-[18px]" />
      </Dialog.Trigger>
      <Dialog.Portal>
        <Dialog.Backdrop className={cardSheet.backdrop} />
        <Dialog.Popup className={cardSheet.popup}>
          <Dialog.Title className={cn('font-qb', companyInfoTitle)}>{t('users.profile.info')}</Dialog.Title>
          <CompanyInfoList business={business} locale={locale} />
        </Dialog.Popup>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
