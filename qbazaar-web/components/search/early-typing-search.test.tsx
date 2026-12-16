import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderToString } from 'react-dom/server';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const push = vi.hoisted(() => vi.fn());
vi.mock('next/navigation', () => ({
  useRouter: () => ({ push }),
  usePathname: () => '/categories',
  useSearchParams: () => new URLSearchParams(),
}));
vi.mock('@/lib/queries/locations', () => ({ useQatarLocationsQuery: () => ({ data: [] }) }));
vi.mock('@/lib/queries/categories', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/lib/queries/categories')>()),
  useCategoryTreeQuery: () => ({ data: [] }),
  useMainCategoriesQuery: () => ({ data: [], isLoading: false, isError: false, refetch: vi.fn() }),
}));
vi.mock('@/lib/queries/search', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/lib/queries/search')>()),
  useSearchSuggestionsQuery: () => ({ data: [{ text: 'iphone 15', type: 'query' }] }),
}));
vi.mock('@/lib/queries/help', () => ({
  MIN_HELP_QUERY_LENGTH: 2,
  useHelpSearchQuery: () => ({ data: [{ slug: 'a', title: { ar: 'a', en: 'a' } }], isFetching: false }),
}));

import { CategoryIndex } from '@/components/catalog/CategoryIndex';
import { HelpSearchBar } from '@/components/help/HelpSearchBar';
import { HomeSearchBar } from '@/components/home/HomeSearchBar';
import { setClientLocale } from '@/lib/i18n/locale';
import { hydrateAfterTyping, typeInto } from '@/lib/test-helpers/hydrate-with-typing';
import { SearchBar } from './SearchBar';

beforeEach(() => setClientLocale('en'));
afterEach(() => {
  document.body.innerHTML = '';
  vi.clearAllMocks();
});

function pressEnterIn(page: HTMLElement) {
  fireEvent.submit(page.querySelector('form')!);
}

describe('search boxes used before the page has finished loading', () => {
  it('the home search looks for the words that were typed first', async () => {
    const page = await hydrateAfterTyping(<HomeSearchBar />, (p) => typeInto(p, 'input[name=q]', 'iphone 15'));

    expect((page.querySelector('input[name=q]') as HTMLInputElement).value).toBe('iphone 15');
    pressEnterIn(page);

    await waitFor(() => expect(push).toHaveBeenCalledWith('/search?q=iphone+15'));
  });

  it('the home search keeps a place that was typed first, without opening its list', async () => {
    const page = await hydrateAfterTyping(<HomeSearchBar />, (p) => typeInto(p, 'input[role=combobox]', 'Doha'));

    expect((page.querySelector('input[role=combobox]') as HTMLInputElement).value).toBe('Doha');
    expect(screen.queryByRole('listbox')).toBeNull();
  });

  it('the search bar looks for the words that were typed first and does not open its suggestions', async () => {
    const page = await hydrateAfterTyping(<SearchBar />, (p) => typeInto(p, 'input[name=q]', 'iphone'));

    expect(screen.getByRole('textbox')).toHaveAttribute('aria-expanded', 'false');
    pressEnterIn(page);

    await waitFor(() => expect(push).toHaveBeenCalledWith('/search?q=iphone'));
  });

  it('the help search looks for the words that were typed first and does not open its suggestions', async () => {
    const page = await hydrateAfterTyping(<HelpSearchBar />, (p) => typeInto(p, 'input[name=q]', 'offer'));

    expect(screen.queryByRole('listbox')).toBeNull();
    pressEnterIn(page);

    await waitFor(() => expect(push).toHaveBeenCalledWith('/help/search?q=offer'));
  });

  it('the category search looks for the words that were typed first', async () => {
    const page = await hydrateAfterTyping(<CategoryIndex page={1} />, (p) => typeInto(p, 'input[name=q]', 'sofa'));

    pressEnterIn(page);

    await waitFor(() => expect(push).toHaveBeenCalledWith('/search?q=sofa'));
  });
});

describe('Enter pressed before the page has finished loading', () => {
  it.each([
    ['home search', <HomeSearchBar key="h" />, '/search'],
    ['search bar', <SearchBar key="s" />, '/search'],
    ['help search', <HelpSearchBar key="p" />, '/help/search'],
    ['category search', <CategoryIndex key="c" page={1} />, '/search'],
  ])('the %s is a plain search form that works without scripts', (_name, ui, action) => {
    const page = document.createElement('div');
    page.innerHTML = renderToString(ui);

    const form = page.querySelector('form[role=search]')!;
    expect(form.getAttribute('action')).toBe(action);
    expect(form.getAttribute('method')).toBe('get');
    expect(form.querySelector('input[name=q]')).not.toBeNull();
  });

  it.each([
    ['home search', <HomeSearchBar key="h" />],
    ['search bar', <SearchBar key="s" />],
    ['help search', <HelpSearchBar key="p" />],
    ['category search', <CategoryIndex key="c" page={1} />],
  ])('the %s tells the browser not to show its own list of earlier searches', (_name, ui) => {
    const page = document.createElement('div');
    page.innerHTML = renderToString(ui);

    const fields = page.querySelectorAll('form[role=search] input[type=search], form[role=search] input[type=text]');
    expect(fields.length).toBeGreaterThan(0);
    fields.forEach((field) => expect(field.getAttribute('autocomplete')).toBe('off'));
  });
});
