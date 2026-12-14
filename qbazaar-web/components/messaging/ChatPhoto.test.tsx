import { act, fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import type { ChatImage } from '@/lib/api/types';
import { setClientLocale } from '@/lib/i18n/locale';
import { t } from '@/lib/i18n/messages';

import { ChatPhoto } from './ChatPhoto';

function media(over: Partial<ChatImage> = {}): ChatImage {
  return { id: '7', url: 'https://api.test/media/7?signature=a', original_url: null, mime_type: 'image/jpeg', size_bytes: 1, ...over };
}

beforeEach(() => setClientLocale('en'));

describe('ChatPhoto', () => {
  it('shows a placeholder, never an image, while the photo is not ready', () => {
    render(<ChatPhoto media={media({ is_ready: false })} />);

    expect(screen.getByRole('status', { name: t('messaging.photo_pending') })).toBeInTheDocument();
    expect(screen.queryByRole('img')).toBeNull();
  });

  it('becomes the photo when the same message turns ready', () => {
    const { rerender } = render(<ChatPhoto media={media({ is_ready: false })} />);
    rerender(<ChatPhoto media={media({ is_ready: true })} />);

    expect(screen.getByRole('img', { name: t('messaging.photo_alt') })).toHaveAttribute('src', 'https://api.test/media/7?signature=a');
    expect(screen.queryByRole('status')).toBeNull();
  });

  it('treats an answer without the flag as ready', () => {
    render(<ChatPhoto media={media()} />);

    expect(screen.getByRole('img')).toBeInTheDocument();
  });

  it('refetches once for a fresh link when the image fails, without touching the link', async () => {
    const refresh = vi.fn().mockResolvedValue(undefined);
    const { rerender } = render(<ChatPhoto media={media()} onRefreshLink={refresh} />);

    await act(async () => {
      fireEvent.error(screen.getByRole('img'));
    });
    expect(refresh).toHaveBeenCalledTimes(1);
    rerender(<ChatPhoto media={media({ url: 'https://api.test/media/7?signature=b' })} onRefreshLink={refresh} />);

    expect(screen.getByRole('img')).toHaveAttribute('src', 'https://api.test/media/7?signature=b');
  });

  it('shows the retry state after the second failure and retries only on a tap', async () => {
    const refresh = vi.fn().mockResolvedValue(undefined);
    const { rerender } = render(<ChatPhoto media={media()} onRefreshLink={refresh} />);

    await act(async () => {
      fireEvent.error(screen.getByRole('img'));
    });
    rerender(<ChatPhoto media={media({ url: 'https://api.test/media/7?signature=b' })} onRefreshLink={refresh} />);
    await act(async () => {
      fireEvent.error(screen.getByRole('img'));
    });

    expect(refresh).toHaveBeenCalledTimes(1);
    expect(screen.queryByRole('img')).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: t('messaging.photo_failed') }));
    expect(screen.getByRole('img')).toBeInTheDocument();
  });

  it('shows the retry state when the refetch brings no new link', async () => {
    render(<ChatPhoto media={media()} onRefreshLink={vi.fn().mockResolvedValue(undefined)} />);

    await act(async () => {
      fireEvent.error(screen.getByRole('img'));
    });
    await act(async () => {
      fireEvent.error(screen.getByRole('img'));
    });

    expect(screen.getByRole('button', { name: t('messaging.photo_failed') })).toBeInTheDocument();
  });
});
