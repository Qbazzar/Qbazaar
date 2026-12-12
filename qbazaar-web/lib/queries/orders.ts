/**
 * TanStack Query hooks for orders and checkout. Lists are cursor-paginated
 * infinite queries; every state change invalidates the order, the lists and
 * the chat transcripts (the purchase-request card follows the order).
 */
import {
  useInfiniteQuery,
  useMutation,
  useQuery,
  useQueryClient,
  type QueryClient,
} from '@tanstack/react-query';

import type { ApiClientError } from '@/lib/api/auth';
import type {
  Checkout,
  CheckoutAddressInput,
  CheckoutPayload,
  DealRole,
  Order,
  OrderHistoryEntry,
  OrderStatus,
  SavedAddress,
} from '@/lib/api/commerce-types';
import type { CreateReviewRequest } from '@/lib/api/types';
import {
  cancelOrder,
  confirmHandover,
  confirmReceipt,
  createOrderReview,
  getCheckout,
  getOrder,
  getOrderHistory,
  listOrders,
  reportOrderProblem,
  saveAddress,
  submitCheckout,
} from '@/lib/api/orders';
import { useIsAuthenticated } from '@/hooks/useIsAuthenticated';

import { messagingKeys } from './messaging';
import { userKeys } from './users';
import { walletKeys } from './wallet';

const SECOND = 1000;

export const orderKeys = {
  all: ['orders'] as const,
  lists: () => [...orderKeys.all, 'list'] as const,
  list: (role: DealRole, status?: OrderStatus) => [...orderKeys.lists(), role, status ?? 'all'] as const,
  detail: (id: string) => [...orderKeys.all, 'detail', id] as const,
  history: (id: string) => [...orderKeys.all, 'history', id] as const,
  checkout: (id: string) => [...orderKeys.all, 'checkout', id] as const,
};

export function useOrdersQuery(role: DealRole, status?: OrderStatus, options: { enabled?: boolean } = {}) {
  const signedIn = useIsAuthenticated();
  return useInfiniteQuery({
    queryKey: orderKeys.list(role, status),
    queryFn: ({ pageParam }) => listOrders({ role, status, cursor: pageParam }),
    initialPageParam: null as string | null,
    getNextPageParam: (last) => (last.meta.has_more ? last.meta.next_cursor : undefined),
    enabled: signedIn && (options.enabled ?? true),
    staleTime: 15 * SECOND,
  });
}

export function useOrderQuery(id: string) {
  const enabled = useIsAuthenticated();
  return useQuery<Order, ApiClientError>({
    queryKey: orderKeys.detail(id),
    queryFn: () => getOrder(id),
    enabled: enabled && Boolean(id),
    staleTime: 10 * SECOND,
  });
}

/** The stage history of the order's deal; empty for old orders, and a failure just leaves the timeline as it was. */
export function useOrderHistoryQuery(id: string) {
  const enabled = useIsAuthenticated();
  return useQuery<OrderHistoryEntry[], ApiClientError>({
    queryKey: orderKeys.history(id),
    queryFn: () => getOrderHistory(id),
    enabled: enabled && Boolean(id),
    staleTime: 30 * SECOND,
    retry: false,
  });
}

export function useCheckoutQuery(orderId: string) {
  const enabled = useIsAuthenticated();
  return useQuery<Checkout, ApiClientError>({
    queryKey: orderKeys.checkout(orderId),
    queryFn: () => getCheckout(orderId),
    enabled: enabled && Boolean(orderId),
    staleTime: 10 * SECOND,
    retry: false,
  });
}

function settleOrder(qc: QueryClient, order: Order): void {
  qc.setQueryData(orderKeys.detail(order.id), order);
  qc.invalidateQueries({ queryKey: orderKeys.lists() });
  qc.invalidateQueries({ queryKey: orderKeys.history(order.id) });
  qc.invalidateQueries({ queryKey: orderKeys.checkout(order.id) });
  qc.invalidateQueries({ queryKey: [...messagingKeys.all, 'messages'] });
}

interface WithKey {
  idempotencyKey: string;
}

export function useSubmitCheckoutMutation(orderId: string) {
  const qc = useQueryClient();
  return useMutation<Order, ApiClientError, WithKey & { payload: CheckoutPayload }>({
    mutationFn: ({ payload, idempotencyKey }) => submitCheckout(orderId, payload, idempotencyKey),
    onSuccess: (order) => settleOrder(qc, order),
  });
}

/** Saves a typed delivery address to the account and adds it to this checkout's saved addresses at once. */
export function useSaveAddressMutation(orderId: string) {
  const qc = useQueryClient();
  return useMutation<SavedAddress, ApiClientError, CheckoutAddressInput>({
    mutationFn: (address) => saveAddress(address),
    onSuccess: (address) => {
      qc.setQueryData<Checkout>(orderKeys.checkout(orderId), (checkout) =>
        checkout ? { ...checkout, saved_addresses: [...checkout.saved_addresses, address] } : checkout,
      );
    },
  });
}

export function useConfirmHandoverMutation(orderId: string) {
  const qc = useQueryClient();
  return useMutation<Order, ApiClientError, WithKey>({
    mutationFn: ({ idempotencyKey }) => confirmHandover(orderId, idempotencyKey),
    onSuccess: (order) => {
      settleOrder(qc, order);
      qc.invalidateQueries({ queryKey: walletKeys.all });
    },
  });
}

export function useConfirmReceiptMutation(orderId: string) {
  const qc = useQueryClient();
  return useMutation<Order, ApiClientError, WithKey>({
    mutationFn: ({ idempotencyKey }) => confirmReceipt(orderId, idempotencyKey),
    onSuccess: (order) => settleOrder(qc, order),
  });
}

export function useCancelOrderMutation(orderId: string) {
  const qc = useQueryClient();
  return useMutation<Order, ApiClientError, WithKey & { reason: string | null }>({
    mutationFn: ({ reason, idempotencyKey }) => cancelOrder(orderId, reason, idempotencyKey),
    onSuccess: (order) => settleOrder(qc, order),
  });
}

export function useReportProblemMutation(orderId: string) {
  const qc = useQueryClient();
  return useMutation<Order, ApiClientError, WithKey & { reason: string }>({
    mutationFn: ({ reason, idempotencyKey }) => reportOrderProblem(orderId, reason, idempotencyKey),
    onSuccess: (order) => settleOrder(qc, order),
  });
}

/**
 * The buyer rates the seller of a completed order. The answer is the order
 * with its review, so the page updates without a refetch; the seller's
 * profile, rating and reviews list (all under `userKeys.detail`, which
 * covers `userKeys.reviews`) refetch.
 */
export function useCreateReviewMutation(orderId: string, sellerId: string | null) {
  const qc = useQueryClient();
  return useMutation<Order, ApiClientError, WithKey & { payload: CreateReviewRequest }>({
    mutationFn: ({ payload, idempotencyKey }) => createOrderReview(orderId, payload, idempotencyKey),
    onSuccess: (order) => {
      settleOrder(qc, order);
      if (sellerId) qc.invalidateQueries({ queryKey: userKeys.detail(sellerId) });
    },
    // A refusal (already reviewed, no longer completed) means the cached order is stale.
    onError: (error) => {
      if (error.code.startsWith('REVIEW_')) qc.invalidateQueries({ queryKey: orderKeys.detail(orderId) });
    },
  });
}
