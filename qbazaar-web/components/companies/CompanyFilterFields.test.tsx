import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import type { CategoryNode, Location } from '@/lib/api/types';
import { setClientLocale } from '@/lib/i18n/locale';
import { useCategoryTreeQuery } from '@/lib/queries/categories';
import { useQatarLocationsQuery } from '@/lib/queries/locations';

import { CompanyFilterFields } from './CompanyFilterFields';

vi.mock('@/lib/queries/categories', () => ({ useCategoryTreeQuery: vi.fn() }));
vi.mock('@/lib/queries/locations', () => ({ useQatarLocationsQuery: vi.fn() }));

const tree = [
  { slug: 'vehicles', name: { en: 'Vehicles', ar: 'مركبات' }, children: [{ slug: 'cars', name: { en: 'Cars', ar: 'سيارات' }, children: [] }] },
] as unknown as CategoryNode[];
const cities = [{ slug: 'doha', name: { en: 'Doha', ar: 'الدوحة' }, children: [] }] as unknown as Location[];

function renderFields(category: string | null = null, location: string | null = null) {
  const { container } = render(
    <form aria-label="Companies">
      <CompanyFilterFields category={category} location={location} />
    </form>,
  );
  const form = container.querySelector('form') as HTMLFormElement;
  return { form, user: userEvent.setup() };
}

const sent = (form: HTMLFormElement) => Object.fromEntries(new FormData(form));

describe('CompanyFilterFields', () => {
  beforeEach(() => {
    setClientLocale('en');
    vi.mocked(useCategoryTreeQuery).mockReturnValue({ data: tree } as never);
    vi.mocked(useQatarLocationsQuery).mockReturnValue({ data: cities } as never);
  });

  it('reads "Choose Category" and "Location" and sends nothing while unset', () => {
    const { form } = renderFields();

    expect(screen.getByRole('combobox', { name: 'Choose Category' })).toHaveTextContent('Choose Category');
    expect(screen.getByRole('combobox', { name: 'Location' })).toHaveTextContent('Location');
    expect(sent(form)).toEqual({});
  });

  it('sends the chosen category and city with the search', async () => {
    const { form, user } = renderFields();

    await user.click(screen.getByRole('combobox', { name: 'Choose Category' }));
    const categories = await screen.findByRole('listbox');
    expect(within(categories).getAllByRole('option').map((option) => option.textContent)).toEqual(['All Categories', 'Vehicles', 'Cars']);
    await user.click(within(categories).getByRole('option', { name: 'Cars' }));
    await waitFor(() => expect(screen.queryByRole('listbox')).toBeNull());
    await user.click(screen.getByRole('combobox', { name: 'Location' }));
    await user.click(within(await screen.findByRole('listbox')).getByRole('option', { name: 'Doha' }));

    expect(screen.getByRole('combobox', { name: 'Choose Category: Cars' })).toBeInTheDocument();
    expect(sent(form)).toEqual({ category_slug: 'cars', location_slug: 'doha' });
  });

  it('starts from the filters of the page, and "All Qatar" clears the place', async () => {
    const { form, user } = renderFields('vehicles', 'doha');

    expect(screen.getByRole('combobox', { name: 'Location: Doha' })).toBeInTheDocument();
    await user.click(screen.getByRole('combobox', { name: 'Location: Doha' }));
    await user.click(within(await screen.findByRole('listbox')).getByRole('option', { name: 'All Qatar' }));

    expect(sent(form)).toEqual({ category_slug: 'vehicles' });
  });

  it('loads the lists only once a field is about to be used', async () => {
    renderFields();

    expect(vi.mocked(useCategoryTreeQuery)).toHaveBeenLastCalledWith({ enabled: false });
    fireEvent.focus(screen.getByRole('combobox', { name: 'Location' }));

    await waitFor(() => expect(vi.mocked(useQatarLocationsQuery)).toHaveBeenLastCalledWith(undefined, { enabled: true }));
  });
});
