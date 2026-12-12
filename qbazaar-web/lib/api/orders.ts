/**
 * Orders and checkout (M1b, BE-14.35 to BE-14.37). An order is placed when the
 * seller accepts a purchase request or either side accepts an offer; the buyer
 * checks out, the seller confirms the cash handover, and the buyer of a
 * completed order rates the seller once. State changes carry an idempotency
 * key so a retried click never runs twice.
 */
import { api } from './client';
import type {
  Checkout,
  CheckoutAddressInput,
  CheckoutPayload,
  CursorPage,
  DealRole,
  Order,
  OrderHistoryEntry,
  OrderStatus,
  SavedAddress,
} from './commerce-types';
import { idempotent, query, unwrap, unwrapBody } from './request';
import type { CreateReviewRequest, SuccessEnvelope } from './types';

const ORDERS = '/api/v1/orders';

export interface ListOrdersParams {
  role: DealRole;
  status?: OrderStatus;
  cursor?: string | null;
}

export function listOrders({ role, status, cursor }: ListOrdersParams): Promise<CursorPage<Order>> {
  return unwrapBody(
    api.get<CursorPage<Order>>('/api/v1/account/orders', { params: query({ role, status, cursor }) }),
  );
}

export function getOrder(id: string): Promise<Order> {
  return unwrap(api.get<SuccessEnvelope<Order>>(`${ORDERS}/${encodeURIComponent(id)}`));
}

/** `GET /orders/{id}/history`: the stage changes of the request or offer and the order, oldest first; empty for old orders. */
export function getOrderHistory(id: string): Promise<OrderHistoryEntry[]> {
  return unwrap(api.get<SuccessEnvelope<OrderHistoryEntry[]>>(`${ORDERS}/${encodeURIComponent(id)}/history`));
}

export function getCheckout(orderId: string): Promise<Checkout> {
  return unwrap(api.get<SuccessEnvelope<Checkout>>(`${ORDERS}/${encodeURIComponent(orderId)}/checkout`));
}

/** `POST /account/addresses`: keeps a typed delivery address on the account (at most 10, `ADDRESS_002`). */
export function saveAddress(address: CheckoutAddressInput): Promise<SavedAddress> {
  return unwrap(api.post<SuccessEnvelope<SavedAddress>>('/api/v1/account/addresses', address));
}

export function submitCheckout(orderId: string, payload: CheckoutPayload, idempotencyKey: string): Promise<Order> {
  return unwrap(
    api.post<SuccessEnvelope<Order>>(
      `${ORDERS}/${encodeURIComponent(orderId)}/checkout`,
      payload,
      idempotent(idempotencyKey),
    ),
  );
}

export function confirmHandover(orderId: string, idempotencyKey: string): Promise<Order> {
  return unwrap(
    api.post<SuccessEnvelope<Order>>(
      `${ORDERS}/${encodeURIComponent(orderId)}/confirm-handover`,
      undefined,
      idempotent(idempotencyKey),
    ),
  );
}

/** The buyer of a completed order confirms they received the item (optional; the order is already completed). */
export function confirmReceipt(orderId: string, idempotencyKey: string): Promise<Order> {
  return unwrap(
    api.post<SuccessEnvelope<Order>>(
      `${ORDERS}/${encodeURIComponent(orderId)}/confirm-receipt`,
      undefined,
      idempotent(idempotencyKey),
    ),
  );
}

export function cancelOrder(orderId: string, reason: string | null, idempotencyKey: string): Promise<Order> {
  return unwrap(
    api.post<SuccessEnvelope<Order>>(
      `${ORDERS}/${encodeURIComponent(orderId)}/cancel`,
      { reason },
      idempotent(idempotencyKey),
    ),
  );
}

export function reportOrderProblem(orderId: string, reason: string, idempotencyKey: string): Promise<Order> {
  return unwrap(
    api.post<SuccessEnvelope<Order>>(
      `${ORDERS}/${encodeURIComponent(orderId)}/report-problem`,
      { reason },
      idempotent(idempotencyKey),
    ),
  );
}

/**
 * The buyer of a completed order rates its seller, once (BE-20.7). Answers
 * with the order, whose `review` is now filled and `can_review` false.
 */
export function createOrderReview(orderId: string, payload: CreateReviewRequest, idempotencyKey: string): Promise<Order> {
  return unwrap(
    api.post<SuccessEnvelope<Order>>(
      `${ORDERS}/${encodeURIComponent(orderId)}/reviews`,
      payload,
      idempotent(idempotencyKey),
    ),
  );
}
