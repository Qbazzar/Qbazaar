/**
 * The site's toasts, with sonner kept out of the scripts that run before the
 * first paint: every page can show a toast, but hardly any does before the
 * visitor acts. LazyToaster (components/ui/lazy-toaster.tsx) loads the
 * Toaster once the page is idle or with the first toast, whichever comes
 * first. A toast asked for before then waits here and shows as soon as the
 * Toaster is on screen; from then on each call goes straight to sonner.
 */
import type { toast as sonnerToast } from 'sonner';

type SonnerToast = typeof sonnerToast;
type ToastCall = (sonner: SonnerToast) => void;

let sonner: SonnerToast | null = null;
const waiting: ToastCall[] = [];
const listeners = new Set<() => void>();
let requests = 0;

function show(call: ToastCall): void {
  // Toasts answer what the visitor does in the browser; a server render has no one to show them to.
  if (typeof window === 'undefined') return;
  if (sonner) {
    call(sonner);
    return;
  }
  waiting.push(call);
  requests += 1;
  listeners.forEach((listener) => listener());
}

/** sonner's `toast` with the same arguments. It returns nothing: no caller keeps a toast's id. */
export const toast = Object.assign((...args: Parameters<SonnerToast>) => show((api) => api(...args)), {
  success: (...args: Parameters<SonnerToast['success']>) => show((api) => api.success(...args)),
  info: (...args: Parameters<SonnerToast['info']>) => show((api) => api.info(...args)),
  warning: (...args: Parameters<SonnerToast['warning']>) => show((api) => api.warning(...args)),
  error: (...args: Parameters<SonnerToast['error']>) => show((api) => api.error(...args)),
  custom: (...args: Parameters<SonnerToast['custom']>) => show((api) => api.custom(...args)),
  dismiss: (...args: Parameters<SonnerToast['dismiss']>) => show((api) => api.dismiss(...args)),
});

/** How many toasts have waited for the Toaster so far; LazyToaster loads it when this moves. */
export function toastRequests(): number {
  return requests;
}

/** Tells `listener` each time a toast starts waiting for the Toaster. */
export function onToastRequest(listener: () => void): () => void {
  listeners.add(listener);
  return () => {
    listeners.delete(listener);
  };
}

/** For LazyToaster, once sonner's Toaster listens: shows the waiting toasts, in order, and sends the next ones straight on. */
export function attachToaster(api: SonnerToast): void {
  sonner = api;
  waiting.splice(0).forEach((call) => call(api));
}
