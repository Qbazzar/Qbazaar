import type { SearchQueryParams } from '@/lib/api/types';

export const searchKeys = {
  all: ['search'] as const,
  results: () => [...searchKeys.all, 'results'] as const,
  result: (params: SearchQueryParams, viewer: string) =>
    [...searchKeys.results(), params, viewer] as const,
  suggestions: () => [...searchKeys.all, 'suggestions'] as const,
  suggestion: (q: string) => [...searchKeys.suggestions(), q] as const,
  saved: () => [...searchKeys.all, 'saved'] as const,
};
