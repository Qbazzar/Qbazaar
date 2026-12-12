import { redirect } from 'next/navigation';

import { pushTarget } from '@/lib/features';
import { getPaymentsEnabled } from '@/lib/features-server';
import { safeReturnTo } from '@/lib/navigation/safe-return-to';

/**
 * Where a delivered push notification lands. The service worker cannot know
 * whether payments are on, so it sends links into payment pages through here.
 */
export default async function PushLinkPage({ searchParams }: { searchParams: Promise<{ to?: string | string[] }> }) {
  const { to } = await searchParams;
  const target = safeReturnTo(Array.isArray(to) ? to[0] : to);
  redirect(pushTarget(target, await getPaymentsEnabled()));
}
