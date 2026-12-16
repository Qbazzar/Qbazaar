export const IMPERSONATION_KEY = 'qb_impersonating';

/** True while staff are signed in as a member; blocked storage counts as not impersonating. */
export function isImpersonating(): boolean {
  try {
    return sessionStorage.getItem(IMPERSONATION_KEY) !== null;
  } catch {
    return false;
  }
}
