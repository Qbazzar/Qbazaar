import fs from 'node:fs';

/**
 * Where the run points. Everything must be the throwaway stack of the runner: the web build, the API, the
 * database. The guard fails closed, so a wrong variable stops the run before a single page opens.
 */
const LOCAL_HOSTS = new Set(['localhost', '127.0.0.1', '[::1]']);
const PRODUCTION_HOST = /(^|\.)qbazaar\.qa$/i;

export const WEB_URL = process.env.ACCEPTANCE_WEB_URL ?? 'http://localhost:3000';
export const API_URL = process.env.ACCEPTANCE_API_URL ?? 'http://localhost:8000';
export const API_LOG = process.env.ACCEPTANCE_API_LOG ?? '';
export const EVIDENCE_DIR = process.env.ACCEPTANCE_EVIDENCE_DIR ?? 'evidence';

export function isLocalUrl(value: string): boolean {
  try {
    return LOCAL_HOSTS.has(new URL(value).hostname);
  } catch {
    return false;
  }
}

export function isProductionUrl(value: string): boolean {
  try {
    return PRODUCTION_HOST.test(new URL(value).hostname);
  } catch {
    return false;
  }
}

/** Throws unless every origin the run uses is the local stack. */
export function assertThrowawayStack(): void {
  const problems: string[] = [];

  for (const [name, value] of [['ACCEPTANCE_WEB_URL', WEB_URL], ['ACCEPTANCE_API_URL', API_URL]] as const) {
    if (isProductionUrl(value) || !isLocalUrl(value)) problems.push(`${name} is not a local address`);
  }

  if (process.env.ACCEPTANCE_THROWAWAY_STACK !== 'yes') problems.push('ACCEPTANCE_THROWAWAY_STACK is not "yes"');
  if (!API_LOG || !fs.existsSync(API_LOG)) problems.push('ACCEPTANCE_API_LOG does not name the log of the local API');

  if (problems.length > 0) {
    throw new Error(`Refusing to run, this is not the throwaway stack: ${problems.join('; ')}`);
  }
}
