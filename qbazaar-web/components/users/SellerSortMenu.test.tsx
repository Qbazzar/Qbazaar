import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { setClientLocale } from '@/lib/i18n/locale';

import { SellerSortMenu } from './SellerSortMenu';

describe('SellerSortMenu', () => {
  beforeEach(() => setClientLocale('en'));

  it('reads "Newest" by default and lists the sorts in the catalog order', async () => {
    const user = userEvent.setup();
    render(<SellerSortMenu value="latest" onChange={vi.fn()} />);
    const trigger = screen.getByRole('combobox', { name: /^Sort/ });

    expect(trigger).toHaveTextContent('Newest');
    await user.click(trigger);

    expect(within(await screen.findByRole('listbox')).getAllByRole('option').map((option) => option.textContent)).toEqual([
      'Newest',
      'Oldest',
      'High Price',
      'Low Price',
    ]);
  });

  it('sorts by the row picked', async () => {
    const onChange = vi.fn();
    const user = userEvent.setup();
    render(<SellerSortMenu value="latest" onChange={onChange} />);

    await user.click(screen.getByRole('combobox', { name: /^Sort/ }));
    await user.click(within(await screen.findByRole('listbox')).getByRole('option', { name: 'Low Price' }));

    expect(onChange).toHaveBeenCalledWith('price_asc');
  });

  it('goes back to the newest first from "Newest"', async () => {
    const onChange = vi.fn();
    const user = userEvent.setup();
    render(<SellerSortMenu value="price_desc" onChange={onChange} />);
    const trigger = screen.getByRole('combobox', { name: /^Sort/ });

    expect(trigger).toHaveTextContent('High Price');
    await user.click(trigger);
    await user.click(within(await screen.findByRole('listbox')).getByRole('option', { name: 'Newest' }));

    expect(onChange).toHaveBeenCalledWith('latest');
  });
});
