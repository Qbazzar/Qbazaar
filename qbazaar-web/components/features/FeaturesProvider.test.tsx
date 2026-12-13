import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { usePaymentsEnabled } from './FeaturesProvider';
import { withPayments } from './test-helpers';

function Probe() {
  return <p>{usePaymentsEnabled() ? 'payments on' : 'payments off'}</p>;
}

describe('usePaymentsEnabled', () => {
  it('is off until the server says otherwise, so nothing flashes while loading', () => {
    render(<Probe />);
    expect(screen.getByText('payments off')).toBeInTheDocument();
  });

  it('follows the switch the layout hands down', () => {
    render(withPayments(<Probe />, true));
    expect(screen.getByText('payments on')).toBeInTheDocument();
  });

  it('is off when the layout says off', () => {
    render(withPayments(<Probe />, false));
    expect(screen.getByText('payments off')).toBeInTheDocument();
  });
});
