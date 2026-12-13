import type { Metadata } from 'next';

import { sellerDisplayName } from '@/components/users/SellerBadges';
import type { PublicUserProfile } from '@/lib/api/types';
import { pageMetadata } from '@/lib/page-metadata';
import { rejectMissing } from '@/lib/missing-record';
import { fetchApiRecord, type ApiRecord } from '@/lib/seo';
import { t } from '@/lib/i18n/messages';
import { resolveServerLocale } from '@/lib/i18n/server';
import { SellerProfileClient } from './SellerProfileClient';

interface PageProps {
  params: Promise<{ id: string }>;
}

/** Cached for five minutes; the metadata and the page read the same entry. */
function fetchProfile(id: string): Promise<ApiRecord<PublicUserProfile>> {
  return fetchApiRecord<PublicUserProfile>(`/api/v1/users/${encodeURIComponent(id)}/public-profile`, 'USER_001', 300);
}

export async function generateMetadata({ params }: PageProps): Promise<Metadata> {
  const { id } = await params;
  const [record] = await Promise.all([fetchProfile(id), resolveServerLocale()]);
  const keepOutOfSearch = await rejectMissing(record);
  const profile = record.data;
  if (!profile) return { title: t('users.profile.not_found_title'), ...(keepOutOfSearch ? { robots: { index: false } } : {}) };

  const name = sellerDisplayName(profile);
  const about = profile.business_profile?.about?.replace(/\s+/g, ' ').trim().slice(0, 160);
  return pageMetadata({
    title: name,
    description: about || t('brand.seller_description', { name }),
    path: `/u/${id}`,
    image: profile.avatar_url ?? profile.business_profile?.cover_url,
    type: 'profile',
  });
}

/**
 * Public seller page — `/u/{id}`. The server fetches the anonymous profile
 * for the metadata and the first render; the client island refetches it
 * with the viewer's session.
 */
export default async function PublicProfilePage({ params }: PageProps) {
  const { id } = await params;
  const record = await fetchProfile(id);
  await rejectMissing(record);
  return <SellerProfileClient id={id} initialProfile={record.data ?? undefined} />;
}
