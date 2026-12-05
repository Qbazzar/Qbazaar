'use client';

import { useRef, useState, type FormEvent } from 'react';
import { toast } from '@/lib/toast';

import { Badge } from '@/components/design-system/Badge';
import { Button } from '@/components/design-system/Button';
import { Field } from '@/components/design-system/Field';
import { BankQnbIcon, TrashIcon } from '@/components/design-system/icons';
import { Input } from '@/components/design-system/Input';
import { AccountPageFrame } from '@/components/orders/AccountPageFrame';
import { CheckoutPanel } from '@/components/orders/CheckoutPanel';
import { ConfirmDialog } from '@/components/orders/ConfirmDialog';
import { focusFirstInvalid } from '@/components/orders/focus-invalid';
import { FormError } from '@/components/orders/NoteField';
import { PageState } from '@/components/orders/PageState';
import type { BankAccount } from '@/lib/api/commerce-types';
import { t } from '@/lib/i18n/messages';
import { formatDateTime } from '@/lib/orders/dates';
import { dealErrorMessage, fieldErrors, isHandledGlobally } from '@/lib/orders/errors';
import { formatIbanForDisplay, isValidIban, normalizeIban } from '@/lib/orders/iban';
import { LIMITS, validateText } from '@/lib/orders/validation';
import { useAddBankAccountMutation, useBankAccountsQuery, useDeleteBankAccountMutation } from '@/lib/queries/wallet';

import { PayoutProofField, usePayoutProof } from './PayoutProofField';
import { walletTrail } from './wallet-trail';

/** `/account/wallet/bank-accounts`: payout IBANs, masked, as rows of the payment-method list (504:25438). */
export function BankAccountsView() {
  const query = useBankAccountsQuery();

  return (
    <AccountPageFrame breadcrumb={walletTrail(t('orders.bank.title'))} title={t('orders.bank.title')} description={t('orders.bank.subtitle')}>
      <CheckoutPanel title={t('orders.bank.saved_title')} titleId="bank-accounts" layout="flush">
        {query.isPending ? (
          <PageState kind="loading" />
        ) : query.isError ? (
          <PageState kind="error" onRetry={() => query.refetch()} />
        ) : query.data.length === 0 ? (
          <p className="py-7 text-qb-body text-qb-ink-secondary">{t('orders.bank.empty')}</p>
        ) : (
          <ul className="flex flex-col">
            {query.data.map((account) => (
              <BankAccountRow key={account.id} account={account} />
            ))}
          </ul>
        )}
      </CheckoutPanel>
      <AddBankAccountForm isFirst={query.data?.length === 0} />
    </AccountPageFrame>
  );
}

function BankAccountRow({ account }: { account: BankAccount }) {
  const [confirming, setConfirming] = useState(false);
  const ending = account.iban_masked.replace(/\s/g, '').slice(-4);

  return (
    <li className="flex items-center gap-5 border-b border-qb-line px-2.5 py-[22px]">
      <span aria-hidden="true" className="flex size-14 shrink-0 items-center justify-center rounded-[14px] bg-qb-brand-soft text-qb-info [&_svg]:size-[26px]">
        <BankQnbIcon />
      </span>
      <div className="min-w-0 flex-1">
        <p className="flex flex-wrap items-center gap-2 text-qb-body-lg font-semibold text-qb-ink">
          <span dir="auto" className="truncate">
            {account.holder_name}
          </span>
          {account.is_default ? (
            <Badge tone="success" size="sm" font="label">
              {t('orders.bank.default')}
            </Badge>
          ) : null}
        </p>
        <p className="mt-1 text-qb-body-sm leading-[1.5] text-qb-ink-subtle">
          <span dir="ltr" className="font-medium tracking-wide">
            {account.iban_masked}
          </span>
          {account.bank_name ? (
            <>
              {' · '}
              <bdi>{account.bank_name}</bdi>
            </>
          ) : null}
        </p>
        {account.payout_available_at ? <PayoutHoldNote availableAt={account.payout_available_at} /> : null}
      </div>
      <Button
        variant="ghost"
        size="icon"
        aria-label={t('orders.bank.remove_label', { iban: ending })}
        onClick={() => setConfirming(true)}
        className="text-qb-danger hover:bg-qb-danger-soft"
      >
        <TrashIcon aria-hidden="true" />
      </Button>
      <RemoveBankAccountDialog accountId={account.id} open={confirming} onOpenChange={setConfirming} />
    </li>
  );
}

/** A newly added account receives withdrawals only once its hold is over. */
function PayoutHoldNote({ availableAt }: { availableAt: string }) {
  return <p className="mt-1 text-qb-caption text-qb-ink-secondary">{t('orders.bank.on_hold', { date: formatDateTime(availableAt) })}</p>;
}

interface RemoveBankAccountDialogProps {
  accountId: string;
  open: boolean;
  onOpenChange: (open: boolean) => void;
}

/** The removal confirmation, with the password or emailed code the API asks for. */
function RemoveBankAccountDialog({ accountId, open, onOpenChange }: RemoveBankAccountDialogProps) {
  const remove = useDeleteBankAccountMutation();
  const proof = usePayoutProof();

  // Cancel, Escape and the close button leave the proof empty for the next opening.
  const changeOpen = (next: boolean) => {
    if (!next && remove.isPending) return;
    if (!next) proof.reset();
    onOpenChange(next);
  };

  const onRemove = async () => {
    const accountProof = proof.value();
    if (!accountProof) return;
    try {
      await remove.mutateAsync({ id: accountId, proof: accountProof });
      proof.reset();
      onOpenChange(false);
      toast.success(t('orders.bank.toast_removed'));
    } catch (error) {
      if (isHandledGlobally(error) || proof.showError(error)) return;
      toast.error(dealErrorMessage(error));
    }
  };

  return (
    <ConfirmDialog
      open={open}
      onOpenChange={changeOpen}
      title={t('orders.bank.remove_confirm.title')}
      description={t('orders.bank.remove_confirm.description')}
      confirmLabel={t('orders.bank.remove_confirm.confirm')}
      cancelLabel={t('orders.bank.remove_confirm.keep')}
      tone="danger"
      busy={remove.isPending}
      onConfirm={() => void onRemove()}
    >
      <PayoutProofField state={proof} className="mt-5 text-start" />
    </ConfirmDialog>
  );
}

interface FormErrors {
  holder?: string;
  iban?: string;
  bankName?: string;
  form?: string;
}

function AddBankAccountForm({ isFirst }: { isFirst: boolean }) {
  const add = useAddBankAccountMutation();
  const formRef = useRef<HTMLFormElement>(null);
  const [holder, setHolder] = useState('');
  const [iban, setIban] = useState('');
  const [bankName, setBankName] = useState('');
  const [makeDefault, setMakeDefault] = useState(false);
  const [errors, setErrors] = useState<FormErrors>({});
  const proof = usePayoutProof();

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    const next: FormErrors = {};
    if (validateText(holder, { min: LIMITS.holderMin, max: LIMITS.holderMax, required: true })) next.holder = t('orders.bank.holder_error');
    if (!isValidIban(iban)) next.iban = t('orders.bank.iban_error');
    const bankError = validateText(bankName, { max: LIMITS.bankNameMax });
    if (bankError) next.bankName = bankError;
    // Checked with the other fields so every missing answer shows at once.
    const accountProof = proof.value();
    setErrors(next);
    if (Object.keys(next).length > 0 || !accountProof) {
      focusFirstInvalid(formRef.current);
      return;
    }

    try {
      await add.mutateAsync({
        holder_name: holder.trim(),
        iban: normalizeIban(iban),
        bank_name: bankName.trim() || null,
        is_default: isFirst || makeDefault,
        proof: accountProof,
      });
      toast.success(t('orders.bank.toast_added'));
      setHolder('');
      setIban('');
      setBankName('');
      setMakeDefault(false);
      proof.reset();
    } catch (error) {
      if (isHandledGlobally(error)) return;
      const fields = fieldErrors(error);
      const failed: FormErrors = { holder: fields.holder_name, iban: fields.iban, bankName: fields.bank_name };
      const proofRefused = proof.showError(error);
      if (!failed.holder && !failed.iban && !failed.bankName && !proofRefused) failed.form = dealErrorMessage(error);
      setErrors(failed);
      focusFirstInvalid(formRef.current);
    }
  };

  return (
    <CheckoutPanel title={t('orders.bank.add_title')} titleId="bank-add" layout="list">
      <form ref={formRef} onSubmit={submit} noValidate className="flex flex-col gap-4">
        <div className="[display:grid] grid-cols-1 gap-4 qb-tablet:grid-cols-2">
          <Field label={t('orders.bank.holder')} error={errors.holder} required>
            {(control) => (
              <Input
                {...control}
                autoComplete="name"
                placeholder={t('orders.bank.holder_placeholder')}
                value={holder}
                onChange={(event) => setHolder(event.target.value)}
              />
            )}
          </Field>
          <Field label={t('orders.bank.bank_name')} error={errors.bankName}>
            {(control) => (
              <Input
                {...control}
                autoComplete="organization"
                placeholder={t('orders.bank.bank_placeholder')}
                value={bankName}
                onChange={(event) => setBankName(event.target.value)}
              />
            )}
          </Field>
          <Field label={t('orders.bank.iban')} hint={t('orders.bank.iban_hint')} error={errors.iban} required className="qb-tablet:col-span-2">
            {(control) => (
              <Input
                {...control}
                dir="ltr"
                autoComplete="off"
                autoCapitalize="characters"
                spellCheck={false}
                maxLength={42}
                placeholder={t('orders.bank.iban_placeholder')}
                value={iban}
                onChange={(event) => setIban(event.target.value.toUpperCase())}
                onBlur={() => setIban((value) => formatIbanForDisplay(value))}
                className="font-medium tracking-wide"
              />
            )}
          </Field>
        </div>
        <PayoutProofField state={proof} className="max-w-md" />
        {!isFirst ? (
          <label className="flex items-center gap-3 text-qb-body text-qb-ink-body">
            <input
              type="checkbox"
              checked={makeDefault}
              onChange={(event) => setMakeDefault(event.target.checked)}
              className="size-5 accent-qb-brand"
            />
            {t('orders.bank.make_default')}
          </label>
        ) : null}
        <FormError>{errors.form}</FormError>
        <Button type="submit" className="h-11 self-start rounded-qb-sm" disabled={add.isPending} aria-busy={add.isPending}>
          {t('orders.bank.save')}
        </Button>
      </form>
    </CheckoutPanel>
  );
}
