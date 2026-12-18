import type { Metadata } from 'next';

import { AuthHeading } from '@/components/auth/AuthHeading';
import { LoginJourney } from '@/components/auth/LoginJourney';
import { getDemoAccounts } from '@/lib/features-server';
import { t } from '@/lib/i18n/messages';
import { resolveServerLocale } from '@/lib/i18n/server';

export async function generateMetadata(): Promise<Metadata> {
  await resolveServerLocale();

  return {
    title: t('auth.tabs.login', 'تسجيل الدخول'),
    description: t('auth.login.subtitle', 'سجّل دخولك إلى حساب QBazaar.'),
  };
}

export default async function LoginPage() {
  await resolveServerLocale();
  const demoAccounts = await getDemoAccounts();

  return (
    <LoginJourney
      demoAccounts={demoAccounts}
      welcome={
        <AuthHeading
          title={
            <>
              {t('auth.login.welcome_prefix')} <span className="text-qb-brand">{t('auth.login.welcome_brand')}</span>
            </>
          }
          subtitle={t('auth.login.tagline')}
        />
      }
    />
  );
}
