import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import type { Message } from '@/lib/api/types';
import { t } from '@/lib/i18n/messages';

import { MessageBubble } from './MessageBubble';

function photoMessage(originalUrl: string | null): Message {
  return {
    id: 'm1',
    conversation_id: 'c1',
    sender_id: 'u2',
    body: '',
    type: 'image',
    read_at: null,
    created_at: '2026-12-05T10:00:00Z',
    sender: { id: 'u2', full_name: 'Noora Al Sulaiti', avatar_thumb_url: null },
    media: {
      id: '7',
      url: 'https://api.qbazaar.qa/api/v1/media/7/conversions/preview?signature=a',
      original_url: originalUrl,
      mime_type: 'image/jpeg',
      size_bytes: 1024,
    },
  };
}

function photoLink() {
  return screen.getByRole('img', { name: t('messaging.photo_alt') }).closest('a');
}

describe('MessageBubble', () => {
  it('opens the original of a photo', () => {
    const original = 'https://api.qbazaar.qa/api/v1/media/7/original?signature=b';
    render(<MessageBubble message={photoMessage(original)} isMine={false} showAvatar={false} isLastInOwnStreak={false} />);

    expect(photoLink()).toHaveAttribute('href', original);
  });

  it('opens the preview while the original is still withheld', () => {
    const message = photoMessage(null);
    render(<MessageBubble message={message} isMine={false} showAvatar={false} isLastInOwnStreak={false} />);

    expect(photoLink()).toHaveAttribute('href', message.media?.url);
  });
});
