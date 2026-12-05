import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { preparePhoto, sendPhoto, toastError } = vi.hoisted(() => ({
  preparePhoto: vi.fn(),
  sendPhoto: vi.fn(),
  toastError: vi.fn(),
}));

vi.mock('@/lib/toast', () => ({ toast: { error: toastError, success: vi.fn() } }));
vi.mock('@/lib/images/prepare-photo', () => ({ preparePhoto }));
vi.mock('@/hooks/useAuth', () => ({ useAuth: () => ({ user: { id: 'u1', phone_verified: true } }) }));
vi.mock('@/lib/queries/messaging', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/lib/queries/messaging')>()),
  useSendMessageMutation: () => ({ mutateAsync: vi.fn(), isPending: false }),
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
