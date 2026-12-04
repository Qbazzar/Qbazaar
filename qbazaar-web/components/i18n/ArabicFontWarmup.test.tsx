import { render } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { ArabicFontWarmup } from './ArabicFontWarmup';

const overridden = new Map<PropertyKey, PropertyDescriptor | undefined>();

/** Gives `document` its own value for a property until the test ends. */
function overrideDocument(key: 'fonts' | 'readyState', value: unknown) {
  if (!overridden.has(key)) overridden.set(key, Object.getOwnPropertyDescriptor(document, key));
  Object.defineProperty(document, key, { configurable: true, get: () => value });
}

describe('ArabicFontWarmup', () => {
  afterEach(() => {
    for (const [key, descriptor] of overridden) {
      if (descriptor) Object.defineProperty(document, key, descriptor);
      else delete (document as unknown as Record<PropertyKey, unknown>)[key];
    }
    overridden.clear();
    vi.unstubAllGlobals();
  });

  it('fetches Noto Kufi Arabic once the loaded page is idle', () => {
    const load = vi.fn((_font: string, _text?: string) => Promise.resolve([]));
    overrideDocument('fonts', { load });
    overrideDocument('readyState', 'complete');
    let idle: IdleRequestCallback | undefined;
    vi.stubGlobal(
      'requestIdleCallback',
      vi.fn((callback: IdleRequestCallback) => {
        idle = callback;
        return 1;
      }),
    );
    vi.stubGlobal('cancelIdleCallback', vi.fn());

    render(<ArabicFontWarmup />);
    expect(load).not.toHaveBeenCalled();

    idle?.({ didTimeout: false, timeRemaining: () => 50 });
    expect(load).toHaveBeenCalledWith('1em notoKufiArabic', 'العربية');
  });

  it('waits for the page to load first', () => {
    overrideDocument('readyState', 'loading');
    const idle = vi.fn(() => 1);
    vi.stubGlobal('requestIdleCallback', idle);
    vi.stubGlobal('cancelIdleCallback', vi.fn());

    const { unmount } = render(<ArabicFontWarmup />);
    expect(idle).not.toHaveBeenCalled();

    window.dispatchEvent(new Event('load'));
    expect(idle).toHaveBeenCalledTimes(1);
    unmount();
  });
});
