import { patchAccountLanguage } from '@/lib/api/account';
import { LOCALE_COOKIE, setClientLocale, type Locale } from '@/lib/i18n/locale';
import { getAccessToken } from '@/store/auth';

// Long enough for one request, short enough that a slow API never holds the switch.
const SAVE_BUDGET_MS = 1500;

/** Saves the language on the account of a signed-in member; every failure or delay is ignored. */
async function saveOnAccount(next: Locale): Promise<void> {
  if (!getAccessToken()) return;
  let timer: ReturnType<typeof setTimeout> | undefined;
  const budget = new Promise<void>((resolve) => {
    timer = setTimeout(resolve, SAVE_BUDGET_MS);
  });
  try {
    await Promise.race([patchAccountLanguage(next, SAVE_BUDGET_MS).catch(() => undefined), budget]);
  } finally {
    clearTimeout(timer);
  }
}

/**
 * Stores the language in the `NEXT_LOCALE` cookie and reloads, so the server
 * renders the page again in it (html lang/dir and the server-rendered text).
 * A signed-in member's account is updated first, so e-mails, SMS and push
 * notices follow; the reload happens whatever that does.
 */
export function switchLocale(next: Locale): void {
  document.cookie = `${LOCALE_COOKIE}=${next}; path=/; max-age=31536000; samesite=lax`;
  setClientLocale(next);
  void saveOnAccount(next)
    .catch(() => undefined)
    .then(() => window.location.reload());
}
