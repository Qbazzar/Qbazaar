import { act, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vitest';

import { setClientLocale } from '@/lib/i18n/locale';
import { toast } from '@/lib/toast';

import { LazyToaster } from './lazy-toaster';

describe('LazyToaster', () => {
  beforeEach(() => setClientLocale('en'));

  it('renders nothing until a toast or an idle page asks for the Toaster', () => {
    const { container } = render(<LazyToaster />);

    expect(container).toBeEmptyDOMElement();
  });

  it('loads the Toaster with the first toast and shows that toast as the design banner', async () => {
    render(<LazyToaster />);

    act(() => toast.success('Report submitted. Thank you.'));

    const banner = (await screen.findByText('Report submitted. Thank you.', undefined, { timeout: 3000 })).closest<HTMLElement>('[data-sonner-toast]');
    expect(banner).toHaveAttribute('data-type', 'success');
    expect(banner?.closest('[data-sonner-toaster]')).toHaveAttribute('data-y-position', 'top');

    act(() => toast.error('Something went wrong'));
    expect(await screen.findByText('Something went wrong')).toBeInTheDocument();
  });
});
