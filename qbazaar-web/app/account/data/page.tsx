'use client';

/**
 * The "Delete Account" panel of account.html (Figma 401:10866 / 438:18762):
 * the warning, the "I understand" box, then "Delete My Account", which asks
 * for the proof the API requires (`DELETE /account/delete-request`): the
 * password, or the emailed code for an account without one (AccountProofField).
 * Under it, deactivating (`POST /account/deactivate`) stays available as the
 * gentler option, confirmed the same way. "Export my data" lives in Data
 * Protection.
 *
 * After either request the user is signed out and sent to `/login` with a
 * sticky notice (`?deactivated=1` or `?deleted=1`).
 */
import { useMemo, useState, type FormEvent } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { toast } from '@/lib/toast';

import { Button } from '@/components/design-system/Button';
import { showDesignToast } from '@/components/design-system/design-toast';
import { Field } from '@/components/design-system/Field';
import { focusRing } from '@/components/design-system/focus-ring';
import { LoaderCircleIcon } from '@/components/design-system/icons';
import { Textarea } from '@/components/design-system/Input';
import { Modal } from '@/components/design-system/Modal';
import { fieldErrorText } from '@/components/auth/FieldError';
import { PasswordInput } from '@/components/auth/PasswordInput';
import { AccountProofField, useAccountProof, type AccountProofState } from '@/components/account/AccountProofField';
import { ModalActions } from '@/components/account/ModalActions';
import { usePaymentsEnabled } from '@/components/features/FeaturesProvider';
import { apiErrorLink, apiErrorMessage, type ErrorLink } from '@/components/account/api-error-message';
import { t } from '@/lib/i18n/messages';
import { cn } from '@/lib/utils';
import { deactivateAccount, requestAccountDeletion } from '@/lib/api/account';
import { ApiClientError } from '@/lib/api/auth';
import { AuthErrorCode, UserErrorCode, type AccountProof } from '@/lib/api/types';
import { useAccountProfileQuery } from '@/lib/queries/account';
import {
  deactivateSchema,
  deleteAccountSchema,
  type DeactivateInput,
  type DeleteAccountInput,
} from '@/lib/validation/account';
import { useAuth } from '@/hooks/useAuth';

type LifecycleInput = DeactivateInput | DeleteAccountInput;
type LifecycleFlow = 'deactivate' | 'delete';

export default function AccountDataPage() {
  return (
    <div className="flex flex-col gap-5 font-qb">
      <DeleteAccountCard />
      <DeactivateAccountLine />
    </div>
  );
}

function DeleteAccountCard() {
  const router = useRouter();
  const { logout } = useAuth();
  const [understood, setUnderstood] = useState(false);
  const [confirmMissing, setConfirmMissing] = useState(false);
  const [open, setOpen] = useState(false);
  // Loaded with the page, so the dialog knows at once whether to ask for the password or a code.
  const { data: profile } = useAccountProfileQuery();
  const paymentsEnabled = usePaymentsEnabled();

  return (
    <section
      aria-labelledby="delete-account-title"
      className="rounded-qb-xl border border-qb-acct-delete-line bg-qb-surface p-7"
    >
      <h2 id="delete-account-title" className="mb-3 text-qb-h5 font-semibold tracking-normal text-qb-acct-danger">
        {t('account.data.delete.title')}
      </h2>
      <p className="mb-5 text-qb-body-sm leading-[1.6] text-qb-ink-faint">{t(paymentsEnabled ? 'account.data.delete.body' : 'account.data.delete.body_cash')}</p>
      <label className="mb-5 flex w-fit cursor-pointer items-center gap-2.5 text-qb-body-sm text-qb-ink-body">
        <input
          type="checkbox"
          checked={understood}
          onChange={(event) => {
            setUnderstood(event.target.checked);
            setConfirmMissing(false);
          }}
          aria-invalid={confirmMissing || undefined}
          aria-describedby={confirmMissing ? 'delete-account-confirm-error' : undefined}
          className={cn('ms-1 size-[18px] shrink-0 cursor-pointer accent-qb-acct-danger', focusRing)}
        />
        {t('account.data.delete.understand')}
      </label>
      {confirmMissing ? (
        <p id="delete-account-confirm-error" role="alert" className="-mt-3 mb-5 text-qb-caption text-qb-danger">
          {t('account.data.delete.understand_required')}
        </p>
      ) : null}
      {/* Never disabled, as in the reference: without the tick it asks for it instead. */}
      <button
        type="button"
        onClick={() => (understood ? setOpen(true) : setConfirmMissing(true))}
        className={cn(
          'cursor-pointer rounded-qb-md bg-qb-acct-danger px-8 py-[13px] text-[13.3333px] leading-[1.15] font-semibold text-qb-on-brand hover:brightness-[0.96]',
          focusRing,
        )}
      >
        {t('account.data.delete.submit')}
      </button>

      <LifecycleDialog
        flow="delete"
        open={open}
        onOpenChange={setOpen}
        title={t('account.data.delete.dialog_title')}
        description={t('account.data.delete.dialog_body')}
        reason={null}
        hasPassword={profile?.has_password}
        onConfirm={async (values, proof) => {
          await requestAccountDeletion({ proof, reason: values.reason ?? null });
          showDesignToast(t('account.data.delete.scheduled_toast'));
          await logout();
          router.replace('/login?deleted=1');
        }}
      />
    </section>
  );
}

/** Deactivating hides the account until the next sign-in; nothing is deleted. */
function DeactivateAccountLine() {
  const router = useRouter();
  const { logout } = useAuth();
  const [open, setOpen] = useState(false);
  // The same cached profile as the deletion card: password or emailed code.
  const { data: profile } = useAccountProfileQuery();

  return (
    <>
      <p className="text-qb-caption text-qb-ink-subtle">
        {t('account.data.deactivate.instead')}{' '}
        <button
          type="button"
          onClick={() => setOpen(true)}
          className={cn('cursor-pointer font-medium text-qb-brand underline', focusRing)}
        >
          {t('account.data.deactivate.submit')}
        </button>
      </p>
      <LifecycleDialog
        flow="deactivate"
        open={open}
        onOpenChange={setOpen}
        title={t('account.data.deactivate.dialog_title')}
        description={t('account.data.deactivate.dialog_body')}
        withReason
        hasPassword={profile?.has_password}
        onConfirm={async (values, proof) => {
          await deactivateAccount({ proof, reason: values.reason ?? null });
          // Sign the user out locally so the deactivated session can't keep poking
          // protected endpoints; the login notice is the user-visible confirmation.
          await logout();
          router.replace('/login?deactivated=1');
        }}
      />
    </>
  );
}

// ── Shared confirmation dialog ────────────────────────────────────────────

interface LifecycleDialogProps {
  flow: LifecycleFlow;
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: string;
  description: string;
  /** Show the free-text reason field (deactivate). */
  withReason?: boolean;
  /** Reason picked outside the dialog (delete). */
  reason?: string | null;
  /** The profile's `has_password`, undefined until it arrives: the password, or the emailed code without one. */
  hasPassword?: boolean;
  onConfirm: (values: LifecycleInput, proof: AccountProof) => Promise<void>;
}

/** "Delete Account?" confirmation of 438:18762, with the proof the API requires. */
function LifecycleDialog({
  flow,
  open,
  onOpenChange,
  title,
  description,
  withReason,
  reason,
  hasPassword,
  onConfirm,
}: LifecycleDialogProps) {
  const proof = useAccountProof(hasPassword);
  const paymentsEnabled = usePaymentsEnabled();
  // react-hook-form reads the latest resolver on every validation, so a switch of proof applies at once.
  const resolver = useMemo(
    () => zodResolver(flow === 'delete' ? deleteAccountSchema(proof.method) : deactivateSchema(proof.method)),
    [flow, proof.method],
  );
  const form = useForm<LifecycleInput>({
    resolver,
    mode: 'onBlur',
    defaultValues: { password: '', reason: '' },
  });

  const [refusal, setRefusal] = useState<Refusal | null>(null);

  const onSubmit = (event: FormEvent<HTMLFormElement>) => {
    // Checked before the other fields so a missing code shows together with their errors.
    const codeProof = proof.method === 'code' ? proof.codeProof() : null;
    void form.handleSubmit(async (values) => {
      const accountProof: AccountProof | null = proof.method === 'password' ? { password: values.password } : codeProof;
      if (!accountProof) return;
      setRefusal(null);
      try {
        await onConfirm(withReason ? values : { password: values.password, reason }, accountProof);
      } catch (err) {
        handleLifecycleError(err, form, proof, setRefusal, paymentsEnabled);
      }
    })(event);
  };

  const submitting = form.formState.isSubmitting;
  const errors = form.formState.errors;
  const prefix = `${flow}-account`;

  // Cancel, Escape and the close button all leave the dialog in its first state for the next opening.
  const changeOpen = (next: boolean) => {
    if (!next && submitting) return;
    if (!next) {
      form.reset({ password: '', reason: '' });
      proof.reset();
      setRefusal(null);
    }
    onOpenChange(next);
  };

  const passwordField = (
    <Field
      id={`${prefix}-password`}
      label={t(`account.data.${flow}.password_label`)}
      required
      error={fieldErrorText(errors.password?.message)}
    >
      {(control) => (
        <PasswordInput {...control} autoComplete="current-password" placeholder="••••••••" {...form.register('password')} />
      )}
    </Field>
  );

  return (
    <Modal
      open={open}
      onOpenChange={changeOpen}
      title={title}
      description={description}
    >
      <form onSubmit={onSubmit} noValidate className="flex flex-col gap-5 text-start">
        <AccountProofField
          proof={proof}
          passwordField={passwordField}
          required
          onSwitch={() => form.clearErrors('password')}
        />

        {withReason ? (
          <Field
            id={`${prefix}-reason`}
            label={t(`account.data.${flow}.reason_label`)}
            error={fieldErrorText(errors.reason?.message)}
          >
            {(control) => (
              <Textarea
                {...control}
                rows={3}
                maxLength={280}
                placeholder={t(`account.data.${flow}.reason_placeholder`)}
                {...form.register('reason')}
              />
            )}
          </Field>
        ) : null}

        {refusal ? <RefusalNotice refusal={refusal} codeKept={proof.method === 'code'} /> : null}

        <ModalActions className="mt-1">
          <Button type="submit" size="sm" disabled={submitting} className={cn(submitting && 'cursor-progress')}>
            {submitting ? (
              <>
                <LoaderCircleIcon className="animate-spin" aria-hidden="true" />
                {t(`account.data.${flow}.confirming`)}
              </>
            ) : (
              t(`account.data.${flow}.confirm`)
            )}
          </Button>
          <Button type="button" variant="muted" size="sm" disabled={submitting} onClick={() => changeOpen(false)}>
            {t(`account.data.${flow}.cancel`)}
          </Button>
        </ModalActions>
      </form>
    </Modal>
  );
}

interface Refusal {
  message: string;
  link: ErrorLink | null;
}

/**
 * Why the API refused the request (money owed, order open, …) and where to
 * sort it out. A refused deletion leaves the emailed code unspent, which the
 * notice says when the user confirmed with one.
 */
function RefusalNotice({ refusal, codeKept }: { refusal: Refusal; codeKept: boolean }) {
  return (
    <div role="alert" className="flex flex-col gap-2 text-qb-caption text-qb-danger">
      <p>{refusal.message}</p>
      {codeKept ? <p className="text-qb-ink-secondary">{t('account.proof.code_kept')}</p> : null}
      {refusal.link ? (
        <Link href={refusal.link.href} className={cn('w-fit font-medium text-qb-brand underline', focusRing)}>
          {refusal.link.label}
        </Link>
      ) : null}
    </div>
  );
}

function isWrongPassword(err: ApiClientError): boolean {
  return err.code === UserErrorCode.DeactivationPasswordRequired;
}

function mapFieldErrors(
  err: ApiClientError,
  form: ReturnType<typeof useForm<LifecycleInput>>,
  proof: AccountProofState,
): boolean {
  const known: string[] = ['password', 'reason'];
  let mapped = false;
  for (const [field, messages] of Object.entries(err.details ?? {})) {
    if (!messages?.length) continue;
    if (field === 'reauth_code') {
      proof.setCodeError(messages[0]);
      mapped = true;
    } else if (known.includes(field)) {
      form.setError(field as keyof LifecycleInput, { type: 'server', message: messages[0] });
      mapped = true;
    }
  }
  return mapped;
}

/** The refusals that say why a deletion cannot go through, with or without a page to fix it. */
function isRefusal(err: ApiClientError): boolean {
  return ['ACCOUNT_003', 'ACCOUNT_004', 'ACCOUNT_005', 'ACCOUNT_006'].includes(err.code);
}

/**
 * Both `DELETE /account/delete-request` and `POST /account/deactivate` answer
 * a wrong password with USER_005 and a wrong or expired code with ACCOUNT_001
 * (shown under the code boxes); the ACCOUNT_003..006 refusals of deletion
 * show inline with a link to the page that clears them.
 */
function handleLifecycleError(
  err: unknown,
  form: ReturnType<typeof useForm<LifecycleInput>>,
  proof: AccountProofState,
  setRefusal: (refusal: Refusal) => void,
  paymentsEnabled: boolean,
) {
  if (!(err instanceof ApiClientError)) {
    toast.error(t('auth.errors.unknown'));
    return;
  }
  if (err.code === AuthErrorCode.ValidationFailed && mapFieldErrors(err, form, proof)) return;
  if (err.code === 'ACCOUNT_001') {
    proof.setCodeError(apiErrorMessage(err));
    return;
  }
  if (isWrongPassword(err)) {
    const msg = apiErrorMessage(err);
    form.setError('password', { type: 'server', message: msg });
    toast.error(msg);
    return;
  }
  const link = apiErrorLink(err, paymentsEnabled);
  if (link || isRefusal(err)) {
    setRefusal({ message: apiErrorMessage(err), link });
    return;
  }
  toast.error(apiErrorMessage(err));
}
