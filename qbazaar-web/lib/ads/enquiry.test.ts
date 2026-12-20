import { describe, expect, it } from 'vitest';

import type { CategoryNode } from '@/lib/api/types';

import { enquiryLabelKey, rootCategorySlug } from './enquiry';

function node(slug: string, children: CategoryNode[] = []): CategoryNode {
  return { id: slug, slug, name: { en: slug, ar: slug }, children } as unknown as CategoryNode;
}

const tree = [node('real-estate', [node('villas-for-rent')]), node('jobs', [node('full-time')]), node('services'), node('vehicles', [node('cars')])];

describe('rootCategorySlug', () => {
  it('walks up from a sub-category to its root', () => {
    expect(rootCategorySlug('villas-for-rent', tree)).toBe('real-estate');
    expect(rootCategorySlug('full-time', tree)).toBe('jobs');
  });

  it('returns a root category as it is', () => {
    expect(rootCategorySlug('services', tree)).toBe('services');
  });

  it('falls back to the ad\'s own slug while the tree is missing or does not know it', () => {
    expect(rootCategorySlug('jobs', undefined)).toBe('jobs');
    expect(rootCategorySlug('unknown', tree)).toBe('unknown');
  });

  it('has no root for an ad without a category', () => {
    expect(rootCategorySlug(undefined, tree)).toBeUndefined();
  });
});

describe('enquiryLabelKey', () => {
  it.each([
    ['jobs', 'ads.actions.enquire_job'],
    ['services', 'ads.actions.enquire_service'],
    ['real-estate', 'ads.actions.enquire_property'],
  ])('words the contact button for %s as an enquiry', (slug, key) => {
    expect(enquiryLabelKey(slug)).toBe(key);
  });

  it('keeps the usual button for every other category', () => {
    expect(enquiryLabelKey('vehicles')).toBeNull();
    expect(enquiryLabelKey(undefined)).toBeNull();
  });
});
