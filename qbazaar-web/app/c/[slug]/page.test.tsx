// @vitest-environment node
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { fetchApiData, fetchApiRecord } = vi.hoisted(() => ({ fetchApiData: vi.fn(), fetchApiRecord: vi.fn() }));
vi.mock('@/lib/seo', () => ({ fetchApiData, fetchApiRecord }));
vi.mock('next/navigation', () => ({
  notFound: () => {
    throw new Error('NEXT_NOT_FOUND');
  },
}));
vi.mock('@/lib/i18n/server', () => ({ resolveServerLocale: async () => 'en' }));
vi.mock('@/lib/catalog-seed', () => ({ categorySeed: async () => undefined, fetchPlaces: async () => null }));
vi.mock('@/components/seo/CategoryJsonLd', () => ({ CategoryJsonLd: () => null }));
vi.mock('@/components/locations/QatarPlacesProvider', () => ({ QatarPlacesProvider: () => null }));
vi.mock('@/components/catalog/results-focus', () => ({ ResultsFocusProvider: () => null }));
vi.mock('./CategoryDetailClient', () => ({ CategoryDetailClient: () => null }));

import CategoryDetailPage from './page';

const props = (slug: string) => ({ params: Promise.resolve({ slug }), searchParams: Promise.resolve({}) });
const tree = [{ id: '1', slug: 'cars', name: { ar: 'سيارات', en: 'Cars' }, children: [] }];

beforeEach(() => {
  fetchApiData.mockReset();
  fetchApiRecord.mockReset();
});

describe('CategoryDetailPage', () => {
  it('renders a category of the tree without a second read', async () => {
    fetchApiData.mockResolvedValue(tree);

    await expect(CategoryDetailPage(props('cars'))).resolves.toBeTruthy();
    expect(fetchApiRecord).not.toHaveBeenCalled();
  });

  it('answers 404 when the tree lacks the slug and the API says it does not exist', async () => {
    fetchApiData.mockResolvedValue(tree);
    fetchApiRecord.mockResolvedValue({ data: null, missing: true });

    await expect(CategoryDetailPage(props('nope'))).rejects.toThrow('NEXT_NOT_FOUND');
    expect(fetchApiRecord).toHaveBeenCalledWith('/api/v1/categories/nope', 'CAT_001', 300);
  });

  it('keeps rendering when the confirming read fails or the tree could not be read', async () => {
    fetchApiData.mockResolvedValue(tree);
    fetchApiRecord.mockResolvedValue({ data: null, missing: false });
    await expect(CategoryDetailPage(props('new-one'))).resolves.toBeTruthy();

    fetchApiData.mockResolvedValue(null);
    await expect(CategoryDetailPage(props('cars'))).resolves.toBeTruthy();
  });
});
