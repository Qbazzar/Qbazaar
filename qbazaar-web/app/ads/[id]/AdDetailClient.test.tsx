import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@/components/ads/AdDetailView', () => ({ AdDetailView: () => <p>ad</p> }));
vi.mock('@/lib/queries/ads', () => ({ useAdQuery: vi.fn() }));
vi.mock('@/lib/queries/favorites', () => ({ useSyncAdFavorite: vi.fn() }));
vi.mock('@/lib/queries/recently-viewed', () => ({ useTrackAdViewMutation: () => ({ mutate: vi.fn() }) }));

import type { Ad } from '@/lib/api/types';
import { useAdQuery } from '@/lib/queries/ads';

import { AdDetailClient } from './AdDetailClient';

const query = (value: object) => vi.mocked(useAdQuery).mockReturnValue({ refetch: vi.fn(), dataUpdatedAt: 0, ...value } as never);
const copy = { id: 'a1' } as Ad;

describe('AdDetailClient', () => {
  it('shows the ad it has', () => {
    query({ data: copy, error: null });
    render(<AdDetailClient id="a1" initialAd={copy} />);
    expect(screen.getByText('ad')).toBeInTheDocument();
  });

  it('drops the cached copy once the ad is hidden from the viewer or gone', () => {
    query({ data: copy, error: { status: 404 } });
    render(<AdDetailClient id="a1" initialAd={copy} />);
    expect(screen.queryByText('ad')).not.toBeInTheDocument();
  });
});
