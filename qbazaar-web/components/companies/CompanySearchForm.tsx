import Form from 'next/form';

import { focusRing } from '@/components/design-system/focus-ring';
import { Icon } from '@/components/design-system/Icon';
import { SearchIcon } from '@/components/design-system/icons';
import { COMPANY_QUERY_MAX_LENGTH, type CompaniesParams } from '@/lib/companies/directory';
import { t } from '@/lib/i18n/messages';
import { cn } from '@/lib/utils';

import { CompanyFilterFields } from './CompanyFilterFields';

const INPUT_ID = 'company-search';

/**
 * The directory's search bar (companies.html): a white r14 bar with 8 px
 * padding and a soft shadow; the search field, "Choose Category" and
 * "Location" side by side, a #EDEDED line after each; and the 125 x 43
 * orange "Search" button (phones keep the search field alone and submit
 * with the keyboard's search key). A plain GET form, so it works before the
 * page is interactive; once it is, `next/form` turns the submit into a
 * client-side navigation. A new search starts again on page 1.
 */
export function CompanySearchForm({ params }: { params: Pick<CompaniesParams, 'query' | 'category' | 'location'> }) {
  return (
    <Form
      action="/companies"
      role="search"
      className={cn(
        'flex min-h-[67px] flex-wrap items-stretch rounded-[14px] bg-qb-surface p-2 shadow-qb-search',
        'has-[input:focus-visible]:outline-2 has-[input:focus-visible]:outline-offset-2 has-[input:focus-visible]:outline-qb-brand-active has-[input:focus-visible]:outline-solid',
      )}
    >
      <div className="flex min-w-0 flex-[2_1_240px] items-center gap-2.5 px-4 py-3 qb-tablet:border-e qb-tablet:border-qb-line">
        <label htmlFor={INPUT_ID} className="sr-only">
          {t('companies.search_label')}
        </label>
        <Icon icon={SearchIcon} className="size-5 shrink-0 text-qb-ink-subtle" />
        <input
          id={INPUT_ID}
          name="q"
          type="search"
          defaultValue={params.query}
          maxLength={COMPANY_QUERY_MAX_LENGTH}
          placeholder={t('companies.search_placeholder')}
          enterKeyHint="search"
          autoComplete="off"
          // The reference's input keeps the browser's 1 px / 2 px padding.
          className="w-full min-w-0 bg-transparent px-0.5 py-px font-qb text-qb-body text-qb-ink-title outline-none placeholder:text-qb-ink-subtle"
        />
      </div>
      {/* A new set of filters in the URL (a "Show all" link, the back button) starts the fields again. */}
      <CompanyFilterFields key={`${params.category}|${params.location}`} category={params.category} location={params.location} />
      <button
        type="submit"
        className={cn(
          'qb-motion m-1 hidden h-[43px] shrink-0 cursor-pointer items-center self-center rounded-qb-md bg-qb-brand px-[34px] font-qb text-qb-body leading-[1.15] font-semibold text-qb-on-brand hover:bg-qb-brand-hover qb-tablet:inline-flex',
          focusRing,
        )}
      >
        {t('companies.search')}
      </button>
    </Form>
  );
}
