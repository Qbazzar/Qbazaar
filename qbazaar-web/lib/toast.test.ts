import { afterEach, describe, expect, it, vi } from 'vitest';

/** A stand-in for sonner's `toast`, recording what reaches it. */
function fakeSonner() {
  return Object.assign(vi.fn(), {
    success: vi.fn(),
    info: vi.fn(),
    warning: vi.fn(),
    error: vi.fn(),
    custom: vi.fn(),
    dismiss: vi.fn(),
  });
}

// Each test starts with the Toaster not loaded yet.
async function freshToast() {
  vi.resetModules();
  return import('./toast');
}

describe('toast', () => {
  afterEach(() => vi.restoreAllMocks());

  it('keeps the toasts asked for before the Toaster listens and shows them, in order, once it does', async () => {
    const { attachToaster, toast } = await freshToast();
    const sonner = fakeSonner();

    toast.success('Saved');
    toast.error('Failed', { id: 'save' });
    toast('Nothing to clean up');
    expect(sonner.success).not.toHaveBeenCalled();

    attachToaster(sonner as never);

    expect(sonner.success).toHaveBeenCalledWith('Saved');
    expect(sonner.error).toHaveBeenCalledWith('Failed', { id: 'save' });
    expect(sonner).toHaveBeenCalledWith('Nothing to clean up');
    const order = [sonner.success, sonner.error, sonner].map((call) => call.mock.invocationCallOrder[0]);
    expect(order).toEqual([...order].sort((a, b) => a - b));
  });

  it('sends a toast straight to sonner once the Toaster listens', async () => {
    const { attachToaster, toast } = await freshToast();
    const sonner = fakeSonner();
    attachToaster(sonner as never);

    toast.info('Copied');
    toast.dismiss('save');

    expect(sonner.info).toHaveBeenCalledWith('Copied');
    expect(sonner.dismiss).toHaveBeenCalledWith('save');
  });

  it('tells the toaster host each time a toast starts waiting, and no more once it listens', async () => {
    const { attachToaster, onToastRequest, toast, toastRequests } = await freshToast();
    const listener = vi.fn();
    const stop = onToastRequest(listener);

    toast.warning('Slow down');
    toast.warning('Slow down');
    expect(listener).toHaveBeenCalledTimes(2);
    expect(toastRequests()).toBe(2);

    attachToaster(fakeSonner() as never);
    toast.warning('Slow down');
    expect(listener).toHaveBeenCalledTimes(2);

    stop();
  });
});
