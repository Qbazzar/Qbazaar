import { render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vitest';

import { setClientLocale } from '@/lib/i18n/locale';

import { AdAvailabilityBadge } from './AdAvailabilityBadge';

describe('AdAvailabilityBadge', () => {
  beforeEach(() => setClientLocale('en'));

  it('says Sold for a sold ad', () => {
    render(<AdAvailabilityBadge availability="sold" />);

    expect(screen.getByText('Sold')).toBeInTheDocument();
  });

  it('says No longer available for an expired, hidden or suspended ad', () => {
    render(<AdAvailabilityBadge availability="unavailable" />);

    expect(screen.getByText('No longer available')).toBeInTheDocument();
  });

  it('says it in Arabic', () => {
    setClientLocale('ar');
    render(<AdAvailabilityBadge availability="unavailable" />);

    expect(screen.getByText('لم يعد متاحاً')).toBeInTheDocument();
  });

  it.each(['available', undefined] as const)('shows nothing while the ad can be bought (%s)', (availability) => {
    const { container } = render(<AdAvailabilityBadge availability={availability} />);

    expect(container).toBeEmptyDOMElement();
  });
});
