'use client';

/**
 * The "Save Search" dialog: a name for the current filters, sent as a saved
 * search. `SaveSearchButton` loads it on demand, so the form code stays off
 * the catalog and search pages until a signed-in visitor opens it.
 */
import { useForm } from 'react-hook-form';
import { toast } from '@/lib/toast';

import { fieldErrorText } from '@/components/auth/FieldError';
import { Button } from '@/components/design-system/Button';
import { Field } from '@/components/design-system/Field';
import { Input } from '@/components/design-system/Input';
import { Modal } from '@/components/design-system/Modal';
import { useOpenAfterMount } from '@/components/design-system/use-open-after-mount';
import { headingFont } from '@/components/catalog/layout';
import { t } from '@/lib/i18n/messages';
import { useSaveSearchMutation } from '@/lib/queries/search';
import { ApiClientError } from '@/lib/api/auth';
import type { SearchQueryParams } from '@/lib/api/types';

/** `SaveSearchRequest.name` in the contract. */
const NAME_MAX_LENGTH = 60;

interface FormValues {
  name: string;
}

// A plain rule rather than a zod schema: it keeps zod (about 64 KB of script) off the catalog and search pages.
function validateName(value: string): string | true {
  const name = value.trim();
  if (!name) return 'search.save_search.name_required';
  return name.length <= NAME_MAX_LENGTH || 'search.save_search.name_max';
}

interface SaveSearchDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  params: SearchQueryParams;
  /** The search is saved under the given filters. */
  onSaved: (params: SearchQueryParams) => void;
}

export function SaveSearchDialog({ open, onOpenChange, params, onSaved }: SaveSearchDialogProps) {
  const mutation = useSaveSearchMutation();
  const form = useForm<FormValues>({ defaultValues: { name: '' } });
  const shown = useOpenAfterMount(open);

  const onSubmit = form.handleSubmit((values) => {
    mutation.mutate(
      { name: values.name.trim(), query_params: params },
      {
        onSuccess: () => {
          toast.success(t('search.save_search.success_toast', 'تم حفظ البحث'));
          form.reset();
          onOpenChange(false);
          onSaved(params);
        },
        onError: (err) => toast.error(saveErrorMessage(err)),
      },
    );
  });

  const nameError = form.formState.errors.name?.message;

  return (
    <Modal
      open={shown}
      onOpenChange={onOpenChange}
      showCloseButton
      className={headingFont}
      title={t('search.save_search.dialog_title', 'احفظ هذا البحث')}
      description={t('search.save_search.dialog_subtitle', 'سنحفظ الفلاتر الحالية لتعيد تشغيلها متى شئت.')}
    >
      <form onSubmit={onSubmit} noValidate className="flex flex-col gap-6">
        <Field
          label={t('search.save_search.name_label', 'اسم البحث')}
          error={fieldErrorText(nameError)}
          required
        >
          {(control) => (
            <Input
              {...control}
              autoComplete="off"
              maxLength={NAME_MAX_LENGTH}
              placeholder={t('search.save_search.name_placeholder')}
              {...form.register('name', { validate: validateName })}
            />
          )}
        </Field>
        <div className="flex flex-col-reverse gap-3 qb-tablet:flex-row qb-tablet:justify-end">
          <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
            {t('search.save_search.cancel', 'إلغاء')}
          </Button>
          <Button type="submit" disabled={mutation.isPending}>
            {mutation.isPending ? t('search.save_search.saving', 'جاري الحفظ…') : t('search.save_search.save', 'حفظ')}
          </Button>
        </div>
      </form>
    </Modal>
  );
}

/** Messages are keyed by the contract code, e.g. `SEARCH_004` (saved-search limit). */
function saveErrorMessage(err: unknown): string {
  const byCode = err instanceof ApiClientError ? t(`search.errors.${err.code.toLowerCase()}`, '') : '';
  return byCode || t('search.errors.save_failed', 'تعذّر حفظ البحث');
}
