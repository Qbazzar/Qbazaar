import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import { t } from '@/lib/i18n/messages';

import { AvatarCropDialog, type AvatarCropDialogProps } from './AvatarCropDialog';

const cropperProps = vi.hoisted(() => ({ last: null as Record<string, unknown> | null }));

vi.mock('react-easy-crop', () => ({
  default: (props: Record<string, unknown>) => {
    cropperProps.last = props;
    return <div data-testid="cropper" />;
  },
}));

const area = { x: 10, y: 20, width: 100, height: 100 };

function renderDialog(overrides: Partial<AvatarCropDialogProps> = {}) {
  const props: AvatarCropDialogProps = {
    image: 'data:image/png;base64,AAAA',
    crop: { x: 0, y: 0 },
    zoom: 1,
    uploading: false,
    canSave: false,
    onCropChange: vi.fn(),
    onZoomChange: vi.fn(),
    onCropComplete: vi.fn(),
    onSave: vi.fn(),
    onClose: vi.fn(),
    ...overrides,
  };
  render(<AvatarCropDialog {...props} />);
  return props;
}

describe('AvatarCropDialog', () => {
  it('renders nothing while no photo is picked', () => {
    renderDialog({ image: null });
    expect(screen.queryByTestId('cropper')).toBeNull();
  });

  it('keeps the 1:1 round cover crop with a 260 px circle', () => {
    renderDialog();
    expect(cropperProps.last).toMatchObject({
      aspect: 1,
      objectFit: 'cover',
      cropShape: 'round',
      cropSize: { width: 260, height: 260 },
      showGrid: false,
    });
  });

  it('forwards the pixel area from the cropper to the parent', () => {
    const props = renderDialog();
    (cropperProps.last?.onCropComplete as (a: typeof area, p: typeof area) => void)(area, area);
    expect(props.onCropComplete).toHaveBeenCalledWith(area, area);
  });

  it('enables Save only once a crop area is known', () => {
    const props = renderDialog({ canSave: true });
    fireEvent.click(screen.getByRole('button', { name: t('account.avatar.crop_confirm') }));
    expect(props.onSave).toHaveBeenCalledTimes(1);
  });

  it('disables Save before the first crop area', () => {
    renderDialog({ canSave: false });
    expect(screen.getByRole('button', { name: t('account.avatar.crop_confirm') })).toBeDisabled();
  });
});
