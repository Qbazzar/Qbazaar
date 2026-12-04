'use client';

/**
 * "Rate the seller" dialog of a completed order: five stars (a radio group),
 * an optional comment and "Submit review". The design draws no review form,
 * so it is built from the design system's Modal, Textarea and Button. The
 * API decides who may rate (`can_review` on the order); its refusals
 * (REVIEW_001..003) are explained in words.
 */
import { useId, useState } from 'react';
import { toast } from '@/lib/toast';

import { Button } from '@/components/design-system/Button';
import { LoaderCircleIcon, StarIcon } from '@/components/design-system/icons';
import { Textarea } from '@/components/design-system/Input';
import { Modal } from '@/components/design-system/Modal';
import { useIdempotencyKey } from '@/hooks/useIdempotencyKey';
import { ApiClientError } from '@/lib/api/auth';
import { formatNumber } from '@/lib/i18n/format';
import { getLocale } from '@/lib/i18n/locale';
import { t } from '@/lib/i18n/messages';
import { dealErrorMessage, isHandledGlobally } from '@/lib/orders/errors';
import { useCreateReviewMutation } from '@/lib/queries/orders';
import { cn } from '@/lib/utils';

const MAX_RATING = 5;
/** The API's `qbazaar.reviews.comment_max_length`. */
export const REVIEW_COMMENT_MAX = 1000;

const REVIEW_ERROR_KEYS: Record<string, string> = {
  REVIEW_001: 'reviews.errors.not_eligible',
  REVIEW_002: 'reviews.errors.already',
  REVIEW_003: 'reviews.errors.own',
};

/** A refusal means the order changed under the page (reviewed, disputed): the dialog closes on it. */
function reviewRefusal(error: unknown): string | null {
  if (!(error instanceof ApiClientError)) return null;
  return REVIEW_ERROR_KEYS[error.code] ?? null;
}

interface ReviewDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  orderId: string;
  sellerId: string | null;
}

export function ReviewDialog({ open, onOpenChange, orderId, sellerId }: ReviewDialogProps) {
  const mutation = useCreateReviewMutation(orderId, sellerId);
  const reviewKey = useIdempotencyKey();
  const [rating, setRating] = useState(0);
  const [comment, setComment] = useState('');
  const [missingRating, setMissingRating] = useState(false);
  const starsName = useId();
  const commentId = useId();
  const errorId = useId();
  const locale = getLocale();

  const changeOpen = (next: boolean) => {
    if (!next) setMissingRating(false);
    onOpenChange(next);
  };

  const submit = async () => {
    if (mutation.isPending) return;
    if (rating < 1) {
      setMissingRating(true);
      return;
    }
    try {
      await mutation.mutateAsync({
        payload: { rating, comment: comment.trim() || null },
        idempotencyKey: reviewKey.key,
      });
      reviewKey.renew();
      setRating(0);
      setComment('');
      changeOpen(false);
      toast.success(t('reviews.submit_success'));
    } catch (error) {
      if (isHandledGlobally(error)) return;
      const refusal = reviewRefusal(error);
      if (refusal) changeOpen(false);
      toast.error(refusal ? t(refusal) : dealErrorMessage(error));
    }
  };

  const choose = (value: number) => {
    setRating(value);
    setMissingRating(false);
  };

  return (
    <Modal open={open} onOpenChange={changeOpen} showCloseButton title={t('reviews.rate_seller')}>
      <fieldset aria-describedby={missingRating ? errorId : undefined}>
        <legend className="sr-only">{t('reviews.rating_label')}</legend>
        <div className="flex items-center justify-center gap-1 py-2">
          {Array.from({ length: MAX_RATING }, (_, index) => {
            const value = index + 1;
            return (
              <label
                key={value}
                className="cursor-pointer rounded-qb-sm p-1 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-qb-brand-active"
              >
                <input
                  type="radio"
                  name={starsName}
                  value={value}
                  checked={rating === value}
                  onChange={() => choose(value)}
                  className="sr-only"
                />
                <StarIcon
                  aria-hidden
                  className={cn('size-8 transition-colors', value <= rating ? 'fill-qb-brand text-qb-brand' : 'text-qb-ink-disabled')}
                />
                <span className="sr-only">
                  {t('reviews.stars', { count: formatNumber(value, locale), max: formatNumber(MAX_RATING, locale) })}
                </span>
              </label>
            );
          })}
        </div>
        {missingRating ? (
          <p id={errorId} role="alert" className="text-center text-qb-caption text-qb-danger">
            {t('reviews.errors.rating_required')}
          </p>
        ) : null}
      </fieldset>

      <label htmlFor={commentId} className="sr-only">
        {t('reviews.comment_label')}
      </label>
      <Textarea
        id={commentId}
        value={comment}
        onChange={(event) => setComment(event.target.value)}
        rows={3}
        maxLength={REVIEW_COMMENT_MAX}
        placeholder={t('reviews.comment_placeholder')}
        className="mt-3"
      />

      <div className="mt-6 flex flex-col-reverse gap-3 qb-tablet:flex-row qb-tablet:justify-end">
        <Button variant="outline" onClick={() => changeOpen(false)}>
          {t('common.cancel')}
        </Button>
        <Button aria-disabled={mutation.isPending || undefined} onClick={() => void submit()}>
          {mutation.isPending ? <LoaderCircleIcon className="animate-spin" aria-hidden /> : null}
          {t('reviews.submit')}
        </Button>
      </div>
    </Modal>
  );
}
