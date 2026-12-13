import { ApiClientError } from '@/lib/api/auth';

/** A 404 means the record does not exist for this viewer; asking again will not change that. */
export function retryUnlessNotFound(failureCount: number, error: unknown): boolean {
  if (error instanceof ApiClientError && error.status === 404) return false;
  return failureCount < 2;
}
