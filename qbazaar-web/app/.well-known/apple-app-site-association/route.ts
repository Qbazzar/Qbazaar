import { associationResponse, buildAppleAppSiteAssociation } from '@/lib/app-links';

// Read the env on every request: a build must not freeze a 404 or stale IDs.
export const dynamic = 'force-dynamic';

export function GET(): Response {
  return associationResponse(buildAppleAppSiteAssociation());
}
