/**
 * Typed client for the reports domain (Sprint 10).
 *
 * The reports endpoint accepts a polymorphic target (ad/user/conversation/
 * message) plus a category enum. The backend rate-limits duplicate reports
 * per target/category which surfaces as the `REPORT_002` code
 * the UI maps to a friendly toast.
 */
import { isAxiosError } from './is-axios-error';
import { api } from './client';
import { ApiClientError } from './auth';
import type {
  ErrorEnvelope,
  MakeReportRequest,
  PaginatedResponse,
  Report,
  SuccessEnvelope,
} from './types';

const REPORTS_BASE = '/api/v1/reports';
const ACCOUNT_REPORTS_BASE = '/api/v1/account/reports';

function toApiClientError(err: unknown): ApiClientError {
  if (isAxiosError<ErrorEnvelope>(err) && err.response?.data?.error) {
    const e = err.response.data.error;
    return new ApiClientError({
      status: err.response.status,
      code: e.code,
      messageKey: e.message_key,
      message: e.message,
      details: e.details,
      requestId: e.request_id,
    });
  }
  if (err instanceof Error) {
    return new ApiClientError({
      status: 0,
      code: 'NETWORK_ERROR',
      messageKey: 'errors.network',
      message: err.message,
    });
  }
  return new ApiClientError({
    status: 0,
    code: 'UNKNOWN_ERROR',
    messageKey: 'errors.unknown',
    message: 'Unknown error',
  });
}

export async function submitReport(
  payload: MakeReportRequest,
): Promise<Report> {
  try {
    const { data } = await api.post<SuccessEnvelope<Report>>(
      REPORTS_BASE,
      payload,
    );
    return data.data;
  } catch (err) {
    throw toApiClientError(err);
  }
}

export interface ListMyReportsParams {
  /** The API pages at a fixed 20 and ignores any page size. */
  page?: number;
}

export async function listMyReports(
  params: ListMyReportsParams = {},
): Promise<PaginatedResponse<Report>> {
  try {
    const { data } = await api.get<PaginatedResponse<Report>>(
      ACCOUNT_REPORTS_BASE,
      { params },
    );
    return data;
  } catch (err) {
    throw toApiClientError(err);
  }
}

export async function getMyReport(id: string): Promise<Report> {
  try {
    const { data } = await api.get<SuccessEnvelope<Report>>(
      `${ACCOUNT_REPORTS_BASE}/${encodeURIComponent(id)}`,
    );
    return data.data;
  } catch (err) {
    throw toApiClientError(err);
  }
}
