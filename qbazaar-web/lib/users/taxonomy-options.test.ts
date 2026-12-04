import { describe, expect, it } from 'vitest';

import type { CategoryNode, Location } from '@/lib/api/types';

import { categorySelectOptions, citySelectOptions } from './taxonomy-options';

const tree = [
  {
    slug: 'vehicles',
    name: { en: 'Vehicles', ar: 'مركبات' },
    children: [{ slug: 'cars', name: { en: 'Cars', ar: 'سيارات' }, children: [] }],
  },
  { slug: 'pets', name: { en: 'Pets', ar: 'حيوانات' }, children: [] },
] as unknown as CategoryNode[];

const cities = [
  { slug: 'doha', name: { en: 'Doha', ar: 'الدوحة' }, children: [{ slug: 'west-bay', name: { en: 'West Bay', ar: 'الخليج الغربي' }, children: [] }] },
  { slug: 'lusail', name: { en: 'Lusail', ar: 'لوسيل' }, children: [] },
] as unknown as Location[];

describe('categorySelectOptions', () => {
  it('lists each category with its sub-categories under it, by slug', () => {
    expect(categorySelectOptions(tree, 'en')).toEqual([
      { value: 'vehicles', label: 'Vehicles' },
      { value: 'cars', label: 'Cars', depth: 1 },
      { value: 'pets', label: 'Pets' },
    ]);
  });

  it('names them in the page language', () => {
    expect(categorySelectOptions(tree, 'ar').map((option) => option.label)).toEqual(['مركبات', 'سيارات', 'حيوانات']);
  });
});

describe('citySelectOptions', () => {
  it('lists the cities only, by slug', () => {
    expect(citySelectOptions(cities, 'en')).toEqual([
      { value: 'doha', label: 'Doha' },
      { value: 'lusail', label: 'Lusail' },
    ]);
  });
});
