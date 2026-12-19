import { render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vitest';

import { setClientLocale } from '@/lib/i18n/locale';

import { HomeHeroActions } from './HomeHeroActions';
import { HomePostCta } from './HomePostCta';

beforeEach(() => setClientLocale('en'));

describe('HomeHeroActions', () => {
  it('links to the listings and to the post-ad flow', () => {
    render(<HomeHeroActions />);

    expect(screen.getByRole('link', { name: 'Browse Listings' })).toHaveAttribute('href', '/ads');
    expect(screen.getByRole('link', { name: 'Post a Listing' })).toHaveAttribute('href', '/post-ad');
  });

  it('speaks Arabic with the owner\'s copy', () => {
    setClientLocale('ar');
    render(<HomeHeroActions />);

    expect(screen.getByRole('link', { name: 'تصفح الإعلانات' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'أضف إعلانا' })).toHaveAttribute('href', '/post-ad');
  });
});

describe('HomePostCta', () => {
  it('pitches posting a listing under its own heading', () => {
    render(<HomePostCta />);

    expect(screen.getByRole('heading', { name: 'Have something to offer?' })).toBeInTheDocument();
    expect(screen.getByText('Start with a clear listing and representative photos, then respond to interested people.')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Post a Listing' })).toHaveAttribute('href', '/post-ad');
  });
});
