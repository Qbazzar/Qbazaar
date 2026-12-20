import { act, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('./LoginForm', () => ({
  LoginForm: ({ onDeviceCheck }: { onDeviceCheck: (pending: unknown) => void }) => (
    <button
      type="button"
      onClick={() =>
        onDeviceCheck({
          challenge: { challenge_token: 'c', channel: 'sms', sent_to: '+974*****345', available_channels: [{ channel: 'sms', destination: '+974*****345' }, { channel: 'email', destination: 'o***@example.qa' }], expires_in: 600, can_resend_in: 60 },
          remember: false,
        })
      }
    >
      go
    </button>
  ),
}));
vi.mock('./DeviceVerificationStep', () => ({ DeviceVerificationStep: () => <p>device check</p> }));

import { LoginJourney } from './LoginJourney';

describe('LoginJourney', () => {
  it('swaps the login form for the device check when the API holds the sign-in', () => {
    render(<LoginJourney welcome={null} />);

    act(() => screen.getByRole('button', { name: 'go' }).click());

    expect(screen.getByText('device check')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'go' })).not.toBeInTheDocument();
  });
});
