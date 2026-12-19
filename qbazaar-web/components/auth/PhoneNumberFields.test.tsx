import { fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { describe, expect, it, vi } from 'vitest';

import { PhoneNumberFields, displayDigitsOf, localDigitsOf, toQatarPhone } from './PhoneNumberFields';

function Harness({ initial = '', spy }: { initial?: string; spy?: (v: string) => void }) {
  const [value, setValue] = useState(initial);
  return (
    <PhoneNumberFields
      value={value}
      onChange={(next) => {
        spy?.(next);
        setValue(next);
      }}
    />
  );
}

const box = () => screen.getByRole('textbox') as HTMLInputElement;
const typeInto = (text: string) => fireEvent.change(box(), { target: { value: text } });
const paste = (text: string) => fireEvent.paste(box(), { clipboardData: { getData: () => text } });

describe('PhoneNumberFields', () => {
  it('shows the fixed Qatar prefix and no country picker', () => {
    render(<Harness />);

    expect(screen.getByTestId('phone-prefix')).toHaveTextContent('+974');
    expect(screen.queryByRole('combobox')).not.toBeInTheDocument();
  });

  it('sends +974 and the typed digits', () => {
    const spy = vi.fn();
    render(<Harness spy={spy} />);

    typeInto('5551 2345');

    expect(spy).toHaveBeenLastCalledWith('+97455512345');
    expect(box().value).toBe('55512345');
  });

  it('never re-inserts 974 while typing digits that start with 974', () => {
    render(<Harness />);

    for (const typed of ['9', '97', '974', '9749', '97497', '974974', '9749749', '97497497']) typeInto(typed);

    expect(box().value).toBe('97497497');
  });

  it('backspaces down to empty without 974 coming back', () => {
    render(<Harness initial="+97497497497" />);
    expect(box().value).toBe('97497497');

    for (const left of ['9749749', '974974', '97497', '9749', '974', '97', '9', '']) {
      typeInto(left);
      expect(box().value).toBe(left);
    }
  });

  it.each(['+97455123456', '0097455123456', '97455123456', '5512 3456', '+974 5512 3456'])(
    'reduces the pasted %s to 8 local digits',
    (text) => {
      const spy = vi.fn();
      render(<Harness spy={spy} />);

      // A plain 8-digit fragment is left to the browser, which inserts it and fires onChange.
      if (paste(text)) typeInto(text);

      expect(box().value).toHaveLength(8);
      expect(spy).toHaveBeenLastCalledWith(`+974${box().value}`);
    },
  );

  it('keeps an 11-digit auto-fill without its plus as the full number', () => {
    const spy = vi.fn();
    render(<Harness spy={spy} />);

    typeInto('97455123456');

    expect(spy).toHaveBeenLastCalledWith('+97455123456');
  });

  it('types 97412345 key by key without losing a digit', () => {
    render(<Harness />);

    for (const typed of ['9', '97', '974', '9741', '97412', '974123', '9741234', '97412345']) typeInto(typed);

    expect(box().value).toBe('97412345');
  });

  it('leaves a partial paste to the browser so it lands at the caret', () => {
    const spy = vi.fn();
    render(<Harness initial="+9745512" spy={spy} />);

    const notCancelled = paste('34');

    expect(notCancelled).toBe(true);
    expect(spy).not.toHaveBeenCalled();
  });

  it('announces the +974 prefix through aria-describedby', () => {
    render(<Harness />);

    const prefixId = screen.getByTestId('phone-prefix').id;

    expect(box().getAttribute('aria-describedby')).toContain(prefixId);
  });

  it('shows a stored E.164 number without its prefix', () => {
    render(<Harness initial="+97455123456" />);

    expect(box().value).toBe('55123456');
  });

  it('round-trips between the E.164 value and the display', () => {
    for (const local of ['55123456', '97497497', '974']) {
      expect(displayDigitsOf(toQatarPhone(local))).toBe(local);
    }
    expect(localDigitsOf('97455123456')).toBe('55123456');
  });
});
