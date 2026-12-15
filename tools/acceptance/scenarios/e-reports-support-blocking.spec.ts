import { account, apiAs } from '../lib/accounts';
import { sql } from '../lib/stack';
import { signInAdmin } from '../lib/admin';
import { expect, scenario, type Actor, type ScenarioContext } from '../lib/scenario';
import {
  adOwnedBy,
  alertSaying,
  cancelOpenRequests,
  decideReport,
  ensureUnblocked,
  errorCode,
  expectAccepted,
  expectAnswer,
  expectRefusal,
  expectResultsRendered,
  fileReport,
  makeDealable,
  offerOnScreen,
  openDialogBy,
  pickAdToReport,
  pickUserToReport,
  randomSuffix,
  REFUSED,
  reloadUntilVisible,
  reportByReference,
  reportsOf,
  requestOnScreen,
  sendInChat,
  startConversation,
  unwrap,
  withdrawOpenOffers,
} from '../lib/safety-flows';

// Axis E: reports, support and blocking. Staff work on the Arabic admin screens of the API (desktop only).

const PROFILE_GONE = (ctx: ScenarioContext, actor: Actor) =>
  actor.page.getByText(ctx.tr('users.profile.not_found_title')).first();

const AD_GONE = (ctx: ScenarioContext, actor: Actor) =>
  actor.page
    .getByText(ctx.tr('ads.errors.ad_not_found'), { exact: true })
    .or(actor.page.getByText(ctx.tr('ads.errors.ad_not_found_body')))
    .first();

// ── E1 ───────────────────────────────────────────────────────────────────────
scenario(
  {
    id: 'E1',
    axis: 'E',
    titleEn: 'A member reports an ad and receives a reference number',
    titleAr: 'عضو يبلّغ عن إعلان ويحصل على رقم مرجعي',
  },
  async (ctx) => {
    const member = await ctx.actor('reporter', 'e_reporter');
    const ad = pickAdToReport('e_reporter');

    await ctx.step('Sign in and open an ad', async () => {
      await member.signIn();
      await member.goto(`/ads/${ad.id}`);
    });

    const dialog = member.page.getByRole('dialog');
    await ctx.step('Open the report form', async () => {
      await openDialogBy(
        member.page.getByRole('button', { name: ctx.tr('ads.detail.report_ad'), exact: true }).first(),
        dialog.getByText(ctx.tr('reports.dialog.title_ad')),
      );
      await member.shot('report form');
    });

    await ctx.step('Sending without a reason is refused', async () => {
      await dialog.getByRole('button', { name: ctx.tr('reports.submit') }).click();
      await expect(dialog.getByText(ctx.tr('reports.errors.category_required'))).toBeVisible();
    });

    await ctx.step('Pick a reason and send the report', async () => {
      await dialog.getByText(ctx.tr('reports.ad_reasons.fraud'), { exact: true }).click();
      await dialog.getByRole('button', { name: ctx.tr('reports.submit') }).click();
      await expect(dialog.getByText(ctx.tr('reports.success.title'))).toBeVisible();
    });

    const [newest] = await reportsOf('e_reporter', ctx.locale);
    await ctx.step('The reference number is shown on screen and matches the one on file', async () => {
      expect(newest.target_id).toBe(ad.id);
      expect(newest.status).toBe('pending');
      await expect(dialog.getByText(newest.reference)).toBeVisible();
      await member.shot('report received with its reference');
    });

    await ctx.step('The link in the confirmation opens My reports with this report in it', async () => {
      await dialog.getByRole('link', { name: ctx.tr('reports.success.view') }).click();
      await expect(member.page).toHaveURL(/\/account\/reports/);
      await expect(member.page.getByRole('article').filter({ hasText: newest.reference })).toBeVisible();
    });
  },
);

// ── E2 ───────────────────────────────────────────────────────────────────────
scenario(
  {
    id: 'E2',
    axis: 'E',
    titleEn: 'The member follows a report in "My reports"',
    titleAr: 'العضو يتابع بلاغه من صفحة «بلاغاتي»',
  },
  async (ctx) => {
    const member = await ctx.actor('reporter', 'e_reporter');
    const first = pickAdToReport('e_reporter');
    const second = pickAdToReport('e_reporter', [first.id]);

    const firstReport = await ctx.step('A report is on file', () => fileReport('e_reporter', 'ad', first.id, 'fraud', ctx.locale));
    await member.signIn();
    await member.goto('/account/reports');

    const row = member.page.getByRole('article').filter({ hasText: firstReport.reference });
    await ctx.step('The report shows its reference, what it is about and its status', async () => {
      await expect(row).toBeVisible();
      await expect(row).toContainText(ctx.tr('reports.mine.target.ad'));
      await expect(row).toContainText(firstReport.status_label);
      await member.shot('my reports with a waiting report');
    });

    const secondReport = await ctx.step('A second report is sent', () => fileReport('e_reporter', 'ad', second.id, 'duplicate', ctx.locale));
    await ctx.step('The newest report is listed first and has a different reference', async () => {
      expect(secondReport.reference).not.toBe(firstReport.reference);
      await member.page.reload();
      await expect(member.page.getByRole('article').first()).toContainText(secondReport.reference);
      await expect(row).toBeVisible();
    });
  },
);

// ── E3 ───────────────────────────────────────────────────────────────────────
scenario(
  {
    id: 'E3',
    axis: 'E',
    titleEn: 'Staff decide on reports with a written reason; the reporter sees each outcome',
    titleAr: 'الإدارة تبتّ في البلاغات بسبب مكتوب، والمُبلِّغ يرى النتيجة',
  },
  async (ctx) => {
    const tag = randomSuffix();
    const ads = [pickAdToReport('e_reporter')];
    ads.push(pickAdToReport('e_reporter', ads.map((ad) => ad.id)));
    ads.push(pickAdToReport('e_reporter', ads.map((ad) => ad.id)));

    const [toDismiss, toAction, toEscalate] = await ctx.step('Three reports are on file', async () => [
      await fileReport('e_reporter', 'ad', ads[0].id, 'fraud', ctx.locale),
      await fileReport('e_reporter', 'ad', ads[1].id, 'inappropriate', ctx.locale),
      await fileReport('e_reporter', 'ad', ads[2].id, 'wrong_category', ctx.locale),
    ]);
    const reasons = {
      dismiss: `Checked the listing and found no violation ${tag}`,
      action: `Listing removed from sale after review ${tag}`,
      resolve: `Reviewed by the administrator after escalation ${tag}`,
    };

    const moderator = await ctx.actor('moderator', 'moderator', { device: 'desktop' });
    await ctx.step('The moderator signs in to the admin panel', () => signInAdmin(moderator));

    await ctx.step('The moderator dismisses the first report with a reason', async () => {
      await decideReport(moderator, toDismiss.id, 'dismiss', reasons.dismiss);
      await moderator.shot('dismissed with a reason in the history');
    });

    await ctx.step('The moderator takes action on the second report with a reason', async () => {
      await decideReport(moderator, toAction.id, 'action', reasons.action);
    });

    await ctx.step('The moderator takes the third report and escalates it to a higher role', async () => {
      await moderator.gotoApiPage(`/admin/reports/${toEscalate.id}`);
      await moderator.page.getByRole('button', { name: 'تعيين البلاغ لي' }).click();
      await expect(moderator.page.locator('form[action$="/unassign"]')).toBeVisible();

      const form = moderator.page.locator('form[action$="/escalate"]');
      await form.locator('select[name="role"]').selectOption({ index: 0 });
      await form.locator('textarea[name="reason"]').fill(`Needs a senior decision ${tag}`);
      await form.getByRole('button', { name: 'تصعيد' }).click();
      await expect(moderator.page.locator('section[aria-labelledby="report-workflow-title"]')).toContainText('فما فوق فقط');
      await moderator.shot('escalated, only the higher role may decide');
    });

    const admin = await ctx.actor('administrator', 'admin', { device: 'desktop' });
    await ctx.step('The administrator signs in and decides the escalated report', async () => {
      await signInAdmin(admin);
      await decideReport(admin, toEscalate.id, 'resolve', reasons.resolve);
    });

    const reporter = await ctx.actor('reporter', 'e_reporter');
    await ctx.step('The reporter sees the outcome of each report in My reports', async () => {
      await reporter.signIn();
      await reporter.goto('/account/reports');
      for (const [report, status] of [[toDismiss, 'dismissed'], [toAction, 'actioned'], [toEscalate, 'reviewed']] as const) {
        const now = await reportByReference('e_reporter', ctx.locale, report.reference);
        expect(now.status).toBe(status);
        await expect(reporter.page.getByRole('article').filter({ hasText: report.reference })).toContainText(now.status_label);
      }
      await reporter.shot('outcomes in my reports');
    });
  },
);

// ── E4 ───────────────────────────────────────────────────────────────────────
scenario(
  {
    id: 'E4',
    axis: 'E',
    titleEn: 'A support ticket is opened, answered, replied to and closed',
    titleAr: 'فتح تذكرة دعم والرد عليها وإغلاقها',
  },
  async (ctx) => {
    const tag = randomSuffix();
    const subject = `Photos do not upload ${tag}`;
    const reply = `Please try again after clearing the page, we checked your account ${tag}`;
    const followUp = `Thank you, it works now but I have one more question ${tag}`;
    const closing = `Solved and confirmed with the member ${tag}`;

    const member = await ctx.actor('member', 'e_ticket');
    const agent = await ctx.actor('support agent', 'support', { device: 'desktop' });
    await member.signIn();

    await ctx.step('The member opens a ticket', async () => {
      await member.goto('/support/new');
      await member.page.getByLabel(ctx.tr('support.subject_label')).fill(subject);
      await member.page.getByLabel(ctx.tr('support.category_label')).selectOption('technical');
      await member.page.getByLabel(ctx.tr('support.body_label')).fill(`Photos stay on the loading bar when I post my ad ${tag}`);
      await member.page.getByRole('button', { name: ctx.tr('support.submit'), exact: true }).click();
      await expect(member.page).toHaveURL(/\/account\/support\/[0-9a-z]+/i);
      await expect(member.page.getByRole('heading', { name: subject })).toBeVisible();
      await expect(member.page.getByText(ctx.tr('support.status.open'), { exact: true }).first()).toBeVisible();
      await member.shot('ticket opened');
    });
    const ticketId = new URL(member.page.url()).pathname.split('/').pop()!;

    await ctx.step('The support agent answers in the admin panel', async () => {
      await signInAdmin(agent);
      await agent.gotoApiPage(`/admin/support/${ticketId}`);
      await agent.page.locator('form[action$="/reply"] textarea[name="body"]').fill(reply);
      await agent.page.locator('form[action$="/reply"]').getByRole('button', { name: 'إرسال الرد' }).click();
      await expect(agent.page.getByText(reply)).toBeVisible();
      await agent.shot('staff reply sent');
    });

    await ctx.step('The member sees the answer, marked as coming from the support team', async () => {
      await reloadUntilVisible(member.page, () => member.page.getByText(reply));
      await expect(member.page.getByText(ctx.tr('support.staff_badge')).first()).toBeVisible();
      await member.shot('answer from support');
    });

    await ctx.step('The member replies', async () => {
      await member.page.getByLabel(ctx.tr('support.reply_label')).fill(followUp);
      await member.page.getByRole('button', { name: ctx.tr('support.send_reply') }).click();
      await expect(member.page.getByText(followUp)).toBeVisible();
    });

    await ctx.step('The agent sees the reply and closes the ticket with a reason', async () => {
      await agent.page.reload();
      await expect(agent.page.getByText(followUp)).toBeVisible();
      const form = agent.page.locator('form[action$="/status"]');
      await form.locator('select[name="status"]').selectOption('closed');
      await form.locator('textarea[name="reason"]').fill(closing);
      await form.getByRole('button', { name: 'تحديث الحالة' }).click();
      // The page is rendered again by the server after the save: its history lists the change and the written reason.
      await expect(agent.page.locator('section[aria-labelledby="side-history-title"]')).toContainText(closing);
      await expect(agent.page.locator('form[action$="/status"] select[name="status"]')).toHaveValue('closed');
      await agent.shot('ticket closed with a reason');
    });

    await ctx.step('The member sees the ticket as closed and can no longer reply', async () => {
      await reloadUntilVisible(member.page, () => member.page.getByText(ctx.tr('support.ticket_closed_notice')));
      await expect(member.page.getByText(ctx.tr('support.status.closed'), { exact: true }).first()).toBeVisible();
      await expect(member.page.getByLabel(ctx.tr('support.reply_label'))).toHaveCount(0);
      await member.shot('ticket closed');
    });
  },
);

// ── E5 ───────────────────────────────────────────────────────────────────────
scenario(
  {
    id: 'E5',
    axis: 'E',
    titleEn: 'Blocking a user is mutual and full: no messages, offers, requests, profile or ads',
    titleAr: 'الحظر متبادل وكامل: لا رسائل ولا عروض ولا طلبات ولا ملف شخصي ولا إعلانات',
  },
  async (ctx) => {
    const tag = randomSuffix();
    const blocker = account('e_blocker');
    const blocked = account('e_blocked');
    const blockedAd = adOwnedBy('e_blocked');
    const blockerAd = adOwnedBy('e_blocker');
    makeDealable(blockedAd.id);
    makeDealable(blockerAd.id);

    await ensureUnblocked('e_blocker', 'e_blocked');
    const conversationId = await startConversation('e_blocker', blockedAd.id);

    try {
      const blockerScreen = await ctx.actor('blocker', 'e_blocker');
      const blockedScreen = await ctx.actor('blocked person', 'e_blocked');
      await blockerScreen.signIn();
      await blockedScreen.signIn();

      // The same actions that are refused below, done first: a refusal after the block is then a block, not a bad request.
      await ctx.step('Before the block, chat, offers, requests and profiles work in both directions', async () => {
        expectAnswer(await sendInChat(blockerScreen, conversationId, `Before, from the blocker ${tag}`), { status: 201 }, 'blocker message');
        expectAnswer(await sendInChat(blockedScreen, conversationId, `Before, from the other side ${tag}`), { status: 201 }, 'other side message');

        expectAnswer(await offerOnScreen(blockerScreen, blockedAd.id, 'offer'), { status: 201 }, 'blocker offer');
        await withdrawOpenOffers('e_blocker', blockedAd.id);
        expectAnswer(await offerOnScreen(blockedScreen, blockerAd.id, 'offer'), { status: 201 }, 'other side offer');
        await withdrawOpenOffers('e_blocked', blockerAd.id);

        expectAnswer(await requestOnScreen(blockerScreen, blockedAd.id), { status: 201 }, 'blocker purchase request');
        await cancelOpenRequests('e_blocker', blockedAd.id);
        expectAnswer(await requestOnScreen(blockedScreen, blockerAd.id), { status: 201 }, 'other side purchase request');
        await cancelOpenRequests('e_blocked', blockerAd.id);

        expectAccepted(await apiAs('e_blocked').get(`/users/${blocker.id}/public-profile`), 'profile of the blocker');
        expectAccepted(await apiAs('e_blocker').get(`/users/${blocked.id}/ads`), 'ads of the blocked member');
        await blockedScreen.goto(`/u/${blocker.id}`);
        await expect(blockedScreen.page.getByRole('button', { name: ctx.tr('users.block.button'), exact: true })).toBeVisible();
      });

      await ctx.step('The blocker opens the profile of the other member', async () => {
        await blockerScreen.goto(`/u/${blocked.id}`);
        await expect(blockerScreen.page.getByRole('button', { name: ctx.tr('users.block.button'), exact: true })).toBeVisible();
      });

      await ctx.step('The blocker blocks the member and confirms', async () => {
        await blockerScreen.page.getByRole('button', { name: ctx.tr('users.block.button'), exact: true }).click();
        const dialog = blockerScreen.page.getByRole('dialog');
        await expect(dialog.getByText(ctx.tr('users.block.confirm_body'))).toBeVisible();
        await dialog.getByRole('button', { name: ctx.tr('users.block.confirm') }).click();
        await expect(blockerScreen.page.getByText(ctx.tr('users.block.success')).first()).toBeVisible();
        await blockerScreen.shot('member blocked');
      });

      await ctx.step('Nobody can write in the existing conversation, in either direction', async () => {
        const refusal = ctx.tr('messaging.refused.MSG_001');
        const fromBlocker = await sendInChat(blockerScreen, conversationId, `After, from the blocker ${tag}`);
        expectAnswer(fromBlocker, REFUSED.blocked, 'blocker message');
        await expect(alertSaying(blockerScreen.page, refusal)).toBeVisible();
        const fromBlocked = await sendInChat(blockedScreen, conversationId, `After, from the other side ${tag}`);
        expectAnswer(fromBlocked, REFUSED.blocked, 'blocked member message');
        await expect(alertSaying(blockedScreen.page, refusal)).toBeVisible();
        await blockedScreen.shot('message refused after the block');
      });

      await ctx.step('Neither side can make an offer to the other', async () => {
        const refusal = ctx.tr('orders.errors.MSG_001');
        expectAnswer(await offerOnScreen(blockerScreen, blockedAd.id, 'start'), REFUSED.blocked, 'blocker offer');
        await expect(alertSaying(blockerScreen.page, refusal)).toBeVisible();
        expectAnswer(await offerOnScreen(blockedScreen, blockerAd.id, 'start'), REFUSED.blocked, 'blocked member offer');
        await expect(alertSaying(blockedScreen.page, refusal)).toBeVisible();
      });

      await ctx.step('Neither side can send a purchase request to the other', async () => {
        const refusal = ctx.tr('orders.errors.AD_001');
        expectAnswer(await requestOnScreen(blockerScreen, blockedAd.id), REFUSED.adHidden, 'blocker purchase request');
        await expect(alertSaying(blockerScreen.page, refusal)).toBeVisible();
        expectAnswer(await requestOnScreen(blockedScreen, blockerAd.id), REFUSED.adHidden, 'blocked member purchase request');
        await expect(alertSaying(blockedScreen.page, refusal)).toBeVisible();
      });

      await ctx.step('The profile of each is gone for the other, and the server agrees', async () => {
        await blockerScreen.goto(`/u/${blocked.id}`);
        await expect(PROFILE_GONE(ctx, blockerScreen)).toBeVisible();
        await blockedScreen.goto(`/u/${blocker.id}`);
        await expect(PROFILE_GONE(ctx, blockedScreen)).toBeVisible();
        expectRefusal(await apiAs('e_blocker').get(`/users/${blocked.id}/public-profile`), REFUSED.memberHidden, 'profile of the blocked member');
        expectRefusal(await apiAs('e_blocked').get(`/users/${blocker.id}/public-profile`), REFUSED.memberHidden, 'profile of the blocker');
        expectRefusal(await apiAs('e_blocker').get(`/users/${blocked.id}/ads`), REFUSED.memberHidden, 'ads of the blocked member');
        expectRefusal(await apiAs('e_blocked').get(`/users/${blocker.id}/ads`), REFUSED.memberHidden, 'ads of the blocker');
      });
    } finally {
      await ensureUnblocked('e_blocker', 'e_blocked');
    }
  },
);

// ── E6 ───────────────────────────────────────────────────────────────────────
scenario(
  {
    id: 'E6',
    axis: 'E',
    titleEn: 'Unblocking restores the profile, the ads and the chat',
    titleAr: 'إلغاء الحظر يعيد الملف الشخصي والإعلانات والمحادثة',
  },
  async (ctx) => {
    const blocker = account('e_blocker');
    const blocked = account('e_blocked');
    const blockedAd = adOwnedBy('e_blocked');
    const blockerAd = adOwnedBy('e_blocker');

    await ensureUnblocked('e_blocker', 'e_blocked');
    const conversationId = await startConversation('e_blocker', blockedAd.id);

    try {
      const blockerScreen = await ctx.actor('blocker', 'e_blocker');
      const blockedScreen = await ctx.actor('blocked person', 'e_blocked');
      await blockerScreen.signIn();
      await blockedScreen.signIn();

      await ctx.step('Before the block, the member is visible and the chat works', async () => {
        expectAccepted(await apiAs('e_blocker').get(`/users/${blocked.id}/public-profile`), 'profile before the block');
        expectAccepted(await apiAs('e_blocker').post(`/conversations/${conversationId}/messages`, { body: 'Before the block' }), 'message before the block');
      });

      await ctx.step('While blocked, the member is hidden from the API and the chat is closed', async () => {
        expectAccepted(await apiAs('e_blocker').post(`/users/${blocked.id}/block`), 'blocking');
        const profile = await apiAs('e_blocker').get(`/users/${blocked.id}/public-profile`);
        expectRefusal(profile, REFUSED.memberHidden, 'profile of the blocked member');
        const message = await apiAs('e_blocker').post(`/conversations/${conversationId}/messages`, { body: 'Blocked' });
        expectRefusal(message, REFUSED.blocked, 'message to the blocked member');
      });

      await ctx.step('The block is lifted', async () => {
        const lifted = await apiAs('e_blocker').delete(`/users/${blocked.id}/block`);
        expect(lifted.status).toBeLessThan(300);
      });

      await ctx.step('Both members see each other again (profile and ad)', async () => {
        await blockerScreen.goto(`/u/${blocked.id}`);
        await expect(blockerScreen.page.getByRole('button', { name: ctx.tr('users.block.button'), exact: true })).toBeVisible();
        await blockerScreen.goto(`/ads/${blockedAd.id}`);
        await expect(blockerScreen.page.getByRole('button', { name: ctx.tr('ads.detail.report_ad'), exact: true }).first()).toBeVisible();
        await blockedScreen.goto(`/u/${blocker.id}`);
        await expect(blockedScreen.page.getByRole('button', { name: ctx.tr('users.block.button'), exact: true })).toBeVisible();
        await blockerScreen.shot('profile visible again');
      });

      await ctx.step('The conversation works again in both directions and a new one can start', async () => {
        const fromBlocker = await apiAs('e_blocker').post(`/conversations/${conversationId}/messages`, { body: 'Back again' });
        const fromBlocked = await apiAs('e_blocked').post(`/conversations/${conversationId}/messages`, { body: 'Welcome back' });
        expect(fromBlocker.status, `blocker message answered ${errorCode(fromBlocker) ?? fromBlocker.status}`).toBeLessThan(300);
        expect(fromBlocked.status, `blocked member message answered ${errorCode(fromBlocked) ?? fromBlocked.status}`).toBeLessThan(300);
        const fresh = await apiAs('e_blocked').post('/conversations', { ad_id: blockerAd.id });
        expect(fresh.status, `new conversation answered ${errorCode(fresh) ?? fresh.status}`).toBeLessThan(300);
      });
    } finally {
      await ensureUnblocked('e_blocker', 'e_blocked');
    }
  },
);

// ── E7 ───────────────────────────────────────────────────────────────────────
scenario(
  {
    id: 'E7',
    axis: 'E',
    titleEn: 'A user is reported on screen; the server accepts chat and message reports only from the people in the chat',
    titleAr: 'التبليغ عن مستخدم من الشاشة، والخادم لا يقبل بلاغات المحادثة والرسائل إلا من أطرافها',
  },
  async (ctx) => {
    const member = await ctx.actor('reporter', 'e_reporter');
    const user = pickUserToReport('e_reporter');

    await ctx.step('The member opens a profile and reports the user', async () => {
      await member.signIn();
      await member.goto(`/u/${user.id}`);
      const dialog = member.page.getByRole('dialog');
      await openDialogBy(
        member.page.getByRole('button', { name: ctx.tr('reports.title'), exact: true }).first(),
        dialog.getByText(ctx.tr('reports.dialog.title_user')),
      );
      await dialog.getByText(ctx.tr('reports.categories.fraud.label'), { exact: true }).click();
      await dialog.getByRole('button', { name: ctx.tr('reports.submit') }).click();
      await expect(dialog.getByText(ctx.tr('reports.success.title'))).toBeVisible();
      const [newest] = await reportsOf('e_reporter', ctx.locale);
      expect(newest.target_type).toBe('user');
      expect(newest.target_id).toBe(user.id);
      await expect(dialog.getByText(newest.reference)).toBeVisible();
      await member.shot('user report received');
    });

    const ad = pickAdToReport('e_reporter');
    const conversationId = await startConversation('e_reporter', ad.id);
    const sent = await apiAs('e_reporter').post(`/conversations/${conversationId}/messages`, { body: 'Send me your phone number and a deposit' });
    const messageId = unwrap<{ id: string }>(sent).id;

    await ctx.step('A participant reports the conversation and the message and gets a reference for each', async () => {
      const chat = await apiAs('e_reporter').post('/reports', { target_type: 'conversation', target_id: conversationId, category: 'fraud' });
      const message = await apiAs('e_reporter').post('/reports', { target_type: 'message', target_id: messageId, category: 'offensive' });
      expect(chat.status, `chat report answered ${errorCode(chat) ?? chat.status}`).toBe(201);
      expect(message.status, `message report answered ${errorCode(message) ?? message.status}`).toBe(201);
      expect(unwrap<{ reference: string }>(chat).reference).toBeTruthy();
    });

    await ctx.step('The new reports are listed under My reports', async () => {
      await member.goto('/account/reports');
      await expect(member.page.getByRole('article').filter({ hasText: ctx.tr('reports.mine.target.conversation') }).first()).toBeVisible();
      await expect(member.page.getByRole('article').filter({ hasText: ctx.tr('reports.mine.target.message') }).first()).toBeVisible();
    });

    await ctx.step('A member who is not part of the chat cannot report it', async () => {
      const before = (await reportsOf('e_blocker', ctx.locale)).length;
      // The same bodies the participant sent above and got 201 for, so only the person differs.
      const chat = await apiAs('e_blocker').post('/reports', { target_type: 'conversation', target_id: conversationId, category: 'fraud' });
      const message = await apiAs('e_blocker').post('/reports', { target_type: 'message', target_id: messageId, category: 'offensive' });
      expectRefusal(chat, REFUSED.notYourChat, 'stranger chat report');
      expectRefusal(message, REFUSED.notYourChat, 'stranger message report');
      expect((await reportsOf('e_blocker', ctx.locale)).length).toBe(before);
    });

    await ctx.step('Nobody can report themselves', async () => {
      const own = await apiAs('e_reporter').post('/reports', { target_type: 'user', target_id: account('e_reporter').id, category: 'fraud' });
      expectRefusal(own, REFUSED.ownReport, 'report about oneself');
    });
  },
);

// ── E8 ───────────────────────────────────────────────────────────────────────
scenario(
  {
    id: 'E8',
    axis: 'E',
    titleEn: 'The blocked-users list shows who is blocked and unblocking works from it',
    titleAr: 'قائمة المحظورين تعرض من تم حظره ويمكن إلغاء الحظر منها',
  },
  async (ctx) => {
    const blocked = account('e_blocked');
    await ensureUnblocked('e_blocker', 'e_blocked');

    try {
      const blocker = await ctx.actor('blocker', 'e_blocker');
      await ctx.step('A member has blocked someone', async () => {
        const result = await apiAs('e_blocker').post(`/users/${blocked.id}/block`);
        expect(result.status).toBeLessThan(300);
        await blocker.signIn();
      });

      await ctx.step('The blocked-users page lists that person', async () => {
        await blocker.goto('/account/blocked-users');
        await expect(blocker.page.getByText(blocked.name).first()).toBeVisible();
        await blocker.shot('blocked users list');
      });

      await ctx.step('Unblock from the list', async () => {
        await blocker.page.getByRole('button', { name: ctx.tr('account.blocked_users.unblock') }).first().click();
        await expect(blocker.page.getByText(ctx.tr('account.blocked_users.empty_body'))).toBeVisible();
        await blocker.shot('list empty after unblocking');
      });

      await ctx.step('The unblocked member is visible again', async () => {
        await blocker.goto(`/u/${blocked.id}`);
        await expect(blocker.page.getByRole('button', { name: ctx.tr('users.block.button'), exact: true })).toBeVisible();
        const stillBlocked = await apiAs('e_blocker').get('/account/blocked-users');
        expect(JSON.stringify(stillBlocked.body)).not.toContain(blocked.id);
      });
    } finally {
      await ensureUnblocked('e_blocker', 'e_blocked');
    }
  },
);

// ── E9 ───────────────────────────────────────────────────────────────────────
scenario(
  {
    id: 'E9',
    axis: 'E',
    titleEn: 'A blocked pair cannot see each other on the website: profile, ad page, search and category',
    titleAr: 'الطرفان المحظوران لا يريان بعضهما في الموقع: الملف الشخصي وصفحة الإعلان والبحث والتصنيف',
  },
  async (ctx) => {
    const blocker = account('e_blocker');
    const blocked = account('e_blocked');
    const blockedAd = adOwnedBy('e_blocked');
    const blockerAd = adOwnedBy('e_blocker');
    const category = sql(`SELECT c.slug FROM categories c JOIN ads a ON a.category_id = c.id WHERE a.id = '${blockedAd.id}'`)[0]?.[0];
    if (!category) throw new Error(`The ad ${blockedAd.id} has no category, so the category page cannot be checked`);
    const searchPage = `/search?q=${encodeURIComponent(blockedAd.title)}`;
    // The keyword narrows the category to a list of cards (a parent category would show its overview instead).
    const categoryPage = `/c/${category}?q=${encodeURIComponent(blockedAd.title)}`;
    const adLink = (screen: Actor) => screen.page.locator(`a[href="/ads/${blockedAd.id}"]`);
    const emptyText = ctx.tr('ads.empty.no_ads');

    await ensureUnblocked('e_blocker', 'e_blocked');
    try {
      const blockerScreen = await ctx.actor('blocker', 'e_blocker');
      const blockedScreen = await ctx.actor('blocked person', 'e_blocked');
      await blockerScreen.signIn();
      await blockedScreen.signIn();

      await ctx.step('Before the block, the ad is in the search and in the category page and the pages open', async () => {
        await blockerScreen.goto(searchPage);
        await expectResultsRendered(blockerScreen.page, emptyText);
        await expect(adLink(blockerScreen).first()).toBeVisible();
        await blockerScreen.goto(categoryPage);
        await expectResultsRendered(blockerScreen.page, emptyText);
        await expect(adLink(blockerScreen).first()).toBeVisible();
        await blockerScreen.goto(`/ads/${blockedAd.id}`);
        await expect(blockerScreen.page.getByRole('button', { name: ctx.tr('ads.detail.report_ad'), exact: true }).first()).toBeVisible();
        await blockerScreen.goto(`/u/${blocked.id}`);
        await expect(blockerScreen.page.getByRole('button', { name: ctx.tr('users.block.button'), exact: true })).toBeVisible();
        await blockedScreen.goto(`/u/${blocker.id}`);
        await expect(blockedScreen.page.getByRole('button', { name: ctx.tr('users.block.button'), exact: true })).toBeVisible();
      });

      expectAccepted(await apiAs('e_blocker').post(`/users/${blocked.id}/block`), 'blocking through the server');

      await ctx.step('The blocker no longer sees the profile of the blocked member', async () => {
        await blockerScreen.goto(`/u/${blocked.id}`);
        await expect(PROFILE_GONE(ctx, blockerScreen)).toBeVisible();
        await blockerScreen.shot('blocked member profile');
      });
      await ctx.step('The blocker does not see the ad page of the blocked member', async () => {
        await blockerScreen.goto(`/ads/${blockedAd.id}`);
        await expect(AD_GONE(ctx, blockerScreen)).toBeVisible();
      });
      await ctx.step('The blocker finds none of the blocked member ads in search', async () => {
        await blockerScreen.goto(searchPage);
        await expectResultsRendered(blockerScreen.page, emptyText);
        await expect(adLink(blockerScreen)).toHaveCount(0);
        expect(await blockerScreen.page.content(), 'nothing of the blocked ad is in the page, even hidden').not.toContain(blockedAd.id);
      });
      await ctx.step('The blocker finds none of the blocked member ads in the category page', async () => {
        await blockerScreen.goto(categoryPage);
        await expectResultsRendered(blockerScreen.page, emptyText);
        await expect(adLink(blockerScreen)).toHaveCount(0);
        expect(await blockerScreen.page.content(), 'nothing of the blocked ad is in the page, even hidden').not.toContain(blockedAd.id);
      });
      await ctx.step('The blocked member does not see the blocker either', async () => {
        await blockedScreen.goto(`/u/${blocker.id}`);
        await expect(PROFILE_GONE(ctx, blockedScreen)).toBeVisible();
        await blockedScreen.goto(`/ads/${blockerAd.id}`);
        await expect(AD_GONE(ctx, blockedScreen)).toBeVisible();
      });
    } finally {
      await ensureUnblocked('e_blocker', 'e_blocked');
    }
  },
);
