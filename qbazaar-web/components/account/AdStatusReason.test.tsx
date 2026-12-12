import { render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vitest';

import { setClientLocale } from '@/lib/i18n/locale';

import { AdStatusReason } from './AdStatusReason';

describe('AdStatusReason', () => {
  beforeEach(() => setClientLocale('en'));

  it('tells the owner why the ad was rejected or suspended', () => {
    render(<AdStatusReason reason={{ code: 'duplicate', label: 'This ad duplicates another one' }} />);

    expect(screen.getByText('Reason: This ad duplicates another one')).toBeInTheDocument();
  });

  it('says it in Arabic when the page is Arabic', () => {
    setClientLocale('ar');
    render(<AdStatusReason reason={{ code: 'spam', label: 'محتوى مزعج' }} />);

    expect(screen.getByText('السبب: محتوى مزعج')).toBeInTheDocument();
  });

  it('shows nothing when there is no reason', () => {
    const { container } = render(<AdStatusReason reason={null} />);

    expect(container).toBeEmptyDOMElement();
  });
});
