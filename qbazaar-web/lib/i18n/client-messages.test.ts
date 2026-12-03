import { beforeEach, describe, expect, it, vi } from 'vitest';

// Fresh modules: the test setup registers both dictionaries in the shared ones.
beforeEach(() => {
  vi.resetModules();
});

describe('locale dictionaries in a browser', () => {
  it('answers with the fallback until the locale is registered', async () => {
    const { hasMessages, registerMessages, t } = await import('./messages');
    const { setClientLocale } = await import('./locale');
    setClientLocale('en');

    expect(hasMessages('en')).toBe(false);
    expect(t('common.loading', 'Please wait')).toBe('Please wait');

    registerMessages('en', { common: { loading: 'Loading…' } });
    expect(t('common.loading')).toBe('Loading…');
  });

  it('loads only the requested locale, once', async () => {
    const { hasMessages, t } = await import('./messages');
    const { setClientLocale } = await import('./locale');
    const { loadMessages } = await import('./client-messages');
    setClientLocale('en');

    const first = loadMessages('en');
    expect(loadMessages('en')).toBe(first);
    await first;

    expect(hasMessages('en')).toBe(true);
    expect(hasMessages('ar')).toBe(false);
    expect(t('common.loading')).toBe('Loading…');
  });
});
