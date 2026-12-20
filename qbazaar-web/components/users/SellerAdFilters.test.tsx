import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import type { CategoryNode, Location } from '@/lib/api/types';
import { setClientLocale } from '@/lib/i18n/locale';
import { useCategoryTreeQuery } from '@/lib/queries/categories';
import { useQatarLocationsQuery } from '@/lib/queries/locations';
import { EMPTY_SELLER_FILTERS } from '@/lib/users/seller-ads-filters';

import { SellerFiltersCard, SellerFiltersSheet } from './SellerAdFilters';
import type { SellerFilterValues } from './use-seller-ads-state';

vi.mock('@/lib/queries/categories', () => ({ useCategoryTreeQuery: vi.fn() }));
vi.mock('@/lib/queries/locations', () => ({ useQatarLocationsQuery: vi.fn() }));

const tree = [
  { slug: 'real-estate', name: { en: 'Real Estate', ar: 'عقارات' }, children: [{ slug: 'villas', name: { en: 'Villas', ar: 'فلل' }, children: [] }] },
] as unknown as CategoryNode[];
const cities = [{ slug: 'doha', name: { en: 'Doha', ar: 'الدوحة' }, children: [] }] as unknown as Location[];

function renderCard(values: SellerFilterValues = EMPTY_SELLER_FILTERS) {
  const onApply = vi.fn();
  const onReset = vi.fn();
  render(<SellerFiltersCard values={values} onApply={onApply} onReset={onReset} />);
  return { onApply, onReset, user: userEvent.setup() };
}

/** The card as the seller page wires it: "Apply Filters" and "Clear Filters" change the applied values. */
function AppliedCard({ initial }: { initial: SellerFilterValues }) {
  const [values, setValues] = useState(initial);
  return <SellerFiltersCard values={values} onApply={setValues} onReset={() => setValues({ ...EMPTY_SELLER_FILTERS })} />;
}

const minPrice = () => screen.getByRole('textbox', { name: 'Minimum price (QAR)' });
const maxPrice = () => screen.getByRole('textbox', { name: 'Maximum price (QAR)' });
const keyword = () => screen.getByRole('textbox', { name: 'Search' });
const applyButton = () => screen.getByRole('button', { name: 'Apply Filters' });
const resetButton = () => screen.getByRole('button', { name: 'Clear Filters' });

describe('SellerFiltersCard', () => {
  beforeEach(() => {
    setClientLocale('en');
    vi.mocked(useCategoryTreeQuery).mockReturnValue({ data: tree } as never);
    vi.mocked(useQatarLocationsQuery).mockReturnValue({ data: cities } as never);
  });

  it('applies the keyword, the price range, the category and the region together', async () => {
    const { onApply, user } = renderCard();

    expect(screen.getByRole('search', { name: 'Advanced Filters' })).toBeInTheDocument();
    await user.type(screen.getByRole('textbox', { name: 'Search' }), '  sea view ');
    await user.type(minPrice(), '1000');
    await user.type(maxPrice(), '5000');
    await user.click(screen.getByRole('combobox', { name: /^Category/ }));
    await user.click(within(await screen.findByRole('listbox')).getByRole('option', { name: 'Villas' }));
    await waitFor(() => expect(screen.queryByRole('listbox')).toBeNull());
    await user.click(screen.getByRole('combobox', { name: /^City \/ Region/ }));
    await user.click(within(await screen.findByRole('listbox')).getByRole('option', { name: 'Doha' }));
    await user.click(screen.getByRole('button', { name: 'Apply Filters' }));

    expect(onApply).toHaveBeenCalledWith({
      q: 'sea view',
      price_min: 1000,
      price_max: 5000,
      category_slug: 'villas',
      location_slug: 'doha',
    });
  });

  it('keeps the digits and one decimal point of a price, two decimals at most', async () => {
    const { user } = renderCard();

    await user.type(minPrice(), '1,2a5.5x.07');

    expect(minPrice()).toHaveValue('125.50');
  });

  it('stops a price at the ad price cap instead of sending "1e+22"', async () => {
    const { onApply, user } = renderCard();

    await user.type(maxPrice(), '9'.repeat(22));
    expect(maxPrice()).toHaveValue('9999999');
    await user.type(maxPrice(), '.99');
    await user.click(applyButton());

    expect(onApply).toHaveBeenCalledWith({ ...EMPTY_SELLER_FILTERS, price_max: 9_999_999 });
  });

  it('applies decimal prices, typed in Arabic-Indic digits too', async () => {
    const { onApply, user } = renderCard();

    await user.type(minPrice(), '١٢٫٥');
    await user.type(maxPrice(), '99.999');
    expect(minPrice()).toHaveValue('12.5');
    expect(maxPrice()).toHaveValue('99.99');
    await user.click(applyButton());

    expect(onApply).toHaveBeenCalledWith({ ...EMPTY_SELLER_FILTERS, price_min: 12.5, price_max: 99.99 });
  });

  it('shows an applied decimal price without a trailing zero', () => {
    renderCard({ ...EMPTY_SELLER_FILTERS, price_min: 12.5, price_max: 1000 });

    expect(minPrice()).toHaveValue('12.5');
    expect(maxPrice()).toHaveValue('1000');
  });

  it('refuses a maximum under the minimum until a price changes', async () => {
    const { onApply, user } = renderCard();

    await user.type(minPrice(), '5000');
    await user.type(maxPrice(), '100');
    await user.click(screen.getByRole('button', { name: 'Apply Filters' }));

    expect(onApply).not.toHaveBeenCalled();
    expect(screen.getByRole('alert')).toHaveTextContent('The maximum can’t be lower than the minimum.');
    expect(maxPrice()).toHaveAttribute('aria-invalid', 'true');

    await user.type(maxPrice(), '0');
    expect(screen.queryByRole('alert')).toBeNull();
  });

  it('compares decimal prices when it refuses a reversed range', async () => {
    const { onApply, user } = renderCard();

    await user.type(minPrice(), '10.5');
    await user.type(maxPrice(), '10.25');
    await user.click(applyButton());

    expect(onApply).not.toHaveBeenCalled();
    expect(screen.getByRole('alert')).toBeInTheDocument();

    await user.clear(maxPrice());
    await user.type(maxPrice(), '10.75');
    await user.click(applyButton());

    expect(onApply).toHaveBeenCalledWith({ ...EMPTY_SELLER_FILTERS, price_min: 10.5, price_max: 10.75 });
  });

  it('keeps the focus on "Apply Filters" once the filters apply, and restarts the draft from them', async () => {
    const user = userEvent.setup();
    render(<AppliedCard initial={{ ...EMPTY_SELLER_FILTERS }} />);
    const apply = applyButton();

    await user.type(keyword(), '  villa ');
    await user.type(minPrice(), '12.50');
    apply.focus();
    await user.keyboard('{Enter}');

    expect(keyword()).toHaveValue('villa');
    expect(minPrice()).toHaveValue('12.5');
    expect(applyButton()).toBe(apply);
    expect(apply).toHaveFocus();
  });

  it('keeps the focus on "Clear Filters" once it clears the filters', async () => {
    const user = userEvent.setup();
    render(<AppliedCard initial={{ ...EMPTY_SELLER_FILTERS, q: 'villa', price_min: 100 }} />);
    const apply = applyButton();
    const reset = resetButton();

    reset.focus();
    await user.keyboard('{Enter}');

    expect(keyword()).toHaveValue('');
    expect(minPrice()).toHaveValue('');
    expect(resetButton()).toBe(reset);
    expect(reset).toHaveFocus();
    expect(applyButton()).toBe(apply);
  });

  it('keeps the focus on "Apply Filters" when the filters change elsewhere (the back button, "Clear Filters" in the sheet)', async () => {
    const user = userEvent.setup();
    const props = { onApply: vi.fn(), onReset: vi.fn() };
    const { rerender } = render(<SellerFiltersCard {...props} values={{ ...EMPTY_SELLER_FILTERS, q: 'villa', price_min: 100 }} />);
    const apply = applyButton();

    await user.type(maxPrice(), '50');
    await user.click(apply);
    expect(screen.getByRole('alert')).toBeInTheDocument();
    expect(apply).toHaveFocus();
    rerender(<SellerFiltersCard {...props} values={{ ...EMPTY_SELLER_FILTERS }} />);

    expect(keyword()).toHaveValue('');
    expect(minPrice()).toHaveValue('');
    expect(maxPrice()).toHaveValue('');
    expect(screen.queryByRole('alert')).toBeNull();
    expect(applyButton()).toBe(apply);
    expect(apply).toHaveFocus();
  });

  it('shows the applied filters and resets them with "Clear Filters"', async () => {
    const { onReset, user } = renderCard({ ...EMPTY_SELLER_FILTERS, q: 'villa', category_slug: 'real-estate' });

    expect(screen.getByRole('textbox', { name: 'Search' })).toHaveValue('villa');
    expect(screen.getByRole('combobox', { name: /^Category/ })).toHaveTextContent('Real Estate');
    await user.click(screen.getByRole('button', { name: 'Clear Filters' }));

    expect(onReset).toHaveBeenCalledTimes(1);
  });

  it('loads the category and place lists only once a select is about to be used', async () => {
    renderCard();

    expect(vi.mocked(useCategoryTreeQuery)).toHaveBeenLastCalledWith({ enabled: false });
    fireEvent.focus(screen.getByRole('combobox', { name: /^Category/ }));

    await waitFor(() => expect(vi.mocked(useCategoryTreeQuery)).toHaveBeenLastCalledWith({ enabled: true }));
    expect(vi.mocked(useQatarLocationsQuery)).toHaveBeenLastCalledWith(undefined, { enabled: true });
  });
});

describe('SellerFiltersSheet', () => {
  beforeEach(() => {
    setClientLocale('en');
    vi.mocked(useCategoryTreeQuery).mockReturnValue({ data: tree } as never);
    vi.mocked(useQatarLocationsQuery).mockReturnValue({ data: cities } as never);
  });

  it('opens the same form from "Filter", closes once it is applied and gives the focus back to "Filter"', async () => {
    const onApply = vi.fn();
    const user = userEvent.setup();
    render(<SellerFiltersSheet values={{ ...EMPTY_SELLER_FILTERS }} onApply={onApply} onReset={vi.fn()} />);
    const trigger = screen.getByRole('button', { name: 'Filter' });

    await user.click(trigger);
    const sheet = await screen.findByRole('dialog', { name: 'Advanced Filters' });
    await user.type(within(sheet).getByRole('textbox', { name: 'Search' }), 'villa');
    await user.click(within(sheet).getByRole('button', { name: 'Apply Filters' }));

    expect(onApply).toHaveBeenCalledWith({ ...EMPTY_SELLER_FILTERS, q: 'villa' });
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
    await waitFor(() => expect(trigger).toHaveFocus());
  });
});
