// @vitest-environment node
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { fetchApiRecord } = vi.hoisted(() => ({ fetchApiRecord: vi.fn() }));
vi.mock('@/lib/seo', () => ({ absoluteUrl: (path: string) => `https://qbazaar.test${path}`, fetchApiRecord }));
vi.mock('next/navigation', () => ({
  notFound: () => {
    throw new Error('NEXT_NOT_FOUND');
  },
}));
vi.mock('./HelpArticleClient', () => ({ HelpArticleClient: () => null }));

import HelpArticlePage from './page';

const props = (slug: string) => ({ params: Promise.resolve({ slug }) });

beforeEach(() => fetchApiRecord.mockReset());

describe('HelpArticlePage', () => {
  it('answers 404 when the API says the article does not exist', async () => {
    fetchApiRecord.mockResolvedValue({ data: null, missing: true });

    await expect(HelpArticlePage(props('gone'))).rejects.toThrow('NEXT_NOT_FOUND');
  });

  it('asks without counting a view', async () => {
    fetchApiRecord.mockResolvedValue({ data: { id: 1 }, missing: false });

    await HelpArticlePage(props('making-an-offer'));

    expect(fetchApiRecord).toHaveBeenCalledWith('/api/v1/help/articles/making-an-offer?peek=1', 'HELP_001', 300);
  });

  it('renders the article for an existing slug, and for a failed read', async () => {
    fetchApiRecord.mockResolvedValue({ data: { id: 1 }, missing: false });
    await expect(HelpArticlePage(props('making-an-offer'))).resolves.toBeTruthy();

    fetchApiRecord.mockResolvedValue({ data: null, missing: false });
    await expect(HelpArticlePage(props('making-an-offer'))).resolves.toBeTruthy();
  });
});
