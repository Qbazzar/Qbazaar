import { Icon } from '@/components/design-system/Icon';
import { CheckIcon } from '@/components/design-system/icons';
import type { Order, OrderHistoryEntry } from '@/lib/api/commerce-types';
import { t } from '@/lib/i18n/messages';
import { formatDateTime, isoDate } from '@/lib/orders/dates';
import { historyActor, historyLines } from '@/lib/orders/history';
import { orderTimeline } from '@/lib/orders/status';
import { cn } from '@/lib/utils';

/** The order's steps as a vertical list: done, the current one, and what comes next. */
export function OrderTimeline({ order }: { order: Order }) {
  const steps = orderTimeline(order);

  return (
    <ol className="flex flex-col font-qb">
      {steps.map((step, index) => {
        const isLast = index === steps.length - 1;
        return (
          <li
            key={step.key}
            aria-current={step.state === 'current' ? 'step' : undefined}
            className="relative flex gap-3 pb-6 last:pb-0"
          >
            {!isLast ? (
              <span
                aria-hidden="true"
                className={cn('absolute start-[13px] top-7 bottom-1 w-0.5 rounded-qb-pill', step.state === 'done' ? 'bg-qb-brand' : 'bg-qb-line')}
              />
            ) : null}
            <span
              aria-hidden="true"
              className={cn(
                'relative flex size-7 shrink-0 items-center justify-center rounded-full border-2',
                step.state === 'done' && 'border-qb-brand bg-qb-brand text-qb-on-brand',
                step.state === 'current' && 'border-qb-brand bg-qb-surface',
                step.state === 'upcoming' && 'border-qb-line bg-qb-surface',
              )}
            >
              {step.state === 'done' ? <Icon icon={CheckIcon} size="sm" /> : null}
              {step.state === 'current' ? <span className="size-2.5 rounded-full bg-qb-brand" /> : null}
            </span>
            <div className="min-w-0 pt-0.5">
              <p className={cn('text-qb-body font-medium', step.state === 'upcoming' ? 'text-qb-ink-subtle' : 'text-qb-ink')}>
                {t(`orders.detail.step.${step.key}`)}
              </p>
              <p className="mt-0.5 text-qb-caption text-qb-ink-subtle">
                {step.at ? <time dateTime={isoDate(step.at)}>{formatDateTime(step.at)}</time> : t('orders.detail.step_pending')}
                {step.key === 'handed_over' && step.at && order.completed_by
                  ? ` · ${historyActor(order.completed_by, order.viewer_role)}`
                  : null}
              </p>
            </div>
          </li>
        );
      })}
    </ol>
  );
}

/**
 * Every recorded stage change of the deal (request or offer, then the order)
 * with who did it, when and why. Old orders have none, so nothing shows.
 */
export function OrderHistoryList({ history, viewerRole }: { history: OrderHistoryEntry[]; viewerRole: Order['viewer_role'] }) {
  if (history.length === 0) return null;
  const lines = historyLines(history, viewerRole);

  return (
    <section aria-labelledby="order-history" className="flex flex-col gap-3 border-t border-qb-line pt-4 font-qb">
      <h3 id="order-history" className="text-qb-caption font-medium text-qb-ink-subtle">
        {t('orders.detail.history.title')}
      </h3>
      <ul className="flex flex-col gap-3">
        {lines.map((line) => (
          <li key={line.id} className="text-qb-caption">
            <p className="font-medium text-qb-ink">{line.title}</p>
            <p className="mt-0.5 text-qb-ink-subtle">
              {t('orders.detail.history.meta', { actor: line.actor, date: formatDateTime(line.at) })}
            </p>
            {line.reason ? (
              <p dir="auto" className="mt-0.5 text-start break-words whitespace-pre-wrap text-qb-ink-secondary">
                {line.reason}
              </p>
            ) : null}
          </li>
        ))}
      </ul>
    </section>
  );
}
