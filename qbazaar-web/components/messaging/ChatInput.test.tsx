import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { preparePhoto, sendPhoto, sendText, toastError } = vi.hoisted(() => ({
  preparePhoto: vi.fn(),
  sendText: vi.fn(),
  sendPhoto: vi.fn(),
  toastError: vi.fn(),
}));

vi.mock('@/lib/toast', () => ({ toast: { error: toastError, success: vi.fn() } }));
vi.mock('@/lib/images/prepare-photo', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/lib/images/prepare-photo')>()),
  preparePhoto,
}));
vi.mock('@/hooks/useAuth', () => ({ useAuth: () => ({ user: { id: 'u1', phone_verified: true } }) }));
vi.mock('@/lib/queries/messaging', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/lib/queries/messaging')>()),
  useSendMessageMutation: () => ({ mutateAsync: sendText, isPending: false }),
  useSendImageMessageMutation: () => ({ mutateAsync: sendPhoto, isPending: false }),
}));

import { setClientLocale } from '@/lib/i18n/locale';
import { t } from '@/lib/i18n/messages';

import { ChatInput } from './ChatInput';

function pickPhoto(file: File): void {
  fireEvent.change(screen.getByLabelText(t('messaging.attach_photo')), { target: { files: [file] } });
}

const cameraPhoto = () => new File([new Uint8Array([0xff, 0xd8, 0xff, 0xe1])], 'IMG_0001.JPG', { type: 'image/jpeg' });

beforeEach(() => {
  setClientLocale('en');
  vi.clearAllMocks();
  sendPhoto.mockResolvedValue({});
  sendText.mockResolvedValue({});
});

describe('ChatInput photos', () => {
  it('sends a re-encoded copy of the photo, never the picked file', async () => {
    const reencoded = new Blob(['fresh-jpeg'], { type: 'image/jpeg' });
    preparePhoto.mockResolvedValue({ blob: reencoded, width: 800, height: 600 });
    const original = cameraPhoto();
    render(<ChatInput conversationId="c1" />);

    pickPhoto(original);

    await waitFor(() => expect(sendPhoto).toHaveBeenCalledTimes(1));
    expect(preparePhoto).toHaveBeenCalledWith(original);
    const sent = sendPhoto.mock.calls[0]?.[0] as { conversationId: string; image: File };
    expect(sent.conversationId).toBe('c1');
    expect(sent.image).not.toBe(original);
    expect(sent.image.type).toBe('image/jpeg');
    expect(sent.image.size).toBe(reencoded.size);
  });

  it('sends nothing when the photo cannot be read', async () => {
    preparePhoto.mockRejectedValue(new Error('undecodable'));
    render(<ChatInput conversationId="c1" />);

    pickPhoto(cameraPhoto());

    await waitFor(() => expect(toastError).toHaveBeenCalledWith(t('post_ad.photos.failed_process')));
    expect(sendPhoto).not.toHaveBeenCalled();
  });
});

describe('ChatInput photo size', () => {
  it('accepts a 6 MB original because it is shrunk to about 1 MB before sending', async () => {
    preparePhoto.mockResolvedValue({ blob: new Blob(['x'], { type: 'image/jpeg' }), width: 10, height: 10 });
    const big = new File([new Uint8Array(6 * 1024 * 1024)], 'big.jpg', { type: 'image/jpeg' });
    render(<ChatInput conversationId="c1" />);

    pickPhoto(big);

    await waitFor(() => expect(sendPhoto).toHaveBeenCalledTimes(1));
    expect(toastError).not.toHaveBeenCalled();
  });

  it('refuses an original above 12 MB and says so', () => {
    const huge = new File([new Uint8Array(13 * 1024 * 1024)], 'huge.jpg', { type: 'image/jpeg' });
    render(<ChatInput conversationId="c1" />);

    pickPhoto(huge);

    expect(toastError).toHaveBeenCalledWith(t('messaging.photo_too_large'));
    expect(t('messaging.photo_too_large')).toContain('12');
    expect(preparePhoto).not.toHaveBeenCalled();
  });
});

describe('ChatInput text sending', () => {
  async function type(text: string): Promise<void> {
    const box = screen.getByRole('textbox');
    fireEvent.change(box, { target: { value: text } });
    fireEvent.keyDown(box, { key: 'Enter' });
  }

  it('gives every message its own idempotency key', async () => {
    render(<ChatInput conversationId="c1" />);

    await type('first');
    await waitFor(() => expect(sendText).toHaveBeenCalledTimes(1));
    await type('second');
    await waitFor(() => expect(sendText).toHaveBeenCalledTimes(2));

    const keys = sendText.mock.calls.map((call) => (call[0] as { idempotencyKey: string }).idempotencyKey);
    expect(keys[0]).toBeTruthy();
    expect(keys[1]).toBeTruthy();
    expect(keys[0]).not.toBe(keys[1]);
  });

  it('leaves the box empty when a send fails, because the message waits in the thread with Retry', async () => {
    sendText.mockRejectedValue(new Error('network down'));
    render(<ChatInput conversationId="c1" />);

    await type('lost in transit');

    await waitFor(() => expect(toastError).toHaveBeenCalled());
    expect(screen.getByRole('textbox')).toHaveValue('');
  });
});
