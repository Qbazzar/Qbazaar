'use client';

import { useRef, useState } from 'react';
import type { ChatImage } from '@/lib/api/types';
import { t } from '@/lib/i18n/messages';
import { cn } from '@/lib/utils';

/** Same box in every state, so the bubble never jumps when the photo arrives. */
const box = 'h-[150px] w-[200px] rounded-[14px] border border-qb-line';

interface Props {
  media: ChatImage;
  /** Asks the thread for a fresh signed link; resolves once the cache holds it. */
  onRefreshLink?: () => Promise<void>;
}

/** Answers from before `is_ready` existed carry no flag and count as ready. */
export function isPhotoReady(media: ChatImage): boolean {
  return media.is_ready !== false;
}

/**
 * A chat photo that waits for the server instead of showing the browser's
 * broken-image icon: a placeholder while the preview is made, one silent
 * refetch when a link has expired, then a tap-to-retry box.
 */
export function ChatPhoto({ media, onRefreshLink }: Props) {
  const [failed, setFailed] = useState(false);
  const [attempt, setAttempt] = useState(0);
  const refreshedRef = useRef(false);
  const urlRef = useRef(media.url);
  urlRef.current = media.url;

  if (!isPhotoReady(media)) {
    return <div role="status" aria-label={t('messaging.photo_pending')} className={cn(box, 'animate-pulse bg-qb-fill motion-reduce:animate-none')} />;
  }

  const handleError = async () => {
    if (refreshedRef.current || !onRefreshLink) {
      setFailed(true);
      return;
    }
    refreshedRef.current = true;
    const before = media.url;
    try {
      await onRefreshLink();
    } catch {
      setFailed(true);
      return;
    }
    // A new link re-renders the image by itself; the same one would never reload.
    if (urlRef.current === before) setFailed(true);
  };

  const retry = () => {
    refreshedRef.current = false;
    setFailed(false);
    setAttempt((n) => n + 1);
  };

  if (failed) {
    return (
      <button type="button" onClick={retry} className={cn(box, 'flex items-center justify-center bg-qb-fill p-3 text-center text-qb-caption text-qb-ink-subtle')}>
        {t('messaging.photo_failed')}
      </button>
    );
  }

  return (
    <a href={media.original_url ?? media.url} target="_blank" rel="noopener noreferrer" className="block">
      {/* Signed, short-lived URL from the API: plain img, and no extra query parameters, which would break the signature. */}
      {/* eslint-disable-next-line @next/next/no-img-element */}
      <img
        key={attempt}
        src={media.url}
        alt={t('messaging.photo_alt')}
        loading="lazy"
        onError={handleError}
        className={cn(box, 'object-cover')}
      />
    </a>
  );
}
