'use client';

import { useMemo, useRef, useState } from 'react';

import { Button } from '@/components/design-system/Button';
import { focusRing } from '@/components/design-system/focus-ring';
import { Icon } from '@/components/design-system/Icon';
import { FieldSelect, type FieldSelectOption } from '@/components/design-system/FieldSelect';
import { InfoCircleTipIcon } from '@/components/design-system/icons';
import { Input, Textarea } from '@/components/design-system/Input';
import type { CategoryField, CategoryNode, Location } from '@/lib/api/types';
import { localized } from '@/lib/i18n/locale';
import { t } from '@/lib/i18n/messages';
import {
  AD_LIMITS,
  AD_TYPES,
  CONDITIONS,
  PRICE_TYPES,
  SHIPPING_OPTIONS,
  customFieldName,
  hasPrice,
  normalizeDigits,
  selectOptions,
  type AdFormField,
  type AdFormValues,
} from '@/lib/post-ad/form';
import { findPath } from '@/lib/post-ad/tree';
import { cn } from '@/lib/utils';
import { usePostAdStore } from '@/store/post-ad';

import { CategoryPicker } from './CategoryPicker';
import {
  AmountInput,
  ChoiceGroup,
  buttonLeading,
  FieldError,
  FieldLabel,
  FormSection,
  controlSize,
  describedBy,
  errorId,
  fieldId,
  selectSize,
  amountBox,
} from './FormParts';
import { PhotoUploader } from './PhotoUploader';

/** Store access shared by the sections: values, errors and an edit that clears the field's error. */
function useFormField() {
  const values = usePostAdStore((state) => state.values);
  const errors = usePostAdStore((state) => state.errors);
  const setValues = usePostAdStore((state) => state.setValues);
  const clearError = usePostAdStore((state) => state.clearError);
  const update = (patch: Partial<AdFormValues>, field?: AdFormField) => {
    setValues(patch);
    if (field) clearError(field);
  };
  return { values, errors, update };
}

const fieldGap = 'mb-[22px]';

/** An optional select keeps its "Choose" row, so a value can be taken back. */
function withEmptyChoice(options: FieldSelectOption[]): FieldSelectOption[] {
  return [{ value: '', label: t('post_ad.details.choose') }, ...options];
}

export function BasicInfoSection({ tree }: { tree: readonly CategoryNode[] }) {
  const { values, errors, update } = useFormField();
  const [pickerOpen, setPickerOpen] = useState(false);
  const categoryFieldRef = useRef<HTMLDivElement>(null);
  const categoryPath = findPath(tree, values.categoryId)
    .map((node) => localized(node.name))
    .join(' > ');
  const categoryValueId = `${fieldId('categoryId')}-value`;
  const categoryPickerId = `${fieldId('categoryId')}-picker`;
  const titleHintId = `${fieldId('title')}-hint`;
  const descriptionHintId = `${fieldId('description')}-hint`;

  return (
    <FormSection id="post-ad-section-basic" title={t('post_ad.basic.title')}>
      <div className={fieldGap}>
        <ChoiceGroup
          legend={t('post_ad.basic.ad_type')}
          name="ad_type"
          size="lg"
          value={values.adType}
          options={AD_TYPES.map((value) => ({ value, label: t(`post_ad.ad_type.${value}`) }))}
          onChange={(adType) => update({ adType })}
        />
      </div>

      <div>
        <FieldLabel htmlFor={fieldId('title')}>{t('post_ad.basic.ad_title')}</FieldLabel>
        <Input
          id={fieldId('title')}
          value={values.title}
          maxLength={AD_LIMITS.titleMax}
          placeholder={t('post_ad.basic.ad_title_placeholder')}
          autoComplete="off"
          aria-required
          onChange={(event) => update({ title: event.target.value }, 'title')}
          className="mb-2 h-[57px] rounded-qb-lg text-qb-body-sm text-qb-black"
          {...describedBy('title', errors.title, titleHintId)}
        />
        <FieldError name="title" message={errors.title} className="mt-0 mb-2" />
        <p id={titleHintId} className={cn('flex items-center gap-1.5 text-qb-label text-qb-brand', fieldGap)}>
          <Icon icon={InfoCircleTipIcon} size={14} />
          {t('post_ad.basic.ad_title_hint')}
        </p>
      </div>

      <div className={fieldGap}>
        <FieldLabel id={`${fieldId('categoryId')}-label`}>{t('post_ad.basic.category')}</FieldLabel>
        <div className="flex items-center gap-3 qb-tablet:items-stretch">
          {/* The one tab stop of the field: the box shows the choice, the "Select" button beside it is for the mouse. */}
          <div
            ref={categoryFieldRef}
            id={fieldId('categoryId')}
            role="combobox"
            tabIndex={0}
            aria-haspopup="dialog"
            aria-expanded={pickerOpen}
            aria-controls={pickerOpen ? categoryPickerId : undefined}
            aria-labelledby={`${fieldId('categoryId')}-label ${categoryValueId}`}
            aria-invalid={errors.categoryId ? true : undefined}
            aria-describedby={errors.categoryId ? errorId('categoryId') : undefined}
            onClick={() => setPickerOpen(true)}
            onKeyDown={(event) => {
              if (event.key !== 'Enter' && event.key !== ' ') return;
              event.preventDefault();
              setPickerOpen(true);
            }}
            className={cn(
              'min-h-[57px] flex-1 cursor-pointer rounded-qb-lg border p-4 text-qb-body-sm',
              focusRing,
              errors.categoryId ? 'border-qb-danger' : 'border-qb-line',
              categoryPath ? 'text-qb-ink' : 'text-qb-ink-subtle',
            )}
          >
            <span id={categoryValueId}>{categoryPath || t('post_ad.basic.category_placeholder')}</span>
          </div>
          <Button
            variant="soft"
            tabIndex={-1}
            aria-hidden="true"
            onMouseDown={(event) => event.preventDefault()}
            onClick={() => {
              // The dialog gives focus back to what had it, so the field has it, not this tab-skipped button.
              categoryFieldRef.current?.focus();
              setPickerOpen(true);
            }}
            className={cn(
              'h-auto shrink-0 px-[26px] text-qb-body-sm font-medium shadow-(--shadow-qb-brand-tight)',
              buttonLeading,
              'max-qb-tablet:rounded-qb-pill max-qb-tablet:border max-qb-tablet:border-qb-brand max-qb-tablet:px-4 max-qb-tablet:py-[9px] max-qb-tablet:text-qb-micro',
            )}
          >
            {t('post_ad.basic.category_select')}
          </Button>
        </div>
        <FieldError name="categoryId" message={errors.categoryId} />
        <CategoryPicker
          open={pickerOpen}
          onOpenChange={setPickerOpen}
          id={categoryPickerId}
          tree={tree}
          value={values.categoryId}
          onSelect={(categoryId) => {
            update({ categoryId }, 'categoryId');
            setPickerOpen(false);
          }}
        />
      </div>

      <PhotoUploader error={errors.photos} />

      <div>
        <FieldLabel htmlFor={fieldId('description')}>{t('post_ad.basic.description')}</FieldLabel>
        <Textarea
          id={fieldId('description')}
          rows={4}
          value={values.description}
          maxLength={AD_LIMITS.descriptionMax}
          placeholder={t('post_ad.basic.description_placeholder')}
          aria-required
          onChange={(event) => update({ description: event.target.value }, 'description')}
          className="mb-2 min-h-[122px] resize-y px-3.5 text-qb-body-sm text-qb-black"
          {...describedBy('description', errors.description, descriptionHintId)}
        />
        <FieldError name="description" message={errors.description} className="mt-0 mb-2" />
        <p id={descriptionHintId} className="font-qb-label text-qb-label text-qb-brand">
          {t('post_ad.basic.description_hint')}
        </p>
      </div>
    </FormSection>
  );
}

/** Condition and the chosen category's own fields (make, model, year...). */
export function DetailsSection({ fields }: { fields: readonly CategoryField[] }) {
  const { values, errors, update } = useFormField();

  return (
    <FormSection id="post-ad-section-details" title={t('post_ad.details.title')}>
      <div className="[display:grid] grid-cols-1 gap-x-4 gap-y-[22px] qb-tablet:grid-cols-2">
        <div>
          <FieldLabel htmlFor="post-ad-condition" optional={t('post_ad.optional')}>
            {t('post_ad.details.condition')}
          </FieldLabel>
          <FieldSelect
            id="post-ad-condition"
            label={t('post_ad.details.condition')}
            value={values.condition ?? ''}
            placeholder={t('post_ad.details.choose')}
            options={withEmptyChoice(CONDITIONS.map((condition) => ({ value: condition, label: t(`ads.condition.${condition}`) })))}
            onChange={(next) => update({ condition: CONDITIONS.find((item) => item === next) ?? null })}
            className={selectSize}
          />
        </div>

        {fields.map((field) => (
          <CustomField
            key={field.key}
            field={field}
            value={values.customFields[field.key]}
            error={errors[customFieldName(field.key)]}
            onChange={(value) =>
              update({ customFields: { ...values.customFields, [field.key]: value } }, customFieldName(field.key))
            }
          />
        ))}
      </div>
    </FormSection>
  );
}

function CustomField({
  field,
  value,
  error,
  onChange,
}: {
  field: CategoryField;
  value: string | boolean | undefined;
  error: string | undefined;
  onChange: (value: string | boolean) => void;
}) {
  const name = customFieldName(field.key);
  const id = fieldId(name);
  const label = localized(field.label);
  const optional = field.required ? undefined : t('post_ad.optional');

  if (field.type === 'boolean') {
    return (
      <div className="flex items-end">
        <label className="flex min-h-[53px] cursor-pointer items-center gap-3 text-qb-body-sm text-qb-ink-body">
          <input
            id={id}
            type="checkbox"
            checked={value === true}
            onChange={(event) => onChange(event.target.checked)}
            className="size-5 accent-qb-brand"
          />
          {label}
        </label>
      </div>
    );
  }

  const text = typeof value === 'string' ? value : '';
  return (
    <div>
      <FieldLabel htmlFor={id} optional={optional}>
        {label}
      </FieldLabel>
      {field.type === 'select' && field.options ? (
        <FieldSelect
          id={id}
          label={label}
          value={text}
          placeholder={t('post_ad.details.choose')}
          options={withEmptyChoice(selectOptions(field))}
          aria-required={field.required || undefined}
          onChange={onChange}
          className={selectSize}
          {...describedBy(name, error)}
        />
      ) : (
        <Input
          id={id}
          type={field.type === 'date' ? 'date' : 'text'}
          inputMode={field.type === 'number' ? 'decimal' : undefined}
          value={text}
          aria-required={field.required || undefined}
          maxLength={field.type === 'text' ? AD_LIMITS.customTextMax : undefined}
          onChange={(event) => onChange(field.type === 'number' ? normalizeDigits(event.target.value) : event.target.value)}
          className={controlSize}
          {...describedBy(name, error)}
        />
      )}
      <FieldError name={name} message={error} />
    </div>
  );
}

export function PriceSection() {
  const { values, errors, update } = useFormField();
  const priced = hasPrice(values.priceType);
  const currency = t('post_ad.price.currency');
  const feeHintId = `${fieldId('shippingFee')}-hint`;

  return (
    <FormSection id="post-ad-section-price" title={t('post_ad.price.title')}>
      <div className={fieldGap}>
        <ChoiceGroup
          legend={t('post_ad.price.shipping')}
          name="shipping"
          value={values.shipping}
          options={SHIPPING_OPTIONS.map((value) => ({ value, label: t(`post_ad.price.shipping_${value}`) }))}
          onChange={(shipping) => update({ shipping }, 'shippingFee')}
        />
      </div>

      {values.shipping === 'delivery' ? (
        <div className={fieldGap}>
          <FieldLabel htmlFor={fieldId('shippingFee')} optional={t('post_ad.optional')}>
            {t('post_ad.price.fee')}
          </FieldLabel>
          <AmountInput
            id={fieldId('shippingFee')}
            currency={currency}
            className={amountBox}
            value={values.shippingFee}
            placeholder="0"
            invalid={Boolean(errors.shippingFee)}
            onValueChange={(value) => update({ shippingFee: normalizeDigits(value) }, 'shippingFee')}
            {...describedBy('shippingFee', errors.shippingFee, feeHintId)}
          />
          <p id={feeHintId} className="mt-2 text-qb-label text-qb-ink-subtle">
            {t('post_ad.price.fee_hint')}
          </p>
          <FieldError name="shippingFee" message={errors.shippingFee} />
        </div>
      ) : null}

      <div className="[display:grid] grid-cols-1 gap-4 qb-tablet:grid-cols-2">
        <div>
          <FieldLabel htmlFor={fieldId('price')}>{t('post_ad.price.price')}</FieldLabel>
          <AmountInput
            id={fieldId('price')}
            currency={currency}
            className={priced ? amountBox : undefined}
            value={priced ? values.price : ''}
            placeholder="0"
            disabled={!priced}
            aria-required={priced || undefined}
            invalid={Boolean(errors.price)}
            onValueChange={(value) => update({ price: normalizeDigits(value) }, 'price')}
            {...describedBy('price', errors.price)}
          />
          <FieldError name="price" message={errors.price} />
        </div>
        <div>
          <FieldLabel htmlFor="post-ad-price-type">{t('post_ad.price.price_type')}</FieldLabel>
          <FieldSelect
            id="post-ad-price-type"
            label={t('post_ad.price.price_type')}
            value={values.priceType}
            options={PRICE_TYPES.map((type) => ({ value: type, label: t(`ads.price.${type}`) }))}
            onChange={(next) => {
              const priceType = PRICE_TYPES.find((type) => type === next);
              if (priceType) update({ priceType }, 'price');
            }}
            className={selectSize}
          />
        </div>
      </div>
    </FormSection>
  );
}

/** A city opens its districts beside it, as the design's category list opens its sub-categories. */
function cityOptions(cities: readonly Location[]): FieldSelectOption[] {
  return cities.map((city) => ({
    value: city.id,
    label: localized(city.name),
    children: city.children.map((district) => ({ value: district.id, label: localized(district.name) })),
  }));
}

const wholeCityLabel = (city: FieldSelectOption) => t('post_ad.location.whole_city', { city: city.label });

export function LocationSection({ cities }: { cities: readonly Location[] }) {
  const { values, errors, update } = useFormField();
  const areaOptions = useMemo(() => cityOptions(cities), [cities]);
  const noteId = 'post-ad-address-note';

  return (
    <FormSection id="post-ad-section-location" title={t('post_ad.location.title')}>
      <div className="mb-[18px] [display:grid] grid-cols-1 gap-4 qb-tablet:grid-cols-2">
        <div>
          <FieldLabel htmlFor={fieldId('postalCode')} optional={t('post_ad.optional')}>
            {t('post_ad.location.postal_code')}
          </FieldLabel>
          <Input
            id={fieldId('postalCode')}
            value={values.postalCode}
            maxLength={AD_LIMITS.postalCodeMax}
            placeholder="XXXXX"
            autoComplete="postal-code"
            onChange={(event) => update({ postalCode: normalizeDigits(event.target.value) }, 'postalCode')}
            className={controlSize}
            {...describedBy('postalCode', errors.postalCode)}
          />
          <FieldError name="postalCode" message={errors.postalCode} />
        </div>
        <div>
          <FieldLabel htmlFor={fieldId('locationId')}>{t('post_ad.location.area')}</FieldLabel>
          <FieldSelect
            id={fieldId('locationId')}
            label={t('post_ad.location.area')}
            value={values.locationId ?? ''}
            placeholder={t('post_ad.location.area_placeholder')}
            options={areaOptions}
            parentLabel={wholeCityLabel}
            aria-required
            onChange={(locationId) => update({ locationId: locationId || null }, 'locationId')}
            className={selectSize}
            rowClassName="font-medium"
            {...describedBy('locationId', errors.locationId)}
          />
          <FieldError name="locationId" message={errors.locationId} />
        </div>
      </div>

      <div>
        <FieldLabel htmlFor={fieldId('street')} optional={t('post_ad.optional')}>
          {t('post_ad.location.street')}
        </FieldLabel>
        <Input
          id={fieldId('street')}
          value={values.street}
          maxLength={AD_LIMITS.streetMax}
          placeholder={t('post_ad.location.street_placeholder')}
          autoComplete="street-address"
          onChange={(event) => update({ street: event.target.value }, 'street')}
          className={cn(controlSize, 'mb-3.5')}
          {...describedBy('street', errors.street)}
        />
        <FieldError name="street" message={errors.street} className="mt-0 mb-3.5" />
      </div>

      <label className="mb-2 flex cursor-pointer items-center gap-3 text-qb-body-sm text-qb-ink-body">
        <input
          type="checkbox"
          checked={values.showFullAddress}
          aria-describedby={noteId}
          onChange={(event) => update({ showFullAddress: event.target.checked })}
          className="size-5 shrink-0 accent-qb-brand"
        />
        {t('post_ad.location.show_full_address')}
      </label>
      <p id={noteId} className="text-qb-label leading-[1.6] text-qb-ink-subtle">
        {t('post_ad.location.note')}
      </p>
    </FormSection>
  );
}
