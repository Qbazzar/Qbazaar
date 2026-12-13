import type { ListAdsParams, MyAdsParams } from '@/lib/api/ads';
export const adKeys = {
  all: ['ads'] as const,
  lists: () => [...adKeys.all, 'list'] as const,
  /** The viewer is part of the key: a signed-in viewer's list never reuses the anonymous copy. */
  list: (params: ListAdsParams, viewer: string) => [...adKeys.lists(), params, viewer] as const,
  details: () => [...adKeys.all, 'detail'] as const,
  detail: (id: string) => [...adKeys.details(), id] as const,
  myLists: () => [...adKeys.all, 'mine'] as const,
  myList: (params: MyAdsParams) => [...adKeys.myLists(), params] as const,
  similar: (id: string, viewer: string) => [...adKeys.all, 'similar', id, viewer] as const,
  featured: (viewer: string) => [...adKeys.all, 'featured', viewer] as const,
};
