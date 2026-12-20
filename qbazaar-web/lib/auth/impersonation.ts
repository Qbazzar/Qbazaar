export const IMPERSONATION_KEY = 'qb_impersonating';

/** True while staff are signed in as a member; blocked storage counts as not impersonating. */
export function isImpersonating(): boolean {
  try {
    return sessionStorage.getItem(IMPERSONATION_KEY) !== null;
  } catch {
    return false;
  }
}

/** Marks the browser as signed in on loan; blocked storage is ignored. */
export function markImpersonating(name: string): void {
  try {
    sessionStorage.setItem(IMPERSONATION_KEY, name || '1');
  } catch {
    // banner only, nothing depends on it
  }
}

export function clearImpersonating(): void {
  try {
    sessionStorage.removeItem(IMPERSONATION_KEY);
  } catch {
    // nothing to clear
  }
}
