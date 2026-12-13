import { render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';

import { withPayments } from '@/components/features/test-helpers';
import { setClientLocale } from '@/lib/i18n/locale';

import { ProfileSummary } from './ProfileSummary';

beforeEach(() => setClientLocale('en'));
afterEach(() => setClientLocale('ar'));

const summary = () => <ProfileSummary name="Farah" accountType="private" />;

describe('ProfileSummary sales tile', () => {
  it('talks about the commission you owe while payments are on', () => {
    render(withPayments(summary(), true));

    expect(screen.getByText('Your sales and the commission you owe')).toBeInTheDocument();
  });

  it('talks only about sales and orders while payments are off', () => {
    render(withPayments(summary(), false));

    expect(screen.getByText('Your sales and their orders')).toBeInTheDocument();
    expect(screen.queryByText(/commission/i)).toBeNull();
    expect(screen.getByRole('link', { name: /Overview of your sales/ })).toHaveAttribute('href', '/account/orders?role=seller');
  });
});
