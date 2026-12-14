import type { ImgHTMLAttributes } from 'react';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const push = vi.fn();
vi.mock('next/navigation', () => ({ useRouter: () => ({ push, replace: vi.fn() }), usePathname: () => '/checkout/order-1' }));
vi.mock('@/lib/api/orders', () => ({ getCheckout: vi.fn(), submitCheckout: vi.fn(), saveAddress: vi.fn() }));
vi.mock('@/lib/api/ads', () => ({ getAd: vi.fn() }));
vi.mock('next/image', () => ({
  default: ({ fill, ...props }: ImgHTMLAttributes<HTMLImageElement> & { fill?: boolean }) => <img data-fill={fill} {...props} />,
}));

import { getAd } from '@/lib/api/ads';
import { ApiClientError } from '@/lib/api/auth';
import { getCheckout, saveAddress, submitCheckout } from '@/lib/api/orders';
import type { Ad, User } from '@/lib/api/types';
import { setClientLocale } from '@/lib/i18n/locale';
import { buildCheckout, buildOrder } from '@/lib/orders/test-fixtures';
import { useAuthStore } from '@/store/auth';

import { withPayments } from '@/components/features/test-helpers';

import { CheckoutView } from './CheckoutView';
import { renderWithClient } from './test-utils';

const savedAddress = {
  id: 'addr-1',
  label: 'Home',
  full_name: 'Hessa Al Mulla',
  phone: '+97479000003',
  street: 'Al Sadd Street',
  house_number: '12',
  supplement: null,
  city: 'Doha',
  postal_code: null,
  location_id: null,
  is_default: true,
  created_at: '2026-10-01T10:00:00Z',
  updated_at: '2026-10-01T10:00:00Z',
};

beforeEach(() => {
  setClientLocale('en');
  vi.clearAllMocks();
  useAuthStore.setState({
    user: { id: 'buyer-1', full_name: 'Hessa Al Mulla', phone: '+97479000003' } as User,
    accessToken: 'AT',
    isHydrated: true,
  });
  vi.mocked(submitCheckout).mockResolvedValue(buildOrder({ id: 'order-1', status: 'awaiting_handover' }));
  vi.mocked(getAd).mockRejectedValue(new ApiClientError({ status: 404, code: 'AD_NOT_FOUND', messageKey: 'x', message: 'Not found' }));
});

describe('CheckoutView', () => {
  it("shows the item's photo and seller in the summary", async () => {
    vi.mocked(getCheckout).mockResolvedValue(buildCheckout({ order: buildOrder({ id: 'order-1' }) }));
    vi.mocked(getAd).mockResolvedValue({
      id: '01m48bam2zb1w4zm15wjes1esj',
      images: [{ sizes: { thumbnail: 'https://cdn.test/thumb.webp', medium: 'https://cdn.test/medium.webp' } }],
      user: { full_name: 'Mark Toro', business_name: null },
    } as unknown as Ad);
    const { container } = renderWithClient(<CheckoutView orderId="order-1" />);

    expect(await screen.findByText('Sold by ⁨Mark Toro⁩')).toBeInTheDocument();
    expect(container.querySelector('img[src="https://cdn.test/thumb.webp"]')).not.toBeNull();
    expect(getAd).toHaveBeenCalledWith('01m48bam2zb1w4zm15wjes1esj', 'en');
  });

  it('falls back to the order number when the ad is gone', async () => {
    vi.mocked(getCheckout).mockResolvedValue(buildCheckout({ order: buildOrder({ id: 'order-1' }) }));
    renderWithClient(<CheckoutView orderId="order-1" />);

    expect(await screen.findByText(/^Order #/)).toBeInTheDocument();
    expect(screen.queryByText(/Sold by/)).not.toBeInTheDocument();
  });

  it('the trail leads from Home to the ad being bought, as the design\'s Product step does', async () => {
    vi.mocked(getCheckout).mockResolvedValue(buildCheckout({ order: buildOrder({ id: 'order-1' }) }));
    renderWithClient(<CheckoutView orderId="order-1" />);

    const trail = await screen.findByRole('navigation', { name: 'Breadcrumb' });
    const adLink = await within(trail).findByRole('link', { name: /200 L aquarium with fish/ });
    expect(adLink).toHaveAttribute('href', '/ads/01m48bam2zb1w4zm15wjes1esj');
    expect(within(trail).queryByRole('link', { name: 'My orders' })).not.toBeInTheDocument();
  });

  it('draws the section headings without a divider while payments are off, as the design does', async () => {
    vi.mocked(getCheckout).mockResolvedValue(buildCheckout({ order: buildOrder({ id: 'order-1' }) }));
    renderWithClient(<CheckoutView orderId="order-1" />);

    const heading = await screen.findByRole('heading', { name: 'Payment method' });
    expect(heading.parentElement).not.toHaveClass('border-b');
  });

  it('keeps the divided headings and the visible title while payments are on', async () => {
    vi.mocked(getCheckout).mockResolvedValue(buildCheckout({ order: buildOrder({ id: 'order-1' }) }));
    renderWithClient(withPayments(<CheckoutView orderId="order-1" />, true));

    const heading = await screen.findByRole('heading', { name: 'Payment method' });
    expect(heading.parentElement).toHaveClass('border-b');
    expect(screen.getByRole('heading', { level: 1 })).not.toHaveClass('qb-tablet:sr-only');
  });

  it('shows only the trail on tablets while payments are off, the title staying for screen readers', async () => {
    vi.mocked(getCheckout).mockResolvedValue(buildCheckout({ order: buildOrder({ id: 'order-1' }) }));
    renderWithClient(<CheckoutView orderId="order-1" />);

    expect(await screen.findByRole('heading', { level: 1 })).toHaveClass('qb-tablet:sr-only');
  });

  it('holds the subtitle line while the ad loads, so the summary does not jump', async () => {
    vi.mocked(getCheckout).mockResolvedValue(buildCheckout({ order: buildOrder({ id: 'order-1' }) }));
    vi.mocked(getAd).mockReturnValue(new Promise(() => {}));
    renderWithClient(<CheckoutView orderId="order-1" />);

    const title = (await screen.findAllByText(buildOrder({ id: 'order-1' }).ad.title))[0];
    const placeholder = title.closest('div')!.querySelector('p[aria-hidden="true"]');
    expect(placeholder).not.toBeNull();
    expect(placeholder?.textContent).toBe(' ');
  });

  it('confirms a pickup order paid in cash and keeps the confirmation once the order moves on', async () => {
    vi.mocked(getCheckout)
      .mockResolvedValueOnce(buildCheckout({ order: buildOrder({ id: 'order-1' }) }))
      .mockResolvedValue(buildCheckout({ order: buildOrder({ id: 'order-1', status: 'awaiting_handover' }) }));
    renderWithClient(<CheckoutView orderId="order-1" />);

    expect(await screen.findByRole('radio', { name: /Pickup/ })).toBeChecked();
    expect(screen.getByRole('radio', { name: /Cash/ })).toBeChecked();
    expect(screen.getAllByText('QAR 1,550.00')).toHaveLength(2);

    await userEvent.click(screen.getByRole('button', { name: 'Confirm order' }));

    await waitFor(() =>
      expect(submitCheckout).toHaveBeenCalledWith('order-1', { fulfillment: 'pickup', payment_method: 'cash' }, expect.any(String)),
    );
    const dialog = await screen.findByRole('dialog', { name: 'Order confirmed' });
    expect(within(dialog).getByRole('link', { name: 'View order' })).toHaveAttribute('href', '/account/orders/order-1');
    await waitFor(() => expect(getCheckout).toHaveBeenCalledTimes(2));
    expect(screen.getByRole('dialog', { name: 'Order confirmed' })).toBeInTheDocument();
  });

  it('sends a typed delivery address after checking it, with the delivery fee in the total', async () => {
    vi.mocked(getCheckout).mockResolvedValue(buildCheckout({ order: buildOrder({ id: 'order-1' }) }));
    renderWithClient(<CheckoutView orderId="order-1" />);

    await userEvent.click(await screen.findByRole('radio', { name: /Delivery/ }));
    expect(screen.getByText('QAR 1,565.00')).toBeInTheDocument();
    expect(screen.getByLabelText(/Full name/)).toHaveValue('Hessa Al Mulla');

    await userEvent.click(screen.getByRole('button', { name: 'Confirm order' }));
    expect((await screen.findAllByText('This field is required.')).length).toBe(3);
    expect(submitCheckout).not.toHaveBeenCalled();

    await userEvent.click(screen.getByLabelText(/^Street/));
    await userEvent.paste('Al Sadd Street');
    await userEvent.click(screen.getByLabelText(/Building or house number/));
    await userEvent.paste('12');
    await userEvent.click(screen.getByLabelText(/^City/));
    await userEvent.paste('Doha');
    await userEvent.click(screen.getByRole('button', { name: 'Confirm order' }));

    await waitFor(() =>
      expect(submitCheckout).toHaveBeenCalledWith(
        'order-1',
        {
          fulfillment: 'delivery',
          payment_method: 'cash',
          address: {
            full_name: 'Hessa Al Mulla',
            phone: '+97479000003',
            street: 'Al Sadd Street',
            house_number: '12',
            supplement: null,
            city: 'Doha',
            postal_code: null,
          },
        },
        expect.any(String),
      ),
    );
  });

  it('uses the default saved address for delivery', async () => {
    vi.mocked(getCheckout).mockResolvedValue(
      buildCheckout({ order: buildOrder({ id: 'order-1' }), fulfillment_options: ['delivery'], saved_addresses: [savedAddress] }),
    );
    renderWithClient(<CheckoutView orderId="order-1" />);

    // The chosen address shows as text with an Edit link (682:32513).
    const panel = (await screen.findByRole('heading', { name: 'Shipping address' })).closest('section')!;
    expect(within(panel).getByText('Al Sadd Street', { exact: false })).toBeInTheDocument();
    expect(within(panel).queryByRole('radio')).not.toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Confirm order' }));

    await waitFor(() =>
      expect(submitCheckout).toHaveBeenCalledWith(
        'order-1',
        { fulfillment: 'delivery', payment_method: 'cash', address_id: 'addr-1' },
        expect.any(String),
      ),
    );
  });

  it('edits the address: Cancel goes back, Save Address checks and saves a typed one', async () => {
    vi.mocked(getCheckout).mockResolvedValue(
      buildCheckout({ order: buildOrder({ id: 'order-1' }), fulfillment_options: ['delivery'], saved_addresses: [savedAddress] }),
    );
    vi.mocked(saveAddress).mockResolvedValue({ ...savedAddress, id: 'addr-2', label: null, is_default: false, street: 'Corniche Street', house_number: '7' });
    renderWithClient(<CheckoutView orderId="order-1" />);

    await userEvent.click(await screen.findByRole('button', { name: 'Edit' }));
    expect(screen.getByRole('radio', { name: /Home · Hessa Al Mulla/ })).toBeChecked();
    await userEvent.click(screen.getByRole('radio', { name: /Add a new address/ }));
    await userEvent.click(screen.getByRole('button', { name: 'Cancel' }));
    expect(screen.queryByRole('radio', { name: /Add a new address/ })).not.toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: 'Edit' }));
    await userEvent.click(screen.getByRole('radio', { name: /Add a new address/ }));
    await userEvent.click(screen.getByRole('button', { name: 'Save Address' }));
    expect((await screen.findAllByText('This field is required.')).length).toBe(3);
    expect(saveAddress).not.toHaveBeenCalled();

    await userEvent.click(screen.getByLabelText(/^Street/));
    await userEvent.paste('Corniche Street');
    await userEvent.click(screen.getByLabelText(/Building or house number/));
    await userEvent.paste('7');
    await userEvent.click(screen.getByLabelText(/^City/));
    await userEvent.paste('Doha');
    await userEvent.click(screen.getByRole('button', { name: 'Save Address' }));

    expect(await screen.findByText('7, Corniche Street')).toBeInTheDocument();
    expect(saveAddress).toHaveBeenCalledWith(expect.objectContaining({ street: 'Corniche Street', house_number: '7', city: 'Doha' }));
    expect(screen.getByRole('button', { name: 'Edit' })).toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: 'Confirm order' }));
    await waitFor(() =>
      expect(submitCheckout).toHaveBeenCalledWith(
        'order-1',
        { fulfillment: 'delivery', payment_method: 'cash', address_id: 'addr-2' },
        expect.any(String),
      ),
    );
  });

  it('keeps the form open and says why when the address cannot be saved', async () => {
    vi.mocked(getCheckout).mockResolvedValue(buildCheckout({ order: buildOrder({ id: 'order-1' }), fulfillment_options: ['delivery'] }));
    vi.mocked(saveAddress).mockRejectedValue(new ApiClientError({ status: 422, code: 'ADDRESS_002', messageKey: 'x', message: 'Limit reached' }));
    renderWithClient(<CheckoutView orderId="order-1" />);

    await userEvent.click(await screen.findByLabelText(/^Street/));
    await userEvent.paste('Corniche Street');
    await userEvent.click(screen.getByLabelText(/Building or house number/));
    await userEvent.paste('7');
    await userEvent.click(screen.getByLabelText(/^City/));
    await userEvent.paste('Doha');
    await userEvent.click(screen.getByRole('button', { name: 'Save Address' }));

    expect(await screen.findByRole('alert')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Save Address' })).toBeEnabled();
    expect(screen.queryByRole('button', { name: 'Edit' })).not.toBeInTheDocument();
  });

  it('puts the earlier choice and the typed fields back on Cancel', async () => {
    vi.mocked(getCheckout).mockResolvedValue(
      buildCheckout({ order: buildOrder({ id: 'order-1' }), fulfillment_options: ['delivery'], saved_addresses: [savedAddress] }),
    );
    renderWithClient(<CheckoutView orderId="order-1" />);

    await userEvent.click(await screen.findByRole('button', { name: 'Edit' }));
    await userEvent.click(screen.getByRole('radio', { name: /Add a new address/ }));
    await userEvent.click(screen.getByLabelText(/^Street/));
    await userEvent.paste('Half typed road');
    await userEvent.click(screen.getByRole('button', { name: 'Cancel' }));

    await userEvent.click(screen.getByRole('button', { name: 'Edit' }));
    expect(screen.getByRole('radio', { name: /Home · Hessa Al Mulla/ })).toBeChecked();
    await userEvent.click(screen.getByRole('radio', { name: /Add a new address/ }));
    expect(screen.getByLabelText(/^Street/)).toHaveValue('');
  });

  it('explains a refusal and lets the buyer try again', async () => {
    vi.mocked(getCheckout).mockResolvedValue(buildCheckout({ order: buildOrder({ id: 'order-1' }) }));
    vi.mocked(submitCheckout).mockRejectedValueOnce(
      new ApiClientError({ status: 422, code: 'ORDER_002', messageKey: 'x', message: 'Invalid transition' }),
    );
    renderWithClient(<CheckoutView orderId="order-1" />);

    await userEvent.click(await screen.findByRole('button', { name: 'Confirm order' }));
    const dialog = await screen.findByRole('dialog', { name: "We couldn't confirm your order" });
    expect(dialog).toHaveTextContent('This order has moved on');

    await userEvent.click(within(dialog).getByRole('button', { name: 'Try again' }));
    await waitFor(() => expect(submitCheckout).toHaveBeenCalledTimes(2));
    const [, , firstKey] = vi.mocked(submitCheckout).mock.calls[0];
    const [, , secondKey] = vi.mocked(submitCheckout).mock.calls[1];
    expect(secondKey).toBe(firstKey);
  });

  it('points the seller and a finished order to the order page', async () => {
    vi.mocked(getCheckout).mockRejectedValueOnce(new ApiClientError({ status: 403, code: 'FORBIDDEN', messageKey: 'x', message: 'No' }));
    const { unmount } = renderWithClient(<CheckoutView orderId="order-1" />);
    expect(await screen.findByText('Only the buyer completes the checkout of this order.')).toBeInTheDocument();
    unmount();

    vi.mocked(getCheckout).mockResolvedValue(buildCheckout({ order: buildOrder({ id: 'order-1', status: 'awaiting_handover' }) }));
    renderWithClient(<CheckoutView orderId="order-1" />);
    expect(await screen.findByText('This order is already checked out.')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Confirm order' })).not.toBeInTheDocument();
  });
});
