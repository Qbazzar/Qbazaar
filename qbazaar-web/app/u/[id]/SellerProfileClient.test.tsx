import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('next/navigation', () => ({ useSearchParams: () => new URLSearchParams() }));
vi.mock('@/components/users/SellerProfileView', () => ({ SellerProfileView: () => <p>profile</p> }));
vi.mock('@/lib/queries/users', () => ({ usePublicProfileQuery: vi.fn() }));

import type { PublicUserProfile } from '@/lib/api/types';
import { usePublicProfileQuery } from '@/lib/queries/users';

import { SellerProfileClient } from './SellerProfileClient';

const query = (value: object) => vi.mocked(usePublicProfileQuery).mockReturnValue({ refetch: vi.fn(), ...value } as never);
const copy = { id: 'u2' } as PublicUserProfile;

describe('SellerProfileClient', () => {
  it('shows the profile it has', () => {
    query({ data: copy, error: null });
    render(<SellerProfileClient id="u2" initialProfile={copy} />);
    expect(screen.getByText('profile')).toBeInTheDocument();
  });

  it('drops the server copy once the viewer own request says the profile is hidden', () => {
    query({ data: copy, error: { status: 404 } });
    render(<SellerProfileClient id="u2" initialProfile={copy} />);
    expect(screen.queryByText('profile')).not.toBeInTheDocument();
  });

  it('keeps the profile on screen when the refetch fails for another reason', () => {
    query({ data: copy, error: { status: 500 } });
    render(<SellerProfileClient id="u2" initialProfile={copy} />);
    expect(screen.getByText('profile')).toBeInTheDocument();
  });
});
