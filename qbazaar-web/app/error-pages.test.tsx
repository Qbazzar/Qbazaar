import { fireEvent, render, screen } from '@testing-library/react';
import { renderToString } from 'react-dom/server';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { setClientLocale } from '@/lib/i18n/locale';

vi.mock('./fonts', () => ({ fontVariables: 'font-vars' }));

import GlobalError from './global-error';
import ErrorBoundary from './error';

describe('app/error.tsx', () => {
  beforeEach(() => {
    setClientLocale('en');
    vi.spyOn(console, 'error').mockImplementation(() => {});
  });

  it('calls the retry callback from the try again button and links home', () => {
    const retry = vi.fn();
    render(<ErrorBoundary error={Object.assign(new Error('boom secret'), { digest: 'd1g3st' })} unstable_retry={retry} />);

    fireEvent.click(screen.getByRole('button', { name: 'Try again' }));
    expect(retry).toHaveBeenCalledTimes(1);
    expect(screen.getByRole('link', { name: 'Back to home' })).toHaveAttribute('href', '/');
    expect(screen.getByText('Reference: d1g3st')).toBeInTheDocument();
    expect(screen.queryByText(/boom secret/)).toBeNull();
  });
});

describe('app/global-error.tsx', () => {
  it('renders a standalone document with its own html and body', () => {
    const html = renderToString(<GlobalError error={new Error('x')} unstable_retry={() => {}} />);

    expect(html).toMatch(/<html[^>]*lang="ar"/);
    expect(html).toMatch(/<html[^>]*dir="rtl"/);
    expect(html).toContain('<body');
    expect(html).toContain('<h1');
    expect(html).toContain('حدث خطأ ما');
    expect(html).toContain('Something went wrong');
    expect(html).toContain('href="/"');
  });

  it('shows only the digest', () => {
    const error = Object.assign(new Error('secret detail'), { digest: 'zz9' });
    const html = renderToString(<GlobalError error={error} unstable_retry={() => {}} />);

    expect(html).toContain('zz9');
    expect(html).not.toContain('secret detail');
  });
});
