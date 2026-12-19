import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/turnstile', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/lib/turnstile')>()),
  TURNSTILE_SITE_KEY: 'env-key',
}));

import { TurnstileKeyProvider, useTurnstileSiteKey } from './TurnstileKeyProvider';

function Probe() {
  return <p>key:{useTurnstileSiteKey()}</p>;
}

describe('useTurnstileSiteKey', () => {
  it('falls back to the build-time key outside the provider', () => {
    render(<Probe />);
    expect(screen.getByText('key:env-key')).toBeInTheDocument();
  });

  it('follows the key the layout hands down, including an empty one', () => {
    render(
      <TurnstileKeyProvider siteKey="">
        <Probe />
      </TurnstileKeyProvider>,
    );
    expect(screen.getByText('key:')).toBeInTheDocument();
  });
});
