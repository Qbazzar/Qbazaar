import { associationResponse, buildAssetLinks } from '@/lib/app-links';

export const dynamic = 'force-dynamic';

export function GET(): Response {
  return associationResponse(buildAssetLinks());
}
