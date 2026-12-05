'use client';

import { useEffect, useRef, useState, type ReactNode } from 'react';
import Link from 'next/link';
import { useRouter, useSearchParams } from 'next/navigation';
import { toast } from '@/lib/toast';

import { Button, buttonVariants } from '@/components/design-system/Button';
import { showDesignToast } from '@/components/design-system/design-toast';
import { LoaderCircleIcon } from '@/components/design-system/icons';
import { cn } from '@/lib/utils';
import { t, translateMaybeKey } from '@/lib/i18n/messages';
import {
  ApiClientError,
  sendEmailVerification,
  verifyEmail,
} from '@/lib/api/auth';
import { loginHref } from '@/lib/auth/phone-gate';
import { currentLocationPath, safeReturnTo } from '@/lib/navigation/safe-return-to';
import { useAuthStore } from '@/store/auth';
import { authButtonClass, authSubmitClass } from './AuthFooter';
import { AuthHeading } from './AuthHeading';

type Status = 'checking' | 'success' | 'expired' | 'missing';

/**
 * Landing page for the Laravel "signed URL" email-verification link.
 *
 * The mail contains a link of the form
 *   /verify-email?id=…&hash=…&signature=…&expires=…
 *
 * We forward the path params + query untouched so the backend can re-validate
 * the cryptographic signature. The component just renders the outcome.
 */
export function VerifyEmailLanding() {
  const router = useRouter();
  const search = useSearchParams();
  const id = (search.get('id') ?? '').trim();
  const hash = (search.get('hash') ?? '').trim();
  const signature = search.get('signature') ?? undefined;
  const expires = search.get('expires') ?? undefined;
  const continueParam = safeReturnTo(search.get('continue'));
  const isHydrated = useAuthStore((s) => s.isHydrated);
  const signedIn = useAuthStore((s) => Boolean(s.accessToken));

  const [status, setStatus] = useState<Status>(() =>
    id && hash ? 'checking' : 'missing',
  );
  const [resending, setResending] = useState(false);
  const attempted = useRef(false);

  useEffect(() => {
    if (status !== 'checking' || attempted.current || !isHydrated) return;
    attempted.current = true;
    // The API verifies the address only for a session of the same account,
    // so a signed-out visitor signs in first and comes back to this link.
    if (!signedIn) {
      router.replace(loginHref(currentLocationPath()));
      return;
    }
    (async () => {
      try {
        await verifyEmail(id, hash, { signature, expires });
        setStatus('success');
      } catch (err) {
        if (err instanceof ApiClientError && err.status === 410) {
          setStatus('expired');
          return;
        }
        // Any other error — surface a toast but still show the expired card so
        // the user has a clear next step (request a fresh link).
        const message =
          err instanceof ApiClientError
            ? translateMaybeKey(`auth.errors.${err.code}`) || err.message
            : t('auth.errors.unknown');
        toast.error(message);
        setStatus('expired');
      }
    })();
  }, [expires, hash, id, isHydrated, router, signature, signedIn, status]);

  const resend = async () => {
    setResending(true);
    try {
      await sendEmailVerification();
      showDesignToast(t('auth.verify_email.resend_success'));
    } catch (err) {
      const fallback =
        err instanceof ApiClientError
          ? translateMaybeKey(`auth.errors.${err.code}`) || err.message
          : t('auth.verify_email.resend_failed');
      toast.error(fallback);
    } finally {
      setResending(false);
    }
  };

  if (status === 'checking') {
    return (
      <ResultCard
        title={t('auth.verify_email.checking_title')}
        body={t('auth.verify_email.checking_body')}
      />
    );
  }

  if (status === 'success') {
    return (
      <ResultCard
        title={t('auth.verify_email.success_title')}
        body={t('auth.verify_email.success_body')}
      >
        <Button fullWidth onClick={() => router.replace(continueParam)} className={authSubmitClass}>
          {t('auth.verify_email.continue')}
        </Button>
      </ResultCard>
    );
  }

  if (status === 'expired') {
    return (
      <ResultCard
        title={t('auth.verify_email.expired_title')}
        body={t('auth.verify_email.expired_body')}
      >
        <Button fullWidth onClick={resend} disabled={resending} className={authSubmitClass}>
          {resending ? (
            <>
              <LoaderCircleIcon className="animate-spin" aria-hidden="true" />
              {t('common.loading')}
            </>
          ) : (
            t('auth.verify_email.resend')
          )}
        </Button>
        <Link href="/login" className={cn(buttonVariants({ variant: 'outline', fullWidth: true }), authButtonClass)}>
          {t('auth.verify_otp.back_to_login')}
        </Link>
      </ResultCard>
    );
  }

  // status === 'missing'
  return (
    <ResultCard
      title={t('auth.verify_email.missing_params_title')}
      body={t('auth.verify_email.missing_params_body')}
    >
      <Link href="/login" className={cn(buttonVariants({ fullWidth: true }), authSubmitClass)}>
        {t('auth.verify_otp.back_to_login')}
      </Link>
    </ResultCard>
  );
}

/** Result card of the email link: the `.qb-card center` layout of signup-verify.html with the next step under the copy. */
function ResultCard({
  title,
  body,
  children,
}: {
  title: string;
  body: string;
  children?: ReactNode;
}) {
  return (
    <div role="status" className="text-center">
      <AuthHeading title={title} subtitle={body} />
      {children ? <div className="mx-auto mt-[34px] flex w-full max-w-[420px] flex-col gap-3">{children}</div> : null}
    </div>
  );
}
