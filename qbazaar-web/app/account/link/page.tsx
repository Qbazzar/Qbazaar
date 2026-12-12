import { redirect } from 'next/navigation';

import { pushTarget, safeLocalPath } from '@/lib/features';
import { getPaymentsEnabled } from '@/lib/features-server';

/**
 * Where a delivered push notification lands. The service worker cannot know
 * whether payments are on, so it sends links into payment pages through here.
 */
export default async function PushLinkPage({ searchParams }: { searchParams: Promise<{ to?: string | string[] }> }) {
  const { to } = await searchParams;
  const target = safeLocalPath(Array.isArray(to) ? to[0] : to);
  redirect(pushTarget(target, await getPaymentsEnabled()));
}
