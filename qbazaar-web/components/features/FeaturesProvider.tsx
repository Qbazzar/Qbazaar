'use client';

import { createContext, use, type ReactNode } from 'react';

// Hidden until the server says otherwise, so nothing payment-related flashes while loading.
const PaymentsContext = createContext(false);

/** Hands the server's answer on the payments switch to every client component below. */
export function FeaturesProvider({ payments, children }: { payments: boolean; children: ReactNode }) {
  return <PaymentsContext value={payments}>{children}</PaymentsContext>;
}

export function usePaymentsEnabled(): boolean {
  return use(PaymentsContext);
}
