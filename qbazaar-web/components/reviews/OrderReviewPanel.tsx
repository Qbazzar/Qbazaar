/**
 * The buyer's review of a completed order on the order page: "Your review"
 * for the buyer, "The buyer's review" for the seller. The design draws no
 * review panel, so it is the order page's panel with the stars, comment and
 * time of a SellerReviews row.
 */
import { CheckoutPanel } from '@/components/orders/CheckoutPanel';
import { Icon } from '@/components/design-system/Icon';
import { ClockIcon } from '@/components/design-system/icons';
import type { Order, OrderReview } from '@/lib/api/commerce-types';
import { formatTimeAgo } from '@/lib/ads/display';
import { getLocale } from '@/lib/i18n/locale';
import { t } from '@/lib/i18n/messages';

import { RatingStars } from './RatingStars';

export function OrderReviewPanel({ review, viewerRole }: { review: OrderReview; viewerRole: Order['viewer_role'] }) {
  const locale = getLocale();

  return (
    <CheckoutPanel
      title={t(viewerRole === 'seller' ? 'reviews.buyer_review' : 'reviews.your_review')}
      titleId="order-review"
    >
      <RatingStars value={review.rating} />
      {review.comment ? (
        <p dir="auto" className="mt-2 text-qb-caption leading-[1.5] break-words whitespace-pre-line text-qb-ink-muted">
          {review.comment}
        </p>
      ) : null}
      <p className="mt-2 flex items-center gap-1.5 text-qb-label text-qb-ink-subtle">
        <Icon icon={ClockIcon} size="sm" />
        {formatTimeAgo(review.created_at, locale)}
      </p>
    </CheckoutPanel>
  );
}
