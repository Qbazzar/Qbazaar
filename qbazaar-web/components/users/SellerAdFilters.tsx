'use client';

import { useEarlyTypedText } from '@/hooks/useEarlyTyping';
import { Dialog } from '@base-ui/react/dialog';
import { useCallback, useId, useState, type FormEvent, type ReactNode } from 'react';

import { focusRing } from '@/components/design-system/focus-ring';
import { Icon } from '@/components/design-system/Icon';
import { FunnelIcon, SearchIcon } from '@/components/design-system/icons';
import { OptionSelect } from '@/components/design-system/OptionSelect';
import { getLocale } from '@/lib/i18n/locale';
import { t } from '@/lib/i18n/messages';
import { useCategoryTreeQuery } from '@/lib/queries/categories';
import { useQatarLocationsQuery } from '@/lib/queries/locations';
import { parseSellerPrice, SELLER_KEYWORD_MAX_LENGTH, sellerPriceText, serializeSellerPrice } from '@/lib/users/seller-ads-filters';
import { categorySelectOptions, citySelectOptions } from '@/lib/users/taxonomy-options';
import { cn } from '@/lib/utils';

import { cardSheet } from './card-sheet';
import { companyInfoTitle } from './CompanyInfoCard';
import type { SellerFilterValues } from './use-seller-ads-state';

interface SellerAdFiltersProps {
  values: SellerFilterValues;
  onApply: (values: SellerFilterValues) => void;
  onReset: () => void;
}

/** 14 px #4b4b4b, 8 px above its field. */
const fieldLabel = 'mb-2 block text-qb-caption text-qb-ink-body';
/** The reference's fields: a #EDEDED border, r10, 11 x 14 px. Typed text is the browser's black, 14 px. */
const fieldBox = 'rounded-qb-md border border-qb-line px-3.5 py-[11px]';
const typedText = 'font-qb text-qb-caption text-qb-black outline-none placeholder:text-qb-search-hint';
/**
 * The reference drops the inputs' outline; the keyboard focus is drawn on a box around the input instead, so
 * the input itself stays as the reference draws it.
 */
const focusWithin =
  'has-[input:focus-visible]:outline-2 has-[input:focus-visible]:outline-offset-2 has-[input:focus-visible]:outline-qb-brand-active has-[input:focus-visible]:outline-solid';

/** The reference's select boxes are inert divs: no pointer cursor and nothing on hover. */
const choiceField = cn('flex w-full cursor-auto items-center justify-between gap-2.5 text-start font-qb text-qb-caption', fieldBox);

/** "Advanced Filters": 18 px at 600 in #212121, as the "Info" card's title. */
const filtersTitle = cn(companyInfoTitle, 'mb-0');

/** The form's draft keeps the prices as typed, so "12." can be on its way to "12.5". */
interface SellerFiltersDraft extends Omit<SellerFilterValues, 'price_min' | 'price_max'> {
  price_min: string;
  price_max: string;
}

const priceText = (price: number | null) => (price === null ? '' : serializeSellerPrice(price));

function toDraft(values: SellerFilterValues): SellerFiltersDraft {
  return { ...values, price_min: priceText(values.price_min), price_max: priceText(values.price_max) };
}

/**
 * The company page's "Advanced Filters" (seller-organization.html): a
 * keyword, a price range, a category and a city ("City / Region"). The
 * design's real-estate sample copy ("Search Properties..", "Property
 * Type") reads "Search Ads.." and "Category" here: a company sells in
 * every category. The fields are a draft until "Apply Filter" (or Enter);
 * "Reset All" clears them and the list at once. The form stays mounted when
 * new filters apply (the back button, "Reset All"), so the focus survives,
 * and restarts its draft from them.
 */
function SellerAdFiltersForm({ values, onApply, onReset, title }: SellerAdFiltersProps & { title: ReactNode }) {
  const locale = getLocale();
  const id = useId();
  const needsLists = values.category_slug !== null || values.location_slug !== null;
  const [draft, setDraft] = useState(() => toDraft(values));
  const [rangeError, setRangeError] = useState(false);
  // The lists load once a select is about to be used, or at once when a filter already names a category or a place.
  const [wanted, setWanted] = useState(needsLists);
  const want = () => setWanted(true);
  const appliedKey = JSON.stringify(values);
  const [draftBase, setDraftBase] = useState(appliedKey);
  if (draftBase !== appliedKey) {
    setDraftBase(appliedKey);
    setDraft(toDraft(values));
    setRangeError(false);
    if (needsLists) setWanted(true);
  }
  const categories = categorySelectOptions(useCategoryTreeQuery({ enabled: wanted }).data ?? [], locale);
  const cities = citySelectOptions(useQatarLocationsQuery(undefined, { enabled: wanted }).data ?? [], locale);

  const patch = (next: Partial<SellerFiltersDraft>) => {
    setDraft((current) => ({ ...current, ...next }));
    setRangeError(false);
  };

  const adoptKeyword = useEarlyTypedText(useCallback((q: string) => setDraft((current) => ({ ...current, q })), []));

  const apply = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const priceMin = parseSellerPrice(draft.price_min);
    const priceMax = parseSellerPrice(draft.price_max);
    if (priceMin !== null && priceMax !== null && priceMax < priceMin) {
      setRangeError(true);
      return;
    }
    onApply({ ...draft, q: draft.q.trim(), price_min: priceMin, price_max: priceMax });
  };

  return (
    <form onSubmit={apply} role="search" aria-labelledby={`${id}-title`}>
      <div className="mb-[18px] flex items-center justify-between gap-3">
        <div id={`${id}-title`}>{title}</div>
        {/* 400 in the reference (typo.js "Reset All"); it is orange at rest, so its hover changes nothing. */}
        <button type="button" onClick={onReset} className={cn('qb-motion cursor-pointer font-qb text-qb-caption text-qb-brand', focusRing)}>
          {t('catalog.filters.reset_all')}
        </button>
      </div>
      <div className="flex flex-col gap-[18px]">
        <div>
          <span id={`${id}-search`} className={fieldLabel}>
            {t('catalog.filters.keyword')}
          </span>
          <label className={cn('flex items-center gap-2.5', fieldBox, focusWithin)}>
            <Icon icon={SearchIcon} size={16} className="text-qb-icon-faint" />
            <input
              type="text"
              ref={adoptKeyword}
              enterKeyHint="search"
              autoComplete="off"
              aria-labelledby={`${id}-search`}
              maxLength={SELLER_KEYWORD_MAX_LENGTH}
              placeholder={t('users.profile.filters.search_placeholder')}
              value={draft.q}
              onChange={(event) => patch({ q: event.target.value })}
              className={cn('w-full min-w-0 bg-transparent px-0.5 py-px', typedText)}
            />
          </label>
        </div>
        <div>
          <span id={`${id}-price`} className={fieldLabel}>
            {t('users.profile.filters.price_range')}{' '}
            <span className="text-qb-micro text-qb-ink-subtle">{t('users.profile.filters.currency')}</span>
          </span>
          <div role="group" aria-labelledby={`${id}-price`} className="flex items-center gap-2.5">
            <PriceInput
              label={t('catalog.filters.price_min_label')}
              placeholder={t('common.min')}
              value={draft.price_min}
              invalid={rangeError}
              errorId={`${id}-range`}
              onChange={(price) => patch({ price_min: price })}
            />
            <span aria-hidden="true" className="text-qb-icon-faint">
              –
            </span>
            <PriceInput
              label={t('catalog.filters.price_max_label')}
              placeholder={t('common.max')}
              value={draft.price_max}
              invalid={rangeError}
              errorId={`${id}-range`}
              onChange={(price) => patch({ price_max: price })}
            />
          </div>
          {rangeError ? (
            <p id={`${id}-range`} role="alert" className="mt-2 text-qb-caption text-qb-danger">
              {t('catalog.filters.range_error')}
            </p>
          ) : null}
        </div>
        <div>
          <span className={fieldLabel}>{t('users.profile.filters.category')}</span>
          <OptionSelect
            label={t('users.profile.filters.category')}
            placeholder={t('users.profile.filters.all_categories')}
            options={categories}
            value={draft.category_slug}
            onChange={(slug) => patch({ category_slug: slug })}
            onIntent={want}
            triggerClassName={choiceField}
            placeholderClassName="text-qb-ink-subtle"
            valueClassName="text-qb-ink-title"
            iconSize={16}
          />
        </div>
        <div>
          <span className={fieldLabel}>{t('users.profile.filters.region')}</span>
          <OptionSelect
            label={t('users.profile.filters.region')}
            placeholder={t('users.profile.filters.all_regions')}
            options={cities}
            value={draft.location_slug}
            onChange={(slug) => patch({ location_slug: slug })}
            onIntent={want}
            triggerClassName={choiceField}
            placeholderClassName="text-qb-ink-subtle"
            valueClassName="text-qb-ink-title"
            iconSize={16}
          />
        </div>
        {/* .qb-btn: 15 px at 500 (typo.js), line height 1.15, darker on hover. */}
        <button
          type="submit"
          className={cn(
            'qb-motion cursor-pointer rounded-qb-md bg-qb-brand p-[13px] font-qb text-qb-body-sm leading-[1.15] font-medium text-qb-on-brand hover:bg-qb-brand-hover',
            focusRing,
          )}
        >
          {t('catalog.filters.apply')}
        </button>
      </div>
    </form>
  );
}

interface PriceInputProps {
  label: string;
  placeholder: string;
  value: string;
  invalid: boolean;
  errorId: string;
  onChange: (price: string) => void;
}

function PriceInput({ label, placeholder, value, invalid, errorId, onChange }: PriceInputProps) {
  const adoptPrice = useEarlyTypedText((text) => onChange(sellerPriceText(text)));
  return (
    <span className={cn('flex min-w-0 flex-1 rounded-qb-md', focusWithin)}>
      <input
        type="text"
        inputMode="decimal"
        ref={adoptPrice}
        autoComplete="off"
        aria-label={label}
        aria-invalid={invalid || undefined}
        aria-describedby={invalid ? errorId : undefined}
        placeholder={placeholder}
        value={value}
        onChange={(event) => onChange(sellerPriceText(event.target.value))}
        className={cn('w-full min-w-0 bg-qb-surface', fieldBox, typedText)}
      />
    </span>
  );
}

/** The desktop sidebar card under "Info": white, a #EDEDED border, r16, 24 px. */
export function SellerFiltersCard(props: SellerAdFiltersProps) {
  return (
    <section className="rounded-qb-xl border border-qb-line bg-qb-surface p-6 font-qb">
      <SellerAdFiltersForm {...props} title={<h2 className={filtersTitle}>{t('users.profile.filters.title')}</h2>} />
    </section>
  );
}

/** Below 1001 px: the "Filter" trigger under the tabs and the same form in a bottom sheet, closed once applied. */
export function SellerFiltersSheet({ values, onApply, onReset }: SellerAdFiltersProps) {
  const [open, setOpen] = useState(false);

  return (
    <Dialog.Root open={open} onOpenChange={setOpen}>
      <Dialog.Trigger className={cn(cardSheet.trigger, 'font-semibold')}>
        {t('catalog.filters.open')}
        <Icon icon={FunnelIcon} size={15} />
      </Dialog.Trigger>
      <Dialog.Portal>
        <Dialog.Backdrop className={cardSheet.backdrop} />
        <Dialog.Popup className={cardSheet.popup}>
          <SellerAdFiltersForm
            values={values}
            onApply={(next) => {
              onApply(next);
              setOpen(false);
            }}
            onReset={() => {
              onReset();
              setOpen(false);
            }}
            title={<Dialog.Title className={filtersTitle}>{t('users.profile.filters.title')}</Dialog.Title>}
          />
        </Dialog.Popup>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
