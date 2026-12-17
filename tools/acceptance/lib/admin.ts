import { expect } from '@playwright/test';

import type { Actor } from './scenario';

/**
 * The staff screens are server-rendered pages of the API (https://api.../admin), always in Arabic, with their own
 * session. Staff are driven on a desktop: `ctx.actor('moderator', 'moderator', { device: 'desktop' })`.
 */
export async function signInAdmin(staff: Actor): Promise<void> {
  if (!staff.who) throw new Error('Staff need an account');
  await staff.gotoApiPage('/admin/login');
  await staff.page.locator('input[name="email"]').fill(staff.who.email);
  await staff.page.locator('input[name="password"]').fill(staff.who.password);
  await staff.page.getByRole('button', { name: 'دخول' }).click();
  await expect(staff.page).not.toHaveURL(/\/admin\/login/);
}
