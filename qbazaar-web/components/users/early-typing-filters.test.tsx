import { fireEvent, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/queries/categories', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/lib/queries/categories')>()),
  useCategoryTreeQuery: () => ({ data: [] }),
}));
vi.mock('@/lib/queries/locations', () => ({ useQatarLocationsQuery: () => ({ data: [] }) }));

import { EMPTY_SELLER_FILTERS } from '@/lib/users/seller-ads-filters';
import { hydrateAfterTyping, typeInto } from '@/lib/test-helpers/hydrate-with-typing';
import { SellerFiltersCard } from './SellerAdFilters';

afterEach(() => {
  document.body.innerHTML = '';
});

describe('seller filters used before the page has finished loading', () => {
  it('apply the keyword and both prices that were typed first', async () => {
    const onApply = vi.fn();
    const page = await hydrateAfterTyping(
      <SellerFiltersCard values={EMPTY_SELLER_FILTERS} onApply={onApply} onReset={vi.fn()} />,
      (p) => {
        typeInto(p, 'input[enterkeyhint=search]', 'sofa');
        const [min, max] = Array.from(p.querySelectorAll<HTMLInputElement>('input[inputmode=decimal]'));
        min.value = '100';
        max.value = '500';
      },
    );

    expect((page.querySelector('input[enterkeyhint=search]') as HTMLInputElement).value).toBe('sofa');
    fireEvent.submit(page.querySelector('form')!);

    await waitFor(() =>
      expect(onApply).toHaveBeenCalledWith(expect.objectContaining({ q: 'sofa', price_min: 100, price_max: 500 })),
    );
    expect(screen.queryAllByRole('alert')).toEqual([]);
  });
});
