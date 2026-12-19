import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import { PhoneNumberFields, localDigitsOf, toQatarPhone } from './PhoneNumberFields';

describe('PhoneNumberFields', () => {
  it('shows the fixed Qatar prefix and no country picker', () => {
    render(<PhoneNumberFields value="" onChange={() => {}} />);

    expect(screen.getByTestId('phone-prefix')).toHaveTextContent('+974');
    expect(screen.queryByRole('combobox')).not.toBeInTheDocument();
  });

  it('reports the typed digits as a +974 number', () => {
    const onChange = vi.fn();
    render(<PhoneNumberFields value="" onChange={onChange} />);

    fireEvent.change(screen.getByRole('textbox'), { target: { value: '5551 2345' } });

    expect(onChange).toHaveBeenCalledWith('+97455512345');
  });

  it('keeps only 8 local digits and strips a pasted country code', () => {
    expect(localDigitsOf('+974 5551 2345')).toBe('55512345');
    expect(toQatarPhone('')).toBe('');
  });
});
