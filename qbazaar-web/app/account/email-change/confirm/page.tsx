'use client';

/**
 * Where the API sends a browser that opens the link of an email change
 * (`/account/email-change/confirm?email=…&signature=…`). The change needs the
 * signed-in session of the account, which the account layout provides (it
 * asks the visitor to sign in first), so the page repeats the call with it
 * and moves on to the result page.
 */
import { useEffect, useRef } from 'react';
import { useRouter } from 'next/navigation';

import { LoaderCircleIcon } from '@/components/design-system/icons';
import { confirmEmailChange } from '@/lib/api/account';
import { ApiClientError } from '@/lib/api/auth';
import { t } from '@/lib/i18n/messages';

const RESULT_PATH = '/account/email-change/result';

export default function EmailChangeConfirmPage() {
  const router = useRouter();
  const attempted = useRef(false);

  useEffect(() => {
    if (attempted.current) return;
    attempted.current = true;

    void confirmEmailChange(window.location.search).then(
      () => router.replace(`${RESULT_PATH}?status=success`),
      (err: unknown) => {
        // The result page knows the link and email-taken errors and shows any other as a stale link.
        const status = err instanceof ApiClientError ? err.code : 'ACCOUNT_002';
        router.replace(`${RESULT_PATH}?status=${encodeURIComponent(status)}`);
      },
    );
  }, [router]);

  return (
    <div className="flex min-h-[200px] items-center justify-center" role="status">
      <LoaderCircleIcon className="size-6 animate-spin text-qb-ink-subtle motion-reduce:animate-none" aria-hidden="true" />
      <span className="sr-only">{t('common.loading')}</span>
    </div>
  );
}
