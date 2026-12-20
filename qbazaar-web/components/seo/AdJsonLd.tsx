import { t } from '@/lib/i18n/messages';
import { adBreadcrumbJsonLd, productJsonLd, type JsonLdAd } from '@/lib/structured-data';

import { JsonLd } from './JsonLd';

/**
 * The ad page's structured data, from the copy of the ad the page already
 * fetched: the Product with its Offer (for an ad sold at a price) and the
 * Home › Categories › {category} › {ad} breadcrumb.
 */
export function AdJsonLd({ ad }: { ad: JsonLdAd }) {
  const product = productJsonLd(ad);
  const breadcrumb = adBreadcrumbJsonLd(ad, {
    home: t('brand.name', 'Q Bazaar'),
    categories: t('categories.all', 'الأقسام'),
  });

  return <JsonLd data={product ? [product, breadcrumb] : breadcrumb} />;
}
