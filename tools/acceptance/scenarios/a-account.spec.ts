import { account } from '../lib/accounts';
import { expect, scenario } from '../lib/scenario';

// Axis A: account and verification. Further scenarios of this axis are added below.

scenario(
  {
    id: 'A2',
    axis: 'A',
    titleEn: 'A member signs in with email and password',
    titleAr: 'عضو يسجّل الدخول بالبريد الإلكتروني وكلمة المرور',
  },
  async (ctx) => {
    const user = await ctx.actor('member', 'a_user');

    await ctx.step('Open the sign-in page and sign in', () => user.signIn());
    await ctx.step('The member is signed in: the account page opens', async () => {
      await user.goto('/account');
      await expect(user.page).toHaveURL(/\/account/);
      await user.shot('account page after sign-in');
    });
  },
);

scenario(
  {
    id: 'A3',
    axis: 'A',
    titleEn: 'A wrong password is refused with a clear message',
    titleAr: 'كلمة مرور خاطئة تُرفض برسالة واضحة',
  },
  async (ctx) => {
    const visitor = await ctx.actor('visitor', null);
    const known = account('a_user');

    await ctx.step('Open the sign-in page', () => visitor.goto('/login'));
    await ctx.step('Type the right email and a wrong password', async () => {
      await visitor.page.locator('input[autocomplete="username"]').fill(known.email);
      await visitor.page.locator('input[type="password"]').fill(`${known.password}-wrong`);
      await visitor.page.getByRole('button', { name: ctx.tr('auth.login.submit') }).click();
    });
    await ctx.step('The refusal is shown and the member stays on the sign-in page', async () => {
      await expect(visitor.page.getByText(ctx.tr('auth.errors.AUTH_001')).first()).toBeVisible();
      await expect(visitor.page).toHaveURL(/\/login/);
      await visitor.shot('wrong password message');
    });
  },
);
