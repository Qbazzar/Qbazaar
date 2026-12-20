import type { ReactNode } from 'react';

import { Button } from '@/components/design-system/Button';
import { AlertCircleIcon } from '@/components/design-system/icons';
import { StateIcon, StatePanel } from '@/components/design-system/StatePanel';
import { t } from '@/lib/i18n/messages';

interface RetryPanelProps {
  onRetry: () => void;
  /** A retry is in flight: the button ignores presses but keeps keyboard focus. */
  retrying?: boolean;
  /** Shown next to the retry button. */
  secondaryAction?: ReactNode;
  /** Short error digest, shown as a reference code; never the error message. */
  reference?: string;
}

/** Failed load with a retry, in the panel of the "Search Not Found" screens (655:55973). */
export function RetryPanel({ onRetry, retrying = false, secondaryAction, reference }: RetryPanelProps) {
  return (
    <StatePanel
      icon={<StateIcon icon={AlertCircleIcon} tone="muted" />}
      title={t('errors.generic_heading')}
      description={
        <>
          {t('errors.generic_body')}
          {reference ? (
            <span dir="auto" className="mt-3 block text-qb-body-sm text-qb-ink-disabled">
              {t('errors.reference', { code: reference })}
            </span>
          ) : null}
        </>
      }
      action={
        <div className="flex flex-wrap justify-center gap-3">
          {/* aria-disabled rather than disabled: a disabled button drops the keyboard focus it holds. */}
          <Button size="sm" aria-disabled={retrying || undefined} onClick={retrying ? undefined : onRetry}>
            {t('errors.retry')}
          </Button>
          {secondaryAction}
        </div>
      }
    />
  );
}
