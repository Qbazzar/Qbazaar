import type { DealRole, OrderHistoryEntry } from '@/lib/api/commerce-types';
import { t } from '@/lib/i18n/messages';

import { isolate } from './text';

/** Reason keys the API sends for automatic changes; anything else is the user's own text. */
const REASON_KEYS = new Set(['expired', 'ad_sold', 'ad_unavailable', 'another_deal_accepted']);

const STATUS_NAMESPACE = { purchase_request: 'request', offer: 'offer', order: 'order' } as const;

export interface HistoryLine {
  id: string;
  title: string;
  actor: string;
  at: string;
  reason: string | null;
}

/** Who did it, from the viewer's side: "You", "The buyer", "QBazaar team" or "Automatic". */
export function historyActor(actor: OrderHistoryEntry['actor_role'], viewer: DealRole): string {
  return t(`orders.detail.history.actor.${actor === viewer ? 'you' : actor}`);
}

function historyReason(reason: string | null): string | null {
  if (!reason) return null;
  const text = REASON_KEYS.has(reason) ? t(`orders.detail.history.reason.${reason}`) : isolate(reason);
  return t('orders.detail.history.reason_line', { reason: text });
}

function historyTitle(entry: OrderHistoryEntry): string {
  if (entry.subject === 'order' && entry.to_status === 'buyer_received') return t('orders.detail.history.buyer_received');
  const status = t(`orders.status.${STATUS_NAMESPACE[entry.subject]}.${entry.to_status}`, entry.to_status);
  return t('orders.detail.history.entry', { subject: t(`orders.detail.history.subject.${entry.subject}`), status });
}

export function historyLines(history: OrderHistoryEntry[], viewer: DealRole): HistoryLine[] {
  return history.map((entry) => ({
    id: entry.id,
    title: historyTitle(entry),
    actor: historyActor(entry.actor_role, viewer),
    at: entry.created_at,
    reason: historyReason(entry.reason),
  }));
}
