import { Icon } from '@/components/design-system/Icon';
import { formatLongDate } from '@/components/account/format';
import { ClockIcon, FlagReportIcon } from '@/components/design-system/icons';
import { getLocale } from '@/lib/i18n/locale';
import { t } from '@/lib/i18n/messages';
import type { Report } from '@/lib/api/types';

import { ReferenceText } from './ReferenceText';
import { ReportStatusPill } from './ReportStatusPill';

const KNOWN_TARGETS: readonly string[] = ['ad', 'user', 'conversation', 'message'];

/** Reads the line under the reference; every part the API did not give (or this build does not know) is left out. */
function describeReport(report: Report): string {
  const target = KNOWN_TARGETS.includes(report.target_type) ? t(`reports.mine.target.${report.target_type}`) : '';
  const category =
    report.category_label?.[getLocale()] || t(`reports.categories.${report.category}.label`, '');
  return [target, category].filter(Boolean).join(' · ');
}

/** One report the caller sent, in the card style of the support ticket rows. */
export function ReportRow({ report }: { report: Report }) {
  const description = describeReport(report);
  return (
    <article className="flex items-center gap-4 rounded-qb-2xl border border-qb-line bg-qb-surface p-[17px] font-qb shadow-qb-card qb-tablet:gap-6 qb-tablet:px-6 qb-tablet:py-5">
      <span
        aria-hidden="true"
        className="hidden size-[60px] shrink-0 items-center justify-center rounded-qb-xl border border-qb-line bg-qb-surface text-qb-ink-body shadow-qb-card qb-tablet:flex"
      >
        <Icon icon={FlagReportIcon} size="lg" />
      </span>

      <div className="min-w-0 flex-1">
        <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
          <h2 className="min-w-0 text-qb-h5 font-semibold tracking-normal break-words text-qb-ink-title qb-desktop:text-qb-h3">
            <ReferenceText messageKey="reports.mine.reference" reference={report.reference} />
          </h2>
          <ReportStatusPill status={report.status} label={report.status_label} />
        </div>
        {description ? <p className="mt-2 text-qb-caption text-qb-ink-subtle qb-desktop:text-qb-body">{description}</p> : null}
        <p className="mt-3 flex items-center gap-1.5 text-qb-caption text-qb-ink-subtle qb-desktop:text-qb-body">
          <Icon icon={ClockIcon} />
          <time dateTime={report.created_at}>{formatLongDate(report.created_at)}</time>
        </p>
      </div>
    </article>
  );
}
