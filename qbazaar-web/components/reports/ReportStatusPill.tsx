import type { VariantProps } from 'class-variance-authority';

import { Badge, type badgeVariants } from '@/components/design-system/Badge';
import { statusChipClass } from '@/components/account/AdStatusBadge';
import { cn } from '@/lib/utils';
import type { ReportStatus } from '@/lib/api/types';

type Tone = NonNullable<VariantProps<typeof badgeVariants>['tone']>;

/** Waiting orange, under review blue, actioned green, dismissed grey: the same chips as the support tickets. */
const STATUS_TONES: Record<ReportStatus, Tone> = {
  pending: 'brand',
  reviewed: 'info',
  actioned: 'success',
  dismissed: 'neutral',
};

/** The label comes from the API, already in the caller's language. */
export function ReportStatusPill({ status, label, className }: { status: ReportStatus; label: string; className?: string }) {
  return (
    <Badge tone={STATUS_TONES[status]} font="label" className={cn(statusChipClass, className)}>
      {label}
    </Badge>
  );
}
