import type { CategoryNode } from '@/lib/api/types';
import { findCategoryPath } from '@/store/categories';

/** The root categories whose ads are asked about rather than bought, with the contact button's own wording. */
const ENQUIRY_LABEL_KEYS: Record<string, string> = {
  jobs: 'ads.actions.enquire_job',
  services: 'ads.actions.enquire_service',
  'real-estate': 'ads.actions.enquire_property',
};

/**
 * The root category an ad belongs to. The ad only names its own (leaf) category, so the root comes from the
 * category tree; until the tree has loaded, the ad's own slug stands in, which is right for a root-level ad.
 */
export function rootCategorySlug(categorySlug: string | undefined, tree: CategoryNode[] | undefined): string | undefined {
  if (!categorySlug) return undefined;
  return findCategoryPath(tree, categorySlug)?.[0]?.slug ?? categorySlug;
}

/** The i18n key of the contact button for the root category, or null for the usual "Send Message". */
export function enquiryLabelKey(rootSlug: string | undefined): string | null {
  return (rootSlug && ENQUIRY_LABEL_KEYS[rootSlug]) || null;
}
