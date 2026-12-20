'use client';

import { useId, type ReactNode, type Ref } from 'react';

import { Input } from '@/components/design-system/Input';
import { t } from '@/lib/i18n/messages';
import { cn } from '@/lib/utils';

import { authInputClass } from './AuthFooter';

const SUPPORTED_DIAL = '+974';
const LOCAL_DIGITS = 8;

/** The 8 local digits of a pasted or stored number: "+974…", "00974…", "974…" or just the local part. */
export function localDigitsOf(value: string): string {
  const digits = value.replace(/\D/g, '').replace(/^00/, '');
  return (digits.startsWith('974') && digits.length > LOCAL_DIGITS ? digits.slice(3) : digits).slice(0, LOCAL_DIGITS);
}

/**
 * What the box shows for the value it holds. A stored "+974…" loses exactly its prefix, so
 * local digits that happen to begin with 974 are never read as a second country code.
 */
export function displayDigitsOf(value: string): string {
  if (value.startsWith(SUPPORTED_DIAL)) return value.slice(SUPPORTED_DIAL.length).replace(/\D/g, '').slice(0, LOCAL_DIGITS);
  return localDigitsOf(value);
}

/** Typing and deleting only ever edit the local digits; a pasted or auto-filled full number is reduced. */
function digitsFromTyping(raw: string): string {
  const digits = raw.replace(/\D/g, '');
  // 10+ digits can only be a whole number auto-filled without its plus, never one typed key by key.
  return /^\s*(\+|00)/.test(raw) || digits.length > LOCAL_DIGITS + 1 ? localDigitsOf(raw) : digits.slice(0, LOCAL_DIGITS);
}

/** A paste replaces the box only when it carries a full number; a plain fragment edits at the caret. */
function isWholeNumberPaste(text: string): boolean {
  return /^\s*(\+|00)/.test(text) || text.includes('+') || text.replace(/\D/g, '').length > LOCAL_DIGITS;
}

/** "+974 ••• ••45": the number on the code screen, all but its last two digits hidden. */
export function maskPhoneForCode(phone: string): string {
  const local = localDigitsOf(phone);
  return `${SUPPORTED_DIAL} ••• ••${local.slice(-2)}`;
}

/** Full E.164 value for the API, or '' while nothing is typed. */
export function toQatarPhone(localDigits: string): string {
  return localDigits ? `${SUPPORTED_DIAL}${localDigits}` : '';
}

export interface PhoneNumberFieldsProps {
  /** Full E.164 value, e.g. "+97455123456". */
  value: string;
  onChange: (next: string) => void;
  onBlur?: () => void;
  name?: string;
  error?: ReactNode;
  disabled?: boolean;
  inputRef?: Ref<HTMLInputElement>;
  /** Hides the "You will then receive a text message…" note. */
  hideNote?: boolean;
  /** The number's placeholder; enter-number.html's "5551 2345" by default. */
  placeholder?: string;
  className?: string;
}

/**
 * Qatar's flag at the 24 x 16 the prefix needs (maroon with the 9-point white band). A background image,
 * not an inline svg: the design's phone row carries no icon, so none must be counted there.
 */
const QATAR_FLAG_STYLE = {
  backgroundImage:
    "url(\"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='24' height='16' viewBox='0 0 24 16'%3E%3Crect width='24' height='16' fill='%238A1538'/%3E%3Cpath fill='%23fff' d='M0 0H7L10 .89 7 1.78 10 2.67 7 3.56 10 4.44 7 5.33 10 6.22 7 7.11 10 8 7 8.89 10 9.78 7 10.67 10 11.56 7 12.44 10 13.33 7 14.22 10 15.11 7 16H0Z'/%3E%3C/svg%3E\")",
  backgroundRepeat: 'no-repeat',
  backgroundPosition: '16px center',
  backgroundSize: '24px 16px',
} as const;

/**
 * "Phone number" field with the fixed Qatar prefix (flag and +974) in front of the
 * 8 local digits. Only Qatari numbers are accepted, so there is no country picker.
 */
export function PhoneNumberFields({
  value,
  onChange,
  onBlur,
  name,
  error,
  disabled,
  inputRef,
  hideNote,
  placeholder = t('auth.phone.number_placeholder'),
  className,
}: PhoneNumberFieldsProps) {
  const id = useId();
  const inputId = `${id}-number`;
  const errorId = `${id}-error`;
  const noteId = `${id}-note`;
  const prefixId = `${id}-prefix`;
  const describedBy = [prefixId, error ? errorId : null, hideNote ? null : noteId].filter(Boolean).join(' ') || undefined;

  return (
    <div className={cn('font-qb', className)}>
      <div className="flex flex-col gap-[18px] qb-tablet:flex-row qb-tablet:gap-3.5">
        <div className="flex flex-col gap-2 qb-tablet:w-[190px] qb-tablet:shrink-0">
          <label htmlFor={prefixId} className="text-qb-body text-qb-ink-body">
            {t('auth.phone.country_label')}
          </label>
          <output
            id={prefixId}
            data-testid="phone-prefix"
            dir="ltr"
            aria-live="off"
            style={QATAR_FLAG_STYLE}
            className="flex h-[52px] w-full items-center rounded-qb-md border border-qb-field-border bg-qb-surface pl-[48px] pr-4 font-qb text-qb-body text-qb-ink"
          >
            {SUPPORTED_DIAL}
          </output>
        </div>
        <div className="flex min-w-0 flex-1 flex-col gap-2">
          <label htmlFor={inputId} className="text-qb-body text-qb-ink-body">
            {t('auth.phone.number_label')}
          </label>
          <Input
            ref={inputRef}
            id={inputId}
            name={name}
            type="tel"
            inputMode="numeric"
            autoComplete="tel-national"
            dir="ltr"
            value={displayDigitsOf(value)}
            onChange={(event) => onChange(toQatarPhone(digitsFromTyping(event.target.value)))}
            onPaste={(event) => {
              const text = event.clipboardData.getData('text');
              if (!isWholeNumberPaste(text)) return;
              event.preventDefault();
              onChange(toQatarPhone(localDigitsOf(text)));
            }}
            onBlur={onBlur}
            placeholder={placeholder}
            aria-invalid={error ? true : undefined}
            aria-describedby={describedBy}
            required
            disabled={disabled}
            className={cn(authInputClass, 'rtl:text-right')}
          />
        </div>
      </div>
      {error ? (
        <p id={errorId} role="alert" className="mt-2 text-qb-caption text-qb-danger">
          {error}
        </p>
      ) : null}
      {hideNote ? null : (
        <p id={noteId} className="mt-3.5 text-qb-micro leading-[1.6] text-qb-auth-note">
          {t('auth.phone.note')}
        </p>
      )}
    </div>
  );
}
