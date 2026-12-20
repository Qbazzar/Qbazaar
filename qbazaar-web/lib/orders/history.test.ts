import { beforeEach, describe, expect, it } from 'vitest';

import type { OrderHistoryEntry } from '@/lib/api/commerce-types';
import { setClientLocale } from '@/lib/i18n/locale';

import { historyLines } from './history';

const entry = (overrides: Partial<OrderHistoryEntry>): OrderHistoryEntry => ({
  id: 'h-1',
  subject: 'purchase_request',
  from_status: null,
  to_status: 'pending',
  actor_role: 'buyer',
  reason: null,
  created_at: '2026-10-04T09:00:00Z',
  ...overrides,
});

const plain = (text: string | null) => text?.replace(/[\u2068\u2069]/g, '') ?? null;

beforeEach(() => setClientLocale('en'));

describe('historyLines', () => {
  it('names the actor from the viewer\'s side', () => {
    const history = [
      entry({ id: 'a', actor_role: 'buyer' }),
      entry({ id: 'b', actor_role: 'seller' }),
      entry({ id: 'c', actor_role: 'platform' }),
      entry({ id: 'd', actor_role: 'system' }),
    ];

    expect(historyLines(history, 'buyer').map((line) => line.actor)).toEqual(['You', 'The seller', 'Q Bazaar team', 'Automatic']);
    expect(historyLines(history, 'seller').map((line) => line.actor)).toEqual(['The buyer', 'You', 'Q Bazaar team', 'Automatic']);
  });

  it('translates the reason keys and shows any other reason as the user wrote it', () => {
    const lines = historyLines(
      [
        entry({ id: 'a', reason: 'another_deal_accepted' }),
        entry({ id: 'b', reason: 'expired' }),
        entry({ id: 'c', reason: 'Changed my mind' }),
        entry({ id: 'd', reason: null }),
      ],
      'buyer',
    );

    expect(lines.map((line) => plain(line.reason))).toEqual([
      'Reason: Another deal for this ad was accepted',
      'Reason: Not answered in time',
      'Reason: Changed my mind',
      null,
    ]);
  });

  it('titles the receipt confirmation, an offer step and an unknown status', () => {
    const lines = historyLines(
      [
        entry({ id: 'a', subject: 'order', from_status: 'completed', to_status: 'buyer_received' }),
        entry({ id: 'b', subject: 'offer', to_status: 'countered' }),
        entry({ id: 'c', subject: 'order', to_status: 'brand_new_status' }),
      ],
      'buyer',
    );

    expect(lines.map((line) => line.title)).toEqual(['Receipt confirmed', 'Offer: Countered', 'Order: brand_new_status']);
  });

  it('speaks Arabic when the locale is Arabic', () => {
    setClientLocale('ar');

    const [line] = historyLines([entry({ actor_role: 'system', reason: 'ad_sold' })], 'buyer');

    expect(line.actor).toBe('تلقائي');
    expect(plain(line.reason)).toBe('السبب: تم بيع الإعلان');
  });
});
