'use client';

import { useEffect, useState, useSyncExternalStore } from 'react';

import { useLoadWhenIdle } from '@/components/design-system/use-load-when-idle';
import { attachToaster, onToastRequest, toastRequests } from '@/lib/toast';

type ToasterModule = typeof import('./sonner');

const loadToaster = () => import('./sonner');

/**
 * The shared Toaster (./sonner) without sonner in the page load: it loads
 * once the page is idle or with the first toast (lib/toast.ts), whichever
 * comes first, and then looks and behaves as before.
 */
export function LazyToaster() {
  const requests = useSyncExternalStore(onToastRequest, toastRequests, () => 0);
  const idle = useLoadWhenIdle(loadToaster);
  const [toaster, setToaster] = useState<ToasterModule | null>(null);

  useEffect(() => {
    if (toaster || (!idle && requests === 0)) return;
    let active = true;
    loadToaster().then(
      (module) => {
        if (active) setToaster(module);
      },
      // A chunk that failed to load is asked for again with the next toast.
      () => undefined,
    );
    return () => {
      active = false;
    };
  }, [toaster, idle, requests]);

  // A child's effects run first, so sonner's Toaster already listens when the waiting toasts go out.
  useEffect(() => {
    if (toaster) attachToaster(toaster.toast);
  }, [toaster]);

  return toaster ? <toaster.Toaster /> : null;
}
