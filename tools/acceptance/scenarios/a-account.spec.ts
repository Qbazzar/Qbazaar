import { account, apiAs } from '../lib/accounts';
import {
  expectCodeBoxesEmpty,
  expireActiveCode,
  freshPerson,
  localDigits,
  phoneIsVerified,
  registerViaApi,
  resetLink,
  signOutViaMenu,
  strongPassword,
  submitSignInForm,
  typeCode,
  waitForResetToken,
  wrongCodeFor,
} from '../lib/auth-flows';
import { ALL_VARIANTS, expect, scenario } from '../lib/scenario';
import { logMark, sqlScalar, waitForSmsCode } from '../lib/stack';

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
    await ctx.step('The member is signed in: the account page opens and shows the member\'s own name', async () => {
      await user.goto('/account');
      await expect(user.page).toHaveURL(/\/account/);
      await expect(user.page.getByText(user.who!.name, { exact: true }).filter({ visible: true }).first()).toBeVisible();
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

scenario(
  {
    id: 'A1',
    axis: 'A',
    titleEn: 'A new member signs up and confirms the phone with a one-time code',
    titleAr: 'عضو جديد ينشئ حسابًا ويؤكد رقم هاتفه برمز لمرة واحدة',
    variants: ALL_VARIANTS,
  },
  async (ctx) => {
    const person = freshPerson('signup');
    const visitor = await ctx.actor('new member', null);
    const page = visitor.page;

    await ctx.step('Open the sign-up page', () => visitor.goto('/register'));
    await ctx.step('Fill in name, email, phone and a strong password, and accept the terms', async () => {
      await page.locator('input[autocomplete="name"]').fill(person.fullName);
      await page.locator('input[type="email"]').fill(person.email);
      await page.locator('input[type="tel"]').fill(localDigits(person.phone));
      await page.locator('input[type="password"]').fill(person.password);
      await page.locator('input[type="checkbox"]').check();
      await visitor.shot('sign-up form filled');
    });
    await ctx.step('Register: the account is created and the identity check starts', async () => {
      await page.getByRole('button', { name: ctx.tr('auth.register.submit_free') }).click();
      await expect(page).toHaveURL(/\/verify-otp/);
      await page.getByRole('button', { name: ctx.tr('auth.verify_otp.continue'), exact: true }).click();
    });

    const mark = logMark();
    await ctx.step('Ask for the code by SMS to the number just entered', async () => {
      await page.getByRole('button', { name: ctx.tr('auth.verify_otp.send'), exact: true }).click();
      await expect(page.getByRole('group', { name: ctx.tr('auth.verify_otp.code_label') })).toBeVisible();
    });
    await ctx.step('Type the code that the local stack logged for this number', async () => {
      const code = await waitForSmsCode(mark, 'otp');
      await typeCode(visitor, code);
    });
    await ctx.step('The phone is confirmed and the member leaves the verification page', async () => {
      await expect(page).not.toHaveURL(/\/verify-otp/);
      await expect.poll(() => phoneIsVerified(person.phone), { message: 'the phone is marked verified' }).toBe(true);
    });
    await ctx.step('The new member is signed in: the account page opens', async () => {
      await visitor.goto('/account');
      await expect(page).toHaveURL(/\/account/);
      await visitor.shot('account page of the new member');
    });
  },
);

scenario(
  {
    id: 'A4',
    axis: 'A',
    titleEn: 'Wrong, expired and used codes are refused; a new code can be requested (expiry is made by moving the code time back in the database)',
    titleAr: 'الرمز الخاطئ والمنتهي والمستخدم يُرفض، ويمكن طلب رمز جديد (الانتهاء يتم بإرجاع وقت الرمز في قاعدة البيانات)',
  },
  async (ctx) => {
    const person = freshPerson('codes');
    await registerViaApi(person, ctx.locale);
    const member = await ctx.actor('member', null);
    const page = member.page;
    const verifyPage = `/verify-otp?phone=${encodeURIComponent(person.phone)}&continue=%2F`;
    const refusal = (key: string) => page.getByText(ctx.tr(key)).first();

    const firstMark = logMark();
    await ctx.step('Open the code page: the first code is sent by SMS', async () => {
      await member.goto(verifyPage);
      await expect(page.getByRole('group', { name: ctx.tr('auth.verify_otp.code_label') })).toBeVisible();
    });
    const firstCode = await waitForSmsCode(firstMark, 'otp');

    await ctx.step('A wrong code is refused with a clear message', async () => {
      await typeCode(member, wrongCodeFor(firstCode));
      await expect(refusal('auth.errors.AUTH_005')).toBeVisible();
      await expectCodeBoxesEmpty(member);
      await member.shot('wrong code refused');
    });
    await ctx.step('Move the code time back in the database: the right code is refused as expired', async () => {
      expireActiveCode(person.phone);
      await typeCode(member, firstCode);
      await expect(refusal('auth.errors.AUTH_004')).toBeVisible();
      await expectCodeBoxesEmpty(member);
      await member.shot('expired code refused');
    });

    const secondMark = logMark();
    await ctx.step('Ask for a new code as soon as the waiting time of the Resend button is over', async () => {
      const resend = page.getByRole('button', { name: ctx.tr('auth.verify_otp.resend_now'), exact: true });
      await expect(resend).toBeEnabled({ timeout: 75_000 });
      await resend.click();
    });
    const secondCode = await waitForSmsCode(secondMark, 'otp');
    await ctx.step('The new code is accepted', async () => {
      await typeCode(member, secondCode);
      await expect(page).not.toHaveURL(/\/verify-otp/);
      await expect.poll(() => phoneIsVerified(person.phone)).toBe(true);
    });
    await ctx.step('The same code cannot be used a second time', async () => {
      await member.goto(verifyPage);
      await typeCode(member, secondCode);
      await expect(refusal('auth.errors.AUTH_005')).toBeVisible();
      await member.shot('used code refused');
    });
  },
);

scenario(
  {
    id: 'A5',
    axis: 'A',
    titleEn: 'A member who forgot the password resets it from the emailed link and signs in again',
    titleAr: 'عضو نسي كلمة المرور يعيد تعيينها من الرابط المرسل بالبريد ثم يسجّل الدخول',
  },
  async (ctx) => {
    // A fresh account per run: the reset changes the password, so a shared account would break the next variant.
    const person = freshPerson('reset');
    await registerViaApi(person, ctx.locale);
    const newPassword = strongPassword();
    const member = await ctx.actor('member', null);
    const page = member.page;

    const mark = logMark();
    await ctx.step('Open "forgot password" and ask for a reset link', async () => {
      await member.goto('/forgot-password');
      await page.locator('input[type="email"]').fill(person.email);
      await page.getByRole('button', { name: ctx.tr('auth.forgot_password.submit'), exact: true }).click();
      await expect(page.getByText(ctx.tr('auth.forgot_password.success_title'))).toBeVisible();
      await member.shot('reset link requested');
    });
    const token = await waitForResetToken(mark, person.email);
    await ctx.step('Open the link from the email and choose a new password', async () => {
      await page.goto(resetLink(token, person.email));
      const fields = page.locator('input[type="password"]');
      await fields.nth(0).fill(newPassword);
      await fields.nth(1).fill(newPassword);
      await page.getByRole('button', { name: ctx.tr('auth.reset_password.submit') }).click();
      await expect(page).toHaveURL(/\/(account|login)/);
    });
    await ctx.step('Sign out, then the old password no longer works', async () => {
      if (/\/account/.test(page.url())) await signOutViaMenu(member, ctx.isPhone);
      await member.goto('/login');
      await submitSignInForm(member, person.email, person.password);
      await expect(page.getByText(ctx.tr('auth.errors.AUTH_001')).first()).toBeVisible();
    });
    await ctx.step('The new password signs the member in', async () => {
      await submitSignInForm(member, person.email, newPassword);
      await expect(page).not.toHaveURL(/\/login/);
      await member.goto('/account');
      await expect(page).toHaveURL(/\/account/);
      await member.shot('signed in with the new password');
    });
  },
);

scenario(
  {
    id: 'A10',
    axis: 'A',
    titleEn: 'Five wrong passwords lock the member out; the emailed reset link lets them in straight away',
    titleAr: 'خمس كلمات مرور خاطئة تقفل الحساب، ورابط إعادة التعيين بالبريد يُدخل العضو فوراً',
  },
  async (ctx) => {
    // A fresh account: the lock is per account and the reset changes the password.
    const person = freshPerson('locked');
    await registerViaApi(person, ctx.locale);
    const newPassword = strongPassword();
    const member = await ctx.actor('member', null);
    const page = member.page;

    // The sign-in count is five tries a minute for one account; the lock after five wrong passwords lasts fifteen minutes.
    // Both protections are shown: the minute count answers first, the lock once that minute is over.
    const firstTryAt = Date.now();
    await ctx.step('Five wrong passwords are refused, one after the other', async () => {
      await member.goto('/login');
      for (let attempt = 1; attempt <= 5; attempt += 1) {
        await submitSignInForm(member, person.email, `${person.password}-wrong-${attempt}`);
        await expect(page.getByText(ctx.tr('auth.errors.AUTH_001')).first()).toBeVisible();
      }
    });
    await ctx.step('A sixth try at once is refused with the "try again later" message', async () => {
      await submitSignInForm(member, person.email, person.password);
      await expect(page.getByText(ctx.tr('auth.errors.RATE_LIMIT_EXCEEDED')).first()).toBeVisible();
      await member.shot('too many tries in one minute');
    });
    await ctx.step('After the minute the right password is still refused: the member is locked out and the page says so', async () => {
      // Waits on the clock since the first try, not a blind sleep: the minute count restarts 60 seconds after it.
      const minuteOverAt = firstTryAt + 65_000;
      await page.waitForTimeout(Math.max(0, minuteOverAt - Date.now()));
      await submitSignInForm(member, person.email, person.password);
      await expect(page.getByText(ctx.tr('auth.errors.AUTH_006')).first()).toBeVisible();
      await member.shot('locked out after five wrong passwords');
    });

    const mark = logMark();
    await ctx.step('The member asks for a reset link', async () => {
      await member.goto('/forgot-password');
      await page.locator('input[type="email"]').fill(person.email);
      await page.getByRole('button', { name: ctx.tr('auth.forgot_password.submit'), exact: true }).click();
      await expect(page.getByText(ctx.tr('auth.forgot_password.success_title'))).toBeVisible();
    });
    const token = await waitForResetToken(mark, person.email);
    await ctx.step('The new password from the emailed link works at once, with no waiting for the lock', async () => {
      await page.goto(resetLink(token, person.email));
      const fields = page.locator('input[type="password"]');
      await fields.nth(0).fill(newPassword);
      await fields.nth(1).fill(newPassword);
      await page.getByRole('button', { name: ctx.tr('auth.reset_password.submit') }).click();
      await expect(page).toHaveURL(/\/(account|login)/);
      if (/\/login/.test(page.url())) {
        await submitSignInForm(member, person.email, newPassword);
        await expect(page).not.toHaveURL(/\/login/);
      }
      await member.goto('/account');
      await expect(page).toHaveURL(/\/account/);
      await member.shot('signed in right after the reset');
    });
  },
);

scenario(
  {
    id: 'A6',
    axis: 'A',
    titleEn: 'After signing in, the member returns to the page they were trying to open',
    titleAr: 'بعد تسجيل الدخول يعود العضو إلى الصفحة التي كان يريد فتحها',
  },
  async (ctx) => {
    const user = account('a_user');
    const guest = await ctx.actor('member', 'a_user');
    const page = guest.page;

    await ctx.step('As a guest, open the messages page', () => guest.goto('/account/messages'));
    await ctx.step('The guest is sent to sign-in and the page they wanted is remembered', async () => {
      await expect(page).toHaveURL(/\/login\?from=%2Faccount%2Fmessages/);
      await expect(page.getByRole('link', { name: ctx.tr('auth.login.go_to_register') })).toHaveAttribute('href', /from=%2Faccount%2Fmessages/);
      await guest.shot('sign-in asked, destination remembered');
    });
    await ctx.step('Sign in: the messages page opens, not the home page', async () => {
      await submitSignInForm(guest, user.email, user.password);
      await expect(page).toHaveURL(/\/account\/messages/);
      await guest.shot('back on the messages page');
    });
  },
);

scenario(
  {
    id: 'A7',
    axis: 'A',
    titleEn: "A member cannot open or change another member's private data",
    titleAr: 'العضو لا يستطيع فتح بيانات عضو آخر الخاصة أو تعديلها',
  },
  async (ctx) => {
    const stranger = account('a_user');
    const orderId = sqlScalar('SELECT id FROM orders LIMIT 1');
    const conversationId = sqlScalar('SELECT id FROM conversations LIMIT 1');
    const adId = sqlScalar("SELECT id FROM ads WHERE status = 'active' AND user_id <> '" + stranger.id + "' LIMIT 1");
    if (!orderId || !conversationId || !adId) throw new Error('the demo data has no order, conversation or ad to test with');

    const member = await ctx.actor('member', 'a_user');
    await ctx.step('Sign in as a member who owns none of the demo orders, chats or ads', () => member.signIn());

    await ctx.step("On screen: someone else's order is not shown", async () => {
      await member.goto(`/account/orders/${orderId}`);
      await expect(member.page.getByText(ctx.tr('orders.detail.not_found'))).toBeVisible();
      await member.shot('another order: not found');
    });
    await ctx.step("On screen: someone else's ad cannot be edited", async () => {
      await member.goto(`/account/ads/${adId}/edit`);
      await expect(member.page.getByText(ctx.tr('ads.errors.ad_not_found'))).toBeVisible();
      await member.shot('another ad: edit refused');
    });
    await ctx.step("Through the server: the order, the chat and the ad of others are refused", async () => {
      const api = apiAs('a_user');
      expect((await api.get(`/orders/${orderId}`)).status, "read someone else's order").toBe(404);
      expect([403, 404], "read someone else's conversation").toContain((await api.get(`/conversations/${conversationId}`)).status);
      expect([403, 404], "change someone else's ad").toContain((await api.put(`/ads/${adId}`, { title: 'Changed by a stranger' })).status);
      expect([403, 404], "read someone else's messages").toContain((await api.get(`/conversations/${conversationId}/messages`)).status);
    });
  },
);

scenario(
  {
    id: 'A8',
    axis: 'A',
    titleEn: 'Signing out ends the session',
    titleAr: 'تسجيل الخروج ينهي الجلسة',
  },
  async (ctx) => {
    const member = await ctx.actor('member', 'a_user');
    const page = member.page;

    await ctx.step('Sign in and open the home page', async () => {
      await member.signIn();
      await member.goto('/');
    });
    await ctx.step('Sign out from the menu', async () => {
      await signOutViaMenu(member, ctx.isPhone);
      await member.shot('after sign out');
    });
    await ctx.step('A private page now asks to sign in again', async () => {
      await member.goto('/account/messages');
      await expect(page).toHaveURL(/\/login/);
    });
    await ctx.step('Reloading does not bring the session back', async () => {
      await page.reload();
      await expect(page).toHaveURL(/\/login/);
    });
  },
);

scenario(
  {
    id: 'A9',
    axis: 'A',
    titleEn: 'Guests cannot open account pages and members cannot enter the staff area',
    titleAr: 'الزائر لا يفتح صفحات الحساب والعضو العادي لا يدخل لوحة الموظفين',
  },
  async (ctx) => {
    const guest = await ctx.actor('guest', null);
    const member = await ctx.actor('member', 'a_user', { device: 'desktop' });

    await ctx.step('A guest opening any account page is sent to sign-in', async () => {
      for (const path of ['/account', '/account/orders', '/account/ads', '/account/notifications']) {
        await guest.goto(path);
        await expect(guest.page).toHaveURL(/\/login/);
      }
      await guest.shot('guest sent to sign-in');
    });
    await ctx.step('An ordinary member is refused at the staff sign-in', async () => {
      await member.gotoApiPage('/admin/login');
      await member.page.locator('input[name="email"]').fill(member.who!.email);
      await member.page.locator('input[name="password"]').fill(member.who!.password);
      await member.page.getByRole('button', { name: 'دخول' }).click();
      await expect(member.page).toHaveURL(/\/admin\/login/);
      // The staff screen answers in the server language, so either wording of the generic "auth.failed" counts.
      await expect(member.page.locator('#email-error')).toHaveText(/These credentials do not match our records\.|بيانات الاعتماد المُدخلة غير صحيحة/);
      await member.shot('member refused at staff sign-in');
    });
    await ctx.step('Staff pages stay closed to that member', async () => {
      await member.gotoApiPage('/admin/ads');
      await expect(member.page).toHaveURL(/\/admin\/login/);
    });
  },
);
