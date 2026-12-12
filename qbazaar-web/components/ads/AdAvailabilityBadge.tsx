import { Badge } from '@/components/design-system/Badge';
import { t } from '@/lib/i18n/messages';
import type { AdAvailability } from '@/lib/api/types';

/** "Sold" or "No longer available" on a saved ad or a chat about it; nothing while the ad can still be bought. */
export function AdAvailabilityBadge({ availability, className }: { availability?: AdAvailability; className?: string }) {
  if (availability !== 'sold' && availability !== 'unavailable') return null;

  return (
    <Badge tone="neutral" size="sm" className={className}>
      {t(`ads.availability.${availability}`)}
    </Badge>
  );
}
