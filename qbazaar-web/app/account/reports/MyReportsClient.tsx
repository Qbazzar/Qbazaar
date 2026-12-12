'use client';

/**
 * My reports: the abuse reports the caller sent, newest first, one card per
 * report with its status. No frame of its own, so it reuses the support
 * ticket list layout. Auth-gated by the parent /account/layout.
 */
import { useState } from 'react';

import { EmptyState } from '@/components/design-system/EmptyState';
import { Icon } from '@/components/design-system/Icon';
import { FlagReportIcon } from '@/components/design-system/icons';
import { AccountPage } from '@/components/account/AccountPage';
import { PanelState } from '@/components/account/PanelState';
import { Pager } from '@/components/account/Pager';
import { ReportRow } from '@/components/reports/ReportRow';
import { useMyReportsQuery } from '@/lib/queries/reports';
import { t } from '@/lib/i18n/messages';

const PER_PAGE = 20;

export function MyReportsClient() {
  const [page, setPage] = useState(1);
  const { data, isLoading, isError } = useMyReportsQuery({ page, per_page: PER_PAGE });

  return (
    <AccountPage title={t('reports.mine.title')}>
      {isLoading ? <PanelState loading /> : null}
      {!isLoading && (isError || !data) ? <PanelState loading={false} message={t('common.error')} /> : null}
      {data && data.data.length === 0 ? (
        <EmptyState
          icon={<Icon icon={FlagReportIcon} size="lg" />}
          title={t('reports.mine.empty_title')}
          description={t('reports.mine.empty_description')}
          className="rounded-qb-2xl border border-qb-line bg-qb-surface py-20 shadow-qb-card"
        />
      ) : null}
      {data && data.data.length > 0 ? (
        <>
          <ul className="flex flex-col gap-4 qb-tablet:gap-6">
            {data.data.map((report) => (
              <li key={report.id}>
                <ReportRow report={report} />
              </li>
            ))}
          </ul>
          <Pager page={page} lastPage={data.meta.last_page} onChange={setPage} />
        </>
      ) : null}
    </AccountPage>
  );
}
