import { useState } from 'react';
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { setClientLocale } from '@/lib/i18n/locale';

import { OptionSelect, type OptionSelectOption } from './OptionSelect';

const OPTIONS: OptionSelectOption[] = [
  { value: 'vehicles', label: 'Vehicles' },
  { value: 'cars', label: 'Cars', depth: 1 },
  { value: 'pets', label: 'Pets' },
];

function Harness({ initial = null, onIntent }: { initial?: string | null; onIntent?: () => void }) {
  const [value, setValue] = useState<string | null>(initial);
  return (
    <>
      <OptionSelect
        label="Category"
        placeholder="Choose Category"
        noneLabel="All Categories"
        options={OPTIONS}
        value={value}
        onChange={setValue}
        onIntent={onIntent}
        triggerClassName="field"
        placeholderClassName="is-placeholder"
        valueClassName="is-chosen"
        iconSize={18}
      />
      <output>{value ?? 'none'}</output>
    </>
  );
}

const field = () => screen.getByRole('combobox', { name: /^Category/ });

describe('OptionSelect', () => {
  beforeEach(() => setClientLocale('en'));

  it('shows the placeholder until something is chosen', () => {
    render(<Harness />);

    expect(field()).toHaveTextContent('Choose Category');
    expect(field()).toHaveAccessibleName('Category');
    expect(field()).toHaveClass('field', 'is-placeholder');
  });

  it('lists the clearing row first, then the options, a sub-option set in', async () => {
    const user = userEvent.setup();
    render(<Harness />);

    await user.click(field());
    const list = await screen.findByRole('listbox');

    expect(within(list).getAllByRole('option').map((option) => option.textContent)).toEqual(['All Categories', 'Vehicles', 'Cars', 'Pets']);
    expect(within(list).getByRole('option', { name: 'Cars' })).toHaveClass('ps-9');
  });

  it('shows a choice in the field and its name', async () => {
    const user = userEvent.setup();
    render(<Harness />);

    await user.click(field());
    await user.click(within(await screen.findByRole('listbox')).getByRole('option', { name: 'Pets' }));

    expect(screen.getByRole('status')).toHaveTextContent('pets');
    expect(field()).toHaveTextContent('Pets');
    expect(field()).toHaveAccessibleName('Category: Pets');
    expect(field()).toHaveClass('is-chosen');
  });

  it('clears the choice from the first row', async () => {
    const user = userEvent.setup();
    render(<Harness initial="cars" />);

    await user.click(field());
    await user.click(within(await screen.findByRole('listbox')).getByRole('option', { name: 'All Categories' }));

    expect(screen.getByRole('status')).toHaveTextContent('none');
    expect(field()).toHaveTextContent('Choose Category');
  });

  it('closes on Escape and gives the focus back to the field', async () => {
    const user = userEvent.setup();
    render(<Harness />);

    await user.click(field());
    await screen.findByRole('listbox');
    await user.keyboard('{Escape}');

    await waitFor(() => expect(screen.queryByRole('listbox')).toBeNull());
    expect(field()).toHaveFocus();
  });

  it('still shows a chosen value the options do not carry yet', () => {
    render(<Harness initial="lusail" />);

    expect(field()).toHaveTextContent('lusail');
  });

  it('reports the intent to use the field on focus, so its options can load first', () => {
    const onIntent = vi.fn();
    render(<Harness onIntent={onIntent} />);

    fireEvent.focus(field());

    expect(onIntent).toHaveBeenCalled();
  });
});
