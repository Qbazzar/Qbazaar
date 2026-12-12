import { t } from '@/lib/i18n/messages';
import { cn } from '@/lib/utils';
import type { AdStatusReason as StatusReason } from '@/lib/api/types';

/** Why staff rejected or suspended the ad, next to its status chip; only the owner's payloads carry it. */
export function AdStatusReason({ reason, className }: { reason?: StatusReason | null; className?: string }) {
  if (!reason) return null;

  return (
    <p className={cn('text-qb-body-sm text-qb-danger', className)}>
      <bdi>{t('ads.status_reason', { reason: reason.label })}</bdi>
    </p>
  );
}
