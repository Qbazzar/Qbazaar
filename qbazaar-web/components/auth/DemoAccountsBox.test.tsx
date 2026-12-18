import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import type { DemoAccount } from '@/lib/auth/demo-accounts';
import { t } from '@/lib/i18n/messages';

import { DemoAccountsBox } from './DemoAccountsBox';

const buyer: DemoAccount = { role: 'buyer_1', identifier: 'b@demo.example', password: 'pw-buyer', signIn: 'site', adminUrl: null };
const moderator: DemoAccount = {
  role: 'moderator',
  identifier: 'm@demo.example',
  password: 'pw-mod',
  signIn: 'admin',
  adminUrl: 'https://admin.example/login',
};

describe('DemoAccountsBox', () => {
  it('renders nothing without accounts', () => {
    const { container } = render(<DemoAccountsBox accounts={[]} onUse={vi.fn()} />);
    expect(container).toBeEmptyDOMElement();
  });

  it('lists the role, identifier and password of each account, left to right', () => {
    render(<DemoAccountsBox accounts={[buyer, moderator]} onUse={vi.fn()} />);
    expect(screen.getByRole('heading', { name: t('auth.login.demo.title') })).toBeInTheDocument();
    expect(screen.getByText(t('auth.login.demo.roles.buyer_1'))).toBeInTheDocument();
    expect(screen.getByText('pw-buyer')).toHaveAttribute('dir', 'ltr');
    expect(screen.getByText('b@demo.example')).toHaveAttribute('dir', 'ltr');
  });

  it('hands the account to the form on "Use" and links staff to the admin panel', () => {
    const onUse = vi.fn();
    render(<DemoAccountsBox accounts={[buyer, moderator]} onUse={onUse} />);

    fireEvent.click(screen.getByRole('button', { name: t('auth.login.demo.use') }));
    expect(onUse).toHaveBeenCalledWith(buyer);
    expect(screen.getAllByRole('button')).toHaveLength(1);
    expect(screen.getByRole('link', { name: t('auth.login.demo.admin_link') })).toHaveAttribute('href', moderator.adminUrl);
  });
});
