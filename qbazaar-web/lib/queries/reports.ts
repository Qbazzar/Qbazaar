/**
 * TanStack Query hook for the reports domain (Sprint 10).
 *
 * Submitting a report and reading back the caller's own reports. The mutation handles
 * the two soft-error codes (`REPORT_002` duplicate, `REPORT_001` self) by
 * surfacing localised toasts rather than letting them bubble as red errors.
 */
import {
  useMutation,
  useQuery,
  useQueryClient,
  type UseMutationResult,
  type UseQueryResult,
} from '@tanstack/react-query';
import { toast } from '@/lib/toast';
import { listMyReports, submitReport, type ListMyReportsParams } from '@/lib/api/reports';
import { useAuthStore } from '@/store/auth';
import { ApiClientError } from '@/lib/api/auth';
import { t } from '@/lib/i18n/messages';
import type { MakeReportRequest, PaginatedResponse, Report } from '@/lib/api/types';

export const reportKeys = {
  all: ['reports'] as const,
  list: (params: ListMyReportsParams) => [...reportKeys.all, 'list', params] as const,
};

export function useMyReportsQuery(
  params: ListMyReportsParams = {},
): UseQueryResult<PaginatedResponse<Report>, ApiClientError> {
  const isAuthenticated = useAuthStore((s) => Boolean(s.user && s.accessToken));
  return useQuery<PaginatedResponse<Report>, ApiClientError>({
    queryKey: reportKeys.list(params),
    queryFn: () => listMyReports(params),
    enabled: isAuthenticated,
    staleTime: 30_000,
    placeholderData: (prev) => prev,
  });
}

export function useSubmitReportMutation(): UseMutationResult<
  Report,
  ApiClientError,
  MakeReportRequest
> {
  const queryClient = useQueryClient();
  return useMutation<Report, ApiClientError, MakeReportRequest>({
    mutationFn: (payload) => submitReport(payload),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: reportKeys.all });
    },
    onError: (err) => {
      if (err.code === 'REPORT_002') {
        toast.warning(t('reports.errors.recent_duplicate', 'تم الإبلاغ مسبقاً'));
        return;
      }
      if (err.code === 'REPORT_001') {
        // Silent UX: the dialog closes and the action is a no-op, matching
        // the spec — but we still log so devs notice repeated misuse.
        toast.info(t('reports.errors.self', 'لا يمكنك الإبلاغ عن نفسك'));
        return;
      }
      if (err.code === 'REPORT_003') {
        toast.error(t('reports.errors.invalid_target', 'لا يمكن الإبلاغ عن هذا العنصر'));
        return;
      }
      toast.error(err.message || t('common.error', 'حدث خطأ، حاول مرة أخرى'));
    },
  });
}
