/**
 * The category and place lists of the seller page's "Advanced Filters" and
 * the companies directory's selects. Both filter by slug, and a choice keeps
 * everything under it (the API filters on the subtree).
 */
import type { CategoryNode, Location } from '@/lib/api/types';
import { localized, type Locale } from '@/lib/i18n/locale';

/** One row of such a list; `depth: 1` sets a sub-category in under its category. */
export interface TaxonomyOption {
  value: string;
  label: string;
  depth?: 0 | 1;
}

/** Each category, its sub-categories listed under it. */
export function categorySelectOptions(tree: readonly CategoryNode[], locale: Locale): TaxonomyOption[] {
  return tree.flatMap((category) => [
    { value: category.slug, label: localized(category.name, locale) },
    ...category.children.map((child) => ({ value: child.slug, label: localized(child.name, locale), depth: 1 as const })),
  ]);
}

/** The cities: one keeps its districts, which would make the list too long to scan. */
export function citySelectOptions(cities: readonly Location[], locale: Locale): TaxonomyOption[] {
  return cities.map((city) => ({ value: city.slug, label: localized(city.name, locale) }));
}
