import type { DehydratedState } from '@tanstack/react-query';

import type { ResolvedCategory } from '@/components/catalog/resolved-category';
import { t } from '@/lib/i18n/messages';
import { adItemListJsonLd, adsOfSeed, categoryBreadcrumbJsonLd } from '@/lib/structured-data';

import { JsonLd } from './JsonLd';

interface CategoryJsonLdProps {
  slug: string;
  /** Null when the cached tree does not know the slug yet: the trail is the slug alone. */
  category: ResolvedCategory | null;
  /** The first results the page seeded its listing with; the list names those, with no request of its own. */
  seed: DehydratedState | undefined;
}

/** The category page's breadcrumb and the ItemList of the ads its first HTML shows. */
export function CategoryJsonLd({ slug, category, seed }: CategoryJsonLdProps) {
  const trail = category?.trail ?? [{ slug, name: slug }];
  const breadcrumb = categoryBreadcrumbJsonLd(trail, {
    home: t('brand.name', 'Q Bazaar'),
    categories: t('categories.all', 'الأقسام'),
  });
  const list = adItemListJsonLd(adsOfSeed(seed), trail.at(-1)?.name);

  return <JsonLd data={list ? [breadcrumb, list] : breadcrumb} />;
}
