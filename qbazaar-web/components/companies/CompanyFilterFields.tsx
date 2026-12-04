'use client';

import { useState } from 'react';

import { OptionSelect } from '@/components/design-system/OptionSelect';
import { LocationPinIcon } from '@/components/design-system/icons';
import { getLocale } from '@/lib/i18n/locale';
import { t } from '@/lib/i18n/messages';
import { useCategoryTreeQuery } from '@/lib/queries/categories';
import { useQatarLocationsQuery } from '@/lib/queries/locations';
import { categorySelectOptions, citySelectOptions } from '@/lib/users/taxonomy-options';
import { cn } from '@/lib/utils';

interface CompanyFilterFieldsProps {
  category: string | null;
  location: string | null;
}

/** The reference's fields: 12 x 16 px, a #EDEDED line after each, 16 px #9e9e9e text that turns #333 once chosen. Phones keep the search alone. */
const field = 'hidden min-w-0 cursor-pointer items-center gap-2.5 border-e border-qb-line px-4 py-3 text-start font-qb text-qb-body qb-tablet:flex';

/**
 * "Choose Category" and "Location" of the directory's search bar
 * (companies.html): a choice only changes the field, the "Search" button
 * sends it with the words. The lists load when the pointer or the focus
 * reaches a field, or at once when the page already filters on one.
 */
export function CompanyFilterFields({ category: initialCategory, location: initialLocation }: CompanyFilterFieldsProps) {
  const locale = getLocale();
  const [category, setCategory] = useState(initialCategory);
  const [location, setLocation] = useState(initialLocation);
  const [wanted, setWanted] = useState(initialCategory !== null || initialLocation !== null);
  const want = () => setWanted(true);
  const categories = categorySelectOptions(useCategoryTreeQuery({ enabled: wanted }).data ?? [], locale);
  const cities = citySelectOptions(useQatarLocationsQuery(undefined, { enabled: wanted }).data ?? [], locale);

  return (
    <>
      <OptionSelect
        label={t('home.search.category')}
        placeholder={t('home.search.category')}
        noneLabel={t('home.search.all_categories')}
        options={categories}
        value={category}
        onChange={setCategory}
        onIntent={want}
        triggerClassName={cn(field, 'flex-[1_1_170px] justify-between')}
        placeholderClassName="text-qb-ink-subtle"
        valueClassName="text-qb-ink-title"
        iconSize={18}
      />
      <OptionSelect
        label={t('home.search.location')}
        placeholder={t('home.search.location')}
        noneLabel={t('home.search.all_qatar')}
        options={cities}
        value={location}
        onChange={setLocation}
        onIntent={want}
        triggerClassName={cn(field, 'flex-[1_1_150px]')}
        placeholderClassName="text-qb-ink-subtle"
        valueClassName="text-qb-ink-title"
        leadingIcon={LocationPinIcon}
        chevron={false}
        iconSize={18}
      />
      {category ? <input type="hidden" name="category_slug" value={category} /> : null}
      {location ? <input type="hidden" name="location_slug" value={location} /> : null}
    </>
  );
}
