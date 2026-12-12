'use client';

/**
 * Single chat message (365:14788, 604:33673) in the shared `ChatBubble`.
 *
 * - The sender's avatar shows on the first incoming message of a streak
 *   (tablet and up).
 * - For "mine" bubbles we paint a `read_at` indicator under the last one.
 */
import { Avatar } from '@/components/design-system/Avatar';
import type { Message } from '@/lib/api/types';
import { ChatBubble } from './ChatBubble';
import { formatClockTime } from './relative-time';
import { t } from '@/lib/i18n/messages';

interface Props {
  message: Message;
  isMine: boolean;
  showAvatar: boolean;
  isLastInOwnStreak: boolean;
  /** Set on a message that could not be sent: the bubble then offers Retry and Delete. */
  failure?: { onRetry: () => void; onDiscard: () => void; refusedReason?: string };
}

export function MessageBubble({
  message,
  isMine,
  showAvatar,
  isLastInOwnStreak,
  failure,
}: Props) {
  const time = formatClockTime(message.created_at);
  // Temporary client-side ids start with "temp-" — show a subtle muted state
  // so the user knows the message is in flight.
  const isPending = message.id.startsWith('temp-');

  return (
    <ChatBubble
      mine={isMine}
      title={time}
      pending={isPending || failure !== undefined}
      avatar={
        showAvatar ? (
          <Avatar
            name={message.sender.full_name}
            src={message.sender.avatar_thumb_url}
            tone="brand"
            className="mt-3 size-[53px] text-qb-brand-on-soft"
          />
        ) : null
      }
      meta={
        failure ? (
          <FailedSendActions {...failure} />
        ) : (
        <>
          <span>{time}</span>
          {isMine && isLastInOwnStreak && message.read_at ? (
            <span className="font-semibold text-qb-brand">
              · {t('messaging.read_indicator', 'تم القراءة')}
            </span>
          ) : null}
        </>
        )
      }
    >
      {message.type === 'image' && message.media ? (
        <a href={message.media.original_url ?? message.media.url} target="_blank" rel="noopener noreferrer" className="block">
          {/* Signed, short-lived URL from the API: plain img, so the optimiser never caches it. */}
          {/* eslint-disable-next-line @next/next/no-img-element */}
          <img
            src={message.media.url}
            alt={t('messaging.photo_alt')}
            loading="lazy"
            className="h-[150px] w-[200px] rounded-[14px] border border-qb-line object-cover"
          />
        </a>
      ) : null}
      {message.type === 'image' && !message.body ? null : message.body}
    </ChatBubble>
  );
}

function FailedSendActions({ onRetry, onDiscard, refusedReason }: { onRetry: () => void; onDiscard: () => void; refusedReason?: string }) {
  return (
    <span className="flex items-center gap-3">
      <span role="alert" className="font-semibold text-qb-danger">
        {refusedReason ?? t('messaging.not_sent')}
      </span>
      {refusedReason === undefined ? (
        <button type="button" onClick={onRetry} className="font-semibold text-qb-brand underline">
          {t('messaging.retry_send')}
        </button>
      ) : null}
      <button type="button" onClick={onDiscard} className="text-qb-ink-subtle underline">
        {t('messaging.discard_unsent')}
      </button>
    </span>
  );
}
