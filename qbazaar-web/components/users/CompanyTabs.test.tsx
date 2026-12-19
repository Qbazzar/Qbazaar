import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it } from 'vitest';

import { setClientLocale } from '@/lib/i18n/locale';
import type { BusinessProfile } from '@/lib/api/types';

import { CompanyTabs, isCompanyTab } from './CompanyTabs';

const business: BusinessProfile = {
  business_name: 'BonTon',
  about: 'Real estate in West Bay since 2010.',
  legal_name: 'BonTon Real Estate W.L.L.',
  commercial_registration_number: '78901',
  contact_phone: null,
  contact_email: 'legal@bonton.qa',
  website: null,
  address: 'Diplomatic Area, Doha',
  opening_hours: [],
  cover_url: null,
  updated_at: null,
};

beforeEach(() => setClientLocale('en'));

function renderTabs(props: Partial<Parameters<typeof CompanyTabs>[0]> = {}) {
  return render(
    <CompanyTabs business={business} adsCount={8429} locale="en" defaultTab="ads" ads={<p>ads grid</p>} {...props} />,
  );
}

describe('CompanyTabs', () => {
  it('opens on the ads, with their count in the tab', () => {
    renderTabs();

    expect(screen.getByRole('tab', { name: 'Our Listings (8,429)' })).toHaveAttribute('aria-selected', 'true');
    expect(screen.getByText('ads grid')).toBeVisible();
  });

  it('shows the company description under "About Us"', async () => {
    renderTabs();

    await userEvent.click(screen.getByRole('tab', { name: 'About Us' }));

    expect(screen.getByText('Real estate in West Bay since 2010.')).toBeVisible();
  });

  it('shows the imprint and contact under "Legal Information"', () => {
    renderTabs({ defaultTab: 'legal' });

    expect(screen.getByRole('heading', { name: 'Imprint' })).toBeInTheDocument();
    expect(screen.getByText('BonTon Real Estate W.L.L.')).toBeInTheDocument();
    expect(screen.getByText('78901')).toBeInTheDocument();
    const email = screen.getByText('legal@bonton.qa');
    expect(email.closest('p')).toHaveTextContent('Email: legal@bonton.qa');
    // Kept left-to-right inside Arabic text.
    expect(email).toHaveAttribute('dir', 'ltr');
  });

  it('puts the "Filter" trigger at the start of the row under the tabs, "Info" at its end', () => {
    renderTabs({ filters: <button type="button">Filter</button>, business: { ...business, contact_phone: '+97455555555' } });

    const filter = screen.getByRole('button', { name: 'Filter' });
    const row = filter.parentElement as HTMLElement;
    expect(row).toHaveClass('justify-between');
    expect(row.lastElementChild).toHaveTextContent('Info');
  });

  it('keeps the "Filter" trigger when the company has no contact to show', () => {
    renderTabs({ filters: <button type="button">Filter</button>, business: null });

    expect(screen.getByRole('button', { name: 'Filter' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Info/ })).toBeNull();
  });

  it('says when the company has not filled a tab in', async () => {
    renderTabs({ business: null, defaultTab: 'about' });

    expect(screen.getByText("This company hasn't added a description yet.")).toBeVisible();
    await userEvent.click(screen.getByRole('tab', { name: 'Legal Information' }));
    expect(screen.getByText("This company hasn't added its legal details yet.")).toBeVisible();
  });
});

describe('isCompanyTab', () => {
  it('accepts the three tab names only', () => {
    expect(isCompanyTab('legal')).toBe(true);
    expect(isCompanyTab('reviews')).toBe(false);
    expect(isCompanyTab(null)).toBe(false);
  });
});
