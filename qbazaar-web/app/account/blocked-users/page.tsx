'use client';

/**
 * FE-2.10 — Blocked users. No frame: built from the Following cards of
 * `users.html` (376:9268) with "Unblock" in place of "Following".
 *
 * Each card exposes an "Unblock" button calling `DELETE /users/{id}/block`.
 * On success the list is refetched so the card drops out.
 */
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { toast } from '@/lib/toast';

import { Button } from '@/components/design-system/Button';
import { showDesignToast } from '@/components/design-system/design-toast';
import { EmptyState } from '@/components/design-system/EmptyState';
import { focusRing } from '@/components/design-system/focus-ring';
import { Icon } from '@/components/design-system/Icon';
import { NamedAvatar } from '@/components/account/NamedAvatar';
import { PanelState } from '@/components/account/PanelState';
import { SettingsPanel } from '@/components/account/SettingsPanel';
import { LoaderCircleIcon, UserXIcon } from '@/components/design-system/icons';
import { intlLocale } from '@/lib/i18n/format';
import { getLocale } from '@/lib/i18n/locale';
import { t, translateMaybeKey } from '@/lib/i18n/messages';
import { cn, formatRelativeTime } from '@/lib/utils';
import { listBlockedUsers } from '@/lib/api/account';
import { unblockUser } from '@/lib/api/users';
import { refreshAfterBlockChange } from '@/lib/queries/block-refresh';
import { ApiClientError } from '@/lib/api/auth';
import type { BlockedUser } from '@/lib/api/types';

export default function BlockedUsersPage() {
  const queryClient = useQueryClient();
  const router = useRouter();
  const {
    data: blocked = [],
    isLoading,
    error,
  } = useQuery({
    queryKey: ['account', 'blocked-users'],
    queryFn: listBlockedUsers,
  });

  const mutation = useMutation({
    mutationFn: (userId: string) => unblockUser(userId),
    onSuccess: () => {
      showDesignToast(t('account.blocked_users.unblock_success'));
      refreshAfterBlockChange(queryClient, router);
    },
    onError: (err) => {
      if (err instanceof ApiClientError) {
        toast.error(
          translateMaybeKey(`account.errors.${err.code}`) ||
            translateMaybeKey(`auth.errors.${err.code}`) ||
            err.message,
        );
      } else {
        toast.error(t('auth.errors.unknown'));
      }
    },
  });

  return (
    <SettingsPanel title={t('account.blocked_users.title')} description={t('account.blocked_users.subtitle')}>
      {isLoading || error ? (
        <PanelState loading={isLoading} />
      ) : blocked.length === 0 ? (
        <EmptyState
          icon={<Icon icon={UserXIcon} size="lg" />}
          title={t('account.blocked_users.empty_title')}
          description={t('account.blocked_users.empty_body')}
          className="rounded-qb-2xl border border-qb-line shadow-qb-card"
        />
      ) : (
        <ul className="[display:grid] gap-4 qb-desktop:grid-cols-2">
          {blocked.map((user) => (
            <li key={user.id}>
              <BlockedUserCard
                user={user}
                pending={mutation.isPending && mutation.variables === user.id}
                disabled={mutation.isPending}
                onUnblock={() => mutation.mutate(user.id)}
              />
            </li>
          ))}
        </ul>
      )}
    </SettingsPanel>
  );
}

function BlockedUserCard({
  user,
  pending,
  disabled,
  onUnblock,
}: {
  user: BlockedUser;
  pending: boolean;
  disabled: boolean;
  onUnblock: () => void;
}) {
  return (
    <article className="flex h-full flex-col gap-5 rounded-qb-2xl border border-qb-line bg-qb-surface p-4 shadow-qb-card qb-tablet:gap-8 qb-tablet:p-6">
      <Link href={`/u/${user.id}`} className={cn('flex min-w-0 items-center gap-3.5 rounded-qb-md', focusRing)}>
        <NamedAvatar name={user.full_name} src={user.avatar_url} className="size-[42px] qb-tablet:size-[53px]" />
        <span className="min-w-0">
          <span className="block truncate text-qb-body font-semibold text-qb-ink qb-tablet:text-qb-h5">
            {user.full_name}
          </span>
          <span className="mt-1 block text-qb-micro text-qb-ink-subtle qb-tablet:text-qb-caption">
            {t('account.blocked_users.blocked_at', { when: formatRelativeTime(user.blocked_at, intlLocale(getLocale())) })}
          </span>
        </span>
      </Link>
      <Button variant="outline" fullWidth onClick={onUnblock} disabled={disabled} className="mt-auto h-11 qb-tablet:h-12">
        {pending ? (
          <>
            <LoaderCircleIcon className="animate-spin" aria-hidden="true" />
            {t('account.blocked_users.unblocking')}
          </>
        ) : (
          <>
            {t('account.blocked_users.unblock')}
            <span className="sr-only"> {user.full_name}</span>
          </>
        )}
      </Button>
    </article>
  );
}
