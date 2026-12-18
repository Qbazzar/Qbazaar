import { Button } from '@/components/design-system/Button';
import { focusRing } from '@/components/design-system/focus-ring';
import type { DemoAccount } from '@/lib/auth/demo-accounts';
import { t } from '@/lib/i18n/messages';
import { cn } from '@/lib/utils';

interface DemoAccountsBoxProps {
  accounts: DemoAccount[];
  /** Fills the sign-in form; the visitor still presses the submit button. */
  onUse: (account: DemoAccount) => void;
}

/** Shared accounts for the client's testing, listed under the sign-in form. */
export function DemoAccountsBox({ accounts, onUse }: DemoAccountsBoxProps) {
  if (accounts.length === 0) return null;

  return (
    <section aria-labelledby="demo-accounts-title" className="mt-8 rounded-qb-md border border-qb-line bg-qb-surface p-4">
      <h2 id="demo-accounts-title" className="text-qb-body font-semibold text-qb-ink-title">
        {t('auth.login.demo.title')}
      </h2>
      <p className="mt-1 text-qb-caption text-qb-ink-muted">{t('auth.login.demo.hint')}</p>
      <ul className="mt-3 flex flex-col divide-y divide-qb-line">
        {accounts.map((account) => (
          <DemoAccountRow key={account.role} account={account} onUse={onUse} />
        ))}
      </ul>
    </section>
  );
}

function DemoAccountRow({ account, onUse }: { account: DemoAccount; onUse: (account: DemoAccount) => void }) {
  return (
    <li className="flex items-center justify-between gap-3 py-3">
      <div className="min-w-0">
        <p className="text-qb-body-sm font-medium text-qb-ink-title">{t(`auth.login.demo.roles.${account.role}`)}</p>
        <dl className="mt-1 text-qb-caption text-qb-ink-body">
          <div className="flex flex-wrap gap-x-2">
            <dt className="sr-only">{t('auth.login.demo.identifier')}</dt>
            <dd dir="ltr" className="break-all">{account.identifier}</dd>
          </div>
          <div className="flex flex-wrap gap-x-2">
            <dt className="sr-only">{t('auth.login.demo.password')}</dt>
            <dd dir="ltr" className="break-all">{account.password}</dd>
          </div>
        </dl>
      </div>
      {account.signIn === 'admin' && account.adminUrl ? (
        <a
          href={account.adminUrl}
          className={cn('shrink-0 text-qb-body-sm font-medium text-qb-brand hover:underline', focusRing)}
        >
          {t('auth.login.demo.admin_link')}
        </a>
      ) : (
        <Button type="button" variant="soft" size="sm" className="shrink-0" onClick={() => onUse(account)}>
          {t('auth.login.demo.use')}
        </Button>
      )}
    </li>
  );
}
