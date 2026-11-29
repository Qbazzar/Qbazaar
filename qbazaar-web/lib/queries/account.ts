/**
 * TanStack Query hooks for the signed-in account.
 *
 * The summary key is the one the account hub reads, so both share a cache entry;
 * the profile key is the one the settings panels read.
 */
import { useQuery, type UseQueryResult } from '@tanstack/react-query';

import type { ApiClientError } from '@/lib/api/auth';
import { getAccountProfile, getAccountSummary } from '@/lib/api/account';
import type { AccountProfile, AccountSummary } from '@/lib/api/types';

export const accountKeys = {
  summary: () => ['account', 'summary'] as const,
  profile: () => ['account', 'profile'] as const,
};

/** The account's counters (`GET /account/summary`): ads by status, unread messages... */
export function useAccountSummaryQuery(): UseQueryResult<AccountSummary, ApiClientError> {
  return useQuery({
    queryKey: accountKeys.summary(),
    queryFn: getAccountSummary,
  });
}

/** The signed-in user's own profile (`GET /account/profile`), with `has_password`. */
export function useAccountProfileQuery(): UseQueryResult<AccountProfile, ApiClientError> {
  return useQuery({
    queryKey: accountKeys.profile(),
    queryFn: getAccountProfile,
  });
}
