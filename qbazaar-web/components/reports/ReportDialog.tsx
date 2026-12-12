'use client';

/**
 * The report form of product.html at every width: "Report this ad", one
 * reason from a short list of radio rows, then Cancel and "Submit Report".
 * RHF + Zod check it first; the API stays the source of truth. The soft
 * errors (`REPORT_002` already reported, `REPORT_001` yourself) are toasted
 * by the mutation hook and close the form. A sent report swaps the form for
 * its reference and a link to My reports.
 */
import { useEffect, useId, useRef, useState } from 'react';
import Link from 'next/link';
import { useForm } from 'react-hook-form';

import { FieldError } from '@/components/auth/FieldError';
import { CardDialog } from '@/components/design-system/CardDialog';
import { focusRing } from '@/components/design-system/focus-ring';
import { useOpenAfterMount } from '@/components/design-system/use-open-after-mount';
import { LoaderCircleIcon } from '@/components/design-system/icons';
import { useSubmitReportMutation } from '@/lib/queries/reports';
import { t } from '@/lib/i18n/messages';
import { cn } from '@/lib/utils';
import { ReferenceText } from './ReferenceText';
import type { ReportCategory, ReportTarget } from '@/lib/api/types';

/**
 * The reference's five ad reasons, in its order, on the API's categories
 * ("Prohibited item" is the API's `inappropriate`). Accounts get the
 * reasons that apply to a person; `other` stays out because the API wants
 * a description with it and the reference form has none.
 */
const REASONS: Record<'ad' | 'user', readonly ReportCategory[]> = {
  ad: ['fraud', 'inappropriate', 'wrong_category', 'duplicate', 'offensive'],
  user: ['fraud', 'spam', 'offensive', 'inappropriate'],
};

interface ReportFormValues {
  category: ReportCategory | undefined;
}

// A plain required rule rather than a zod schema: it keeps zod (about 64 KB of script) off the ad and seller pages.
const categoryRules = { required: 'reports.errors.category_required' };

/** An 18 px ring (#cbcbcb), a brand ring around a 9 px brand dot once chosen. */
const radio = [
  'size-[18px] shrink-0 cursor-pointer appearance-none rounded-full border-[1.5px] border-qb-radio bg-qb-surface',
  'checked:border-qb-brand checked:bg-qb-brand checked:shadow-[inset_0_0_0_3px_var(--color-qb-surface)]',
  focusRing,
].join(' ');

// The reference leaves these at the browser's default button size (13.33 px).
const footerButton = cn('h-[43px] flex-1 cursor-pointer rounded-qb-md text-[13.33px] font-semibold qb-motion', focusRing);

interface ReportDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  target_type: ReportTarget;
  target_id: string;
  /** The target now has a report on file: just sent, or sent before. */
  onReported: () => void;
}

export function ReportDialog({ open, onOpenChange, target_type, target_id, onReported }: ReportDialogProps) {
  const mutation = useSubmitReportMutation();
  const errorId = useId();
  const audience = target_type === 'ad' ? 'ad' : 'user';
  const shown = useOpenAfterMount(open);
  const [reference, setReference] = useState<string | null>(null);

  const form = useForm<ReportFormValues>({
    defaultValues: { category: undefined },
    mode: 'onSubmit',
  });

  // Reset the form whenever the dialog closes so the next open is clean.
  useEffect(() => {
    if (!open) {
      form.reset();
      setReference(null);
    }
  }, [open, form]);

  const onSubmit = form.handleSubmit(({ category }) => {
    // The required rule has already stopped an empty choice; the check narrows the type.
    if (mutation.isPending || !category) return;
    mutation.mutate(
      { target_type, target_id, category, description: undefined },
      {
        onSuccess: (report) => {
          setReference(report.reference);
          onReported();
        },
        onError: (err) => {
          if (err.code === 'REPORT_002') onReported();
          if (err.code === 'REPORT_002' || err.code === 'REPORT_001') onOpenChange(false);
        },
      },
    );
  });

  const categoryError = form.formState.errors.category?.message;

  return (
    <CardDialog
      open={shown}
      onOpenChange={onOpenChange}
      title={reference ? t('reports.success.title') : t(`reports.dialog.title_${audience}`)}
      description={reference ? undefined : t(`reports.dialog.subtitle_${audience}`)}
      widthClassName="max-w-[480px]"
    >
      {/* Rendered empty from the start: a live region announces text added later, not one that appears with its text. */}
      <p role="status" className={cn('text-qb-caption text-qb-ink-feature', reference && 'mt-4 mb-5')}>
        {reference ? <ReferenceText messageKey="reports.success.reference" reference={reference} /> : null}
      </p>
      {reference ? (
        <ReportReceived onClose={() => onOpenChange(false)} />
      ) : (
      <form onSubmit={onSubmit} noValidate>
        <fieldset aria-describedby={categoryError ? errorId : undefined}>
          <legend className="sr-only">{t('reports.dialog.heading')}</legend>
          <div className="flex flex-col gap-0.5">
            {REASONS[audience].map((category) => (
              <label
                key={category}
                className="flex cursor-pointer items-center gap-3 border-b border-qb-line px-1 py-[13px] text-qb-caption text-qb-ink-feature"
              >
                <input type="radio" value={category} className={radio} {...form.register('category', categoryRules)} />
                <span>{t(audience === 'ad' ? `reports.ad_reasons.${category}` : `reports.categories.${category}.label`)}</span>
              </label>
            ))}
          </div>
          <FieldError id={errorId} message={categoryError} />
        </fieldset>

        <div className="mt-5 flex gap-3">
          <button
            type="button"
            onClick={() => onOpenChange(false)}
            className={cn(footerButton, 'border border-qb-line bg-qb-surface text-qb-ink-body hover:brightness-[.96]')}
          >
            {t('common.cancel')}
          </button>
          <button
            type="submit"
            aria-disabled={mutation.isPending || undefined}
            className={cn(footerButton, 'inline-flex items-center justify-center gap-2 bg-qb-brand text-qb-on-brand hover:bg-qb-brand-hover')}
          >
            {mutation.isPending ? <LoaderCircleIcon className="size-4 animate-spin" aria-hidden /> : null}
            {t('reports.submit')}
          </button>
        </div>
      </form>
      )}
    </CardDialog>
  );
}

function ReportReceived({ onClose }: { onClose: () => void }) {
  const closeRef = useRef<HTMLButtonElement>(null);

  // The submit button that had focus is gone with the form: land on the way out.
  useEffect(() => {
    closeRef.current?.focus();
  }, []);

  return (
    <div className="flex flex-col gap-5">
      <Link href="/account/reports" className="text-qb-caption font-semibold text-qb-brand hover:underline">
        {t('reports.success.view')}
      </Link>
      <button
        ref={closeRef}
        type="button"
        onClick={onClose}
        className={cn(footerButton, 'flex-none bg-qb-brand text-qb-on-brand hover:bg-qb-brand-hover')}
      >
        {t('reports.success.close')}
      </button>
    </div>
  );
}
