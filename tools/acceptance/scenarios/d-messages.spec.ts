import { WEB_URL } from '../lib/env';
import { account } from '../lib/accounts';
import {
  photoMessageCount,
  conversationIdFromUrl,
  createActiveAd,
  deleteAd,
  expectMessageArrives,
  expectRowEventually,
  favourite,
  gradientPng,
  lowerPrice,
  makeOffer,
  markSold,
  messageBodies,
  notificationAbout,
  openConversation,
  openNotifications,
  sendMessage,
  startConversation,
  thread,
  typeAndSend,
  uniqueToken,
} from '../lib/messaging-flows';
import { ALL_VARIANTS, expect, scenario } from '../lib/scenario';

// Axis D: messages, favourites and notifications. Two accounts own all of it: d_buyer and d_seller. Every scenario
// creates its own ad (and so its own conversation), so scenarios never depend on one another.

const BUYER = 'd_buyer';
const SELLER = 'd_seller';

scenario(
  {
    id: 'D1',
    axis: 'D',
    titleEn: 'A buyer and a seller chat about an ad, in order',
    titleAr: 'مشتري وبائع يتحادثان حول إعلان وتظهر الرسائل بالترتيب',
    variants: ALL_VARIANTS,
  },
  async (ctx) => {
    const ad = await createActiveAd(SELLER);
    const token = uniqueToken();
    const first = `Is it still available? ${token}`;
    const second = `Yes, come and see it ${token}`;
    const third = `Great, tomorrow at five ${token}`;

    const buyer = await ctx.actor('buyer', BUYER);
    const seller = await ctx.actor('seller', SELLER);
    await buyer.signIn();
    await seller.signIn();

    let conversationId = '';
    await ctx.step('The buyer opens the ad and starts a chat with the seller', async () => {
      await buyer.goto(`/ads/${ad.id}`);
      await expect(buyer.page.getByRole('heading', { name: ad.title }).first()).toBeVisible();
      await buyer.page.getByRole('button', { name: buyer.tr('ads.actions.send_message') }).click();
      await expect(buyer.page).toHaveURL(/\/account\/messages\?c=/);
      conversationId = conversationIdFromUrl(buyer.page.url());
      await expect(thread(buyer)).toBeVisible();
    });
    await ctx.step('The buyer sends the first message', async () => {
      await typeAndSend(buyer, first);
      await expect(thread(buyer).getByText(first)).toBeVisible();
      await buyer.shot('buyer sent the first message');
    });
    await ctx.step('The seller receives it in the inbox and answers', async () => {
      await expectMessageArrives(seller, conversationId, first);
      await typeAndSend(seller, second);
      await expect(thread(seller).getByText(second)).toBeVisible();
      await seller.shot('seller answered');
    });
    await ctx.step('The buyer sees the answer and replies', async () => {
      await expectMessageArrives(buyer, conversationId, second);
      await typeAndSend(buyer, third);
      await expect(thread(buyer).getByText(third)).toBeVisible();
    });
    await ctx.step('Both people see the same three messages in the same order', async () => {
      await expectMessageArrives(seller, conversationId, third);
      for (const person of [buyer, seller]) {
        await expect(thread(person).getByText(token)).toContainText([first, second, third]);
      }
      expect(await messageBodies(BUYER, conversationId)).toEqual([first, second, third]);
      await seller.shot('the whole conversation, seller side');
    });
  },
);

scenario(
  {
    id: 'D2',
    axis: 'D',
    titleEn: 'A photo message reaches the other person, and too large photos are refused',
    titleAr: 'رسالة بصورة تصل للطرف الآخر ويتم رفض الصور الكبيرة جدًا',
  },
  async (ctx) => {
    const ad = await createActiveAd(SELLER);
    const conversationId = await startConversation(BUYER, ad.id);
    await sendMessage(BUYER, conversationId, `Hello ${uniqueToken()}`);

    const buyer = await ctx.actor('buyer', BUYER);
    const seller = await ctx.actor('seller', SELLER);
    await buyer.signIn();
    await seller.signIn();

    await ctx.step('The buyer opens the conversation', async () => {
      await openConversation(buyer, conversationId);
      await expect(buyer.page.getByLabel(buyer.tr('messaging.attach_photo'))).toBeAttached();
    });
    await ctx.step('A photo that is far too large is refused with a clear message', async () => {
      await buyer.page.getByLabel(buyer.tr('messaging.attach_photo')).setInputFiles({
        name: 'too-large.png',
        mimeType: 'image/png',
        buffer: Buffer.alloc(13 * 1024 * 1024, 1),
      });
      await expect(buyer.page.getByText(buyer.tr('messaging.photo_too_large'))).toBeVisible();
      await buyer.shot('too large photo refused');
    });
    await ctx.step('A normal photo is sent and shown in the thread', async () => {
      // The page must show the photo by itself: no reload and no reopening of the chat. While the server still prepares
      // the preview the photo may show as a loading box, but never as a broken image.
      const photoAlt = buyer.tr('messaging.photo_alt');
      await buyer.page.evaluate((alt) => {
        const w = window as unknown as { __brokenPhoto?: boolean };
        w.__brokenPhoto = false;
        setInterval(() => {
          const broken = [...document.querySelectorAll<HTMLImageElement>('img')].some((img) => img.alt === alt && img.complete && img.naturalWidth === 0);
          if (broken) w.__brokenPhoto = true;
        }, 100);
      }, photoAlt);
      await buyer.page.getByLabel(buyer.tr('messaging.attach_photo')).setInputFiles({
        name: 'photo.png',
        mimeType: 'image/png',
        buffer: gradientPng(),
      });
      const picture = thread(buyer).getByRole('img', { name: photoAlt });
      await expect(picture).toBeVisible({ timeout: 30_000 });
      await expect.poll(() => picture.evaluate((img: HTMLImageElement) => img.naturalWidth), { timeout: 30_000 }).toBeGreaterThan(0);
      expect(await buyer.page.evaluate(() => (window as unknown as { __brokenPhoto?: boolean }).__brokenPhoto), 'a broken image was visible').toBe(false);
      expect(await photoMessageCount(BUYER, conversationId)).toBe(1);
      await buyer.shot('photo sent');
    });
    await ctx.step('The seller sees the photo in the same conversation', async () => {
      await expect(async () => {
        await openConversation(seller, conversationId);
        const picture = thread(seller).getByRole('img', { name: seller.tr('messaging.photo_alt') });
        await expect(picture).toBeVisible({ timeout: 2_000 });
        expect(await picture.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(0);
      }).toPass({ timeout: 45_000, intervals: [1_000, 2_000, 3_000] });
      await seller.shot('seller sees the photo');
    });
  },
);

scenario(
  {
    id: 'D3',
    axis: 'D',
    titleEn: 'A message that fails to send can be retried and arrives exactly once',
    titleAr: 'رسالة فشل إرسالها يمكن إعادة محاولتها وتصل مرة واحدة فقط',
  },
  async (ctx) => {
    const ad = await createActiveAd(SELLER);
    const conversationId = await startConversation(BUYER, ad.id);
    await sendMessage(BUYER, conversationId, `Opening ${uniqueToken()}`);
    const text = `Sent with a bad connection ${uniqueToken()}`;

    const buyer = await ctx.actor('buyer', BUYER);
    await buyer.signIn();
    await openConversation(buyer, conversationId);

    // Matches with or without a query string: the website adds `?lang=` to every call.
    const sendEndpoint = /\/api\/v1\/conversations\/[^/?]+\/messages(\?|$)/;
    await ctx.step('The connection to the server drops while the buyer sends a message', async () => {
      await buyer.page.route(sendEndpoint, (route) =>
        route.request().method() === 'POST' ? route.abort('connectionfailed') : route.fallback(),
      );
      await typeAndSend(buyer, text);
    });
    await ctx.step('The message stays in the thread marked as not sent, with a Retry button', async () => {
      await expect(buyer.page.getByText(buyer.tr('messaging.not_sent'))).toBeVisible({ timeout: 60_000 });
      await expect(buyer.page.getByRole('button', { name: buyer.tr('messaging.retry_send') })).toBeVisible();
      await expect(thread(buyer).getByText(text)).toBeVisible();
      await buyer.shot('message marked as not sent');
    });
    await ctx.step('The connection comes back and the buyer presses Retry', async () => {
      await buyer.page.unroute(sendEndpoint);
      await buyer.page.getByRole('button', { name: buyer.tr('messaging.retry_send') }).click();
      await expect(buyer.page.getByText(buyer.tr('messaging.not_sent'))).toHaveCount(0);
      await buyer.shot('message delivered after retry');
    });
    await ctx.step('The message exists exactly once, for the buyer and in the conversation', async () => {
      await expect(thread(buyer).getByText(text)).toHaveCount(1);
      await expect.poll(async () => (await messageBodies(SELLER, conversationId)).filter((body) => body === text).length).toBe(1);
    });
  },
);

scenario(
  {
    id: 'D4',
    axis: 'D',
    titleEn: 'Saving and unsaving an ad shows the same heart everywhere',
    titleAr: 'حفظ الإعلان وإلغاء حفظه يظهر بنفس الشكل في كل الأماكن',
    variants: ALL_VARIANTS,
  },
  async (ctx) => {
    const ad = await createActiveAd(SELLER);
    const sellerId = account(SELLER).id;
    const buyer = await ctx.actor('buyer', BUYER);
    await buyer.signIn();

    const save = buyer.tr('favorites.tooltip.add');
    const unsave = buyer.tr('favorites.tooltip.remove');
    const cardHeart = () => buyer.page.getByRole('button', { name: buyer.tr('favorites.save_named', { title: ad.title }) });
    const pageHeart = (name: string) => buyer.page.getByRole('button', { name, exact: true }).first();

    await ctx.step('The buyer saves the ad from its card on the seller page', async () => {
      await buyer.goto(`/u/${sellerId}`);
      await expect(cardHeart()).toHaveAttribute('aria-pressed', 'false');
      await cardHeart().click();
      await expect(cardHeart()).toHaveAttribute('aria-pressed', 'true');
      await buyer.shot('heart filled on the card');
    });
    await ctx.step('The ad page shows the ad as saved', async () => {
      await buyer.goto(`/ads/${ad.id}`);
      await expect(pageHeart(unsave)).toHaveAttribute('aria-pressed', 'true');
    });
    await ctx.step('The saved ads page lists it with a filled heart', async () => {
      await buyer.goto('/account/favorites');
      await expect(buyer.page.getByRole('link', { name: ad.title })).toBeVisible();
      await expect(cardHeart()).toHaveAttribute('aria-pressed', 'true');
      await buyer.shot('ad on the saved ads page');
    });
    await ctx.step('Unsaving from the saved ads page removes it', async () => {
      await cardHeart().click();
      // The card either leaves the list at once or its heart empties: never a saved-looking card.
      await expect
        .poll(async () => {
          if ((await buyer.page.getByRole('link', { name: ad.title }).count()) === 0) return 'gone';
          return cardHeart().getAttribute('aria-pressed');
        })
        .toMatch(/gone|false/);
    });
    await ctx.step('Everywhere else the ad is unsaved too, after a reload', async () => {
      await buyer.goto('/account/favorites');
      await expect(buyer.page.getByRole('link', { name: ad.title })).toHaveCount(0);
      await buyer.goto(`/ads/${ad.id}`);
      await expect(pageHeart(save)).toHaveAttribute('aria-pressed', 'false');
      await buyer.goto(`/u/${sellerId}`);
      await expect(cardHeart()).toHaveAttribute('aria-pressed', 'false');
      await buyer.shot('heart empty again');
    });
  },
);

scenario(
  {
    id: 'D5',
    axis: 'D',
    titleEn: 'When an ad is sold, saved ads and the chat say so',
    titleAr: 'عند بيع الإعلان تُظهر المفضلة والمحادثة أنه مباع',
  },
  async (ctx) => {
    const ad = await createActiveAd(SELLER);
    await favourite(BUYER, ad.id);
    const conversationId = await startConversation(BUYER, ad.id);
    await sendMessage(BUYER, conversationId, `Is it available? ${uniqueToken()}`);

    const buyer = await ctx.actor('buyer', BUYER);
    await buyer.signIn();
    const sold = buyer.tr('ads.availability.sold');
    const savedCard = () => buyer.page.locator('article').filter({ has: buyer.page.getByRole('link', { name: ad.title }) });

    await ctx.step('Before the sale there is no sold badge on the saved ad or in the chat', async () => {
      await buyer.goto('/account/favorites');
      await expect(savedCard()).toBeVisible();
      await expect(savedCard().getByText(sold, { exact: true })).toHaveCount(0);
    });
    await ctx.step('The seller marks the ad as sold', () => markSold(SELLER, ad.id));
    await ctx.step('The saved ads page shows the ad with a Sold badge', async () => {
      await buyer.goto('/account/favorites');
      await expect(savedCard().getByText(sold, { exact: true })).toBeVisible();
      await buyer.shot('saved ad marked sold');
    });
    await ctx.step('The chat about the ad shows the Sold badge in its header', async () => {
      await openConversation(buyer, conversationId);
      await expect(buyer.page.getByText(sold, { exact: true }).first()).toBeVisible();
      await buyer.shot('chat header shows sold');
    });
    await ctx.step('The ad page says it is sold and offers no way to buy it', async () => {
      await buyer.goto(`/ads/${ad.id}`);
      await expect(buyer.page.getByText(buyer.tr('ads.status.sold'), { exact: true }).first()).toBeVisible();
      await expect(buyer.page.getByRole('link', { name: buyer.tr('ads.actions.buy_now') })).toHaveCount(0);
    });
  },
);

scenario(
  {
    id: 'D6',
    axis: 'D',
    titleEn: 'Notifications open the right page and become read',
    titleAr: 'الإشعارات تفتح الصفحة الصحيحة وتتحول إلى مقروءة',
  },
  async (ctx) => {
    const ad = await createActiveAd(SELLER, { price: 2000 });
    await favourite(BUYER, ad.id);
    const conversationId = await startConversation(BUYER, ad.id);
    await sendMessage(BUYER, conversationId, `Hello ${uniqueToken()}`);
    const answer = `The seller's answer ${uniqueToken()}`;

    const seller = await ctx.actor('seller', SELLER);
    const buyer = await ctx.actor('buyer', BUYER);
    await seller.signIn();
    await buyer.signIn();

    await ctx.step('The buyer makes an offer and the seller reacts: a new offer, an answer and a price drop', async () => {
      await makeOffer(BUYER, conversationId, 1500);
      await sendMessage(SELLER, conversationId, answer);
      await lowerPrice(SELLER, ad.id, 1800);
    });

    await ctx.step('The seller finds the offer in the notifications, still unread', async () => {
      await expectRowEventually(seller, '/account/notifications?tab=unread', () => notificationAbout(seller, ad.title));
      await seller.shot('seller notifications');
    });
    await ctx.step('Opening the offer notification lands on the chat of that ad', async () => {
      await notificationAbout(seller, ad.title).first().getByRole('button').click();
      await expect(seller.page).toHaveURL(new RegExp(`/account/messages\\?c=${conversationId}`));
      await expect(seller.page.getByText(ad.title).first()).toBeVisible();
    });
    await ctx.step('That notification is read now: it is no longer in the unread list', async () => {
      await openNotifications(seller, '/account/notifications?tab=unread');
      await expect(notificationAbout(seller, ad.title)).toHaveCount(0);
      await openNotifications(seller, '/account/notifications');
      await expect(notificationAbout(seller, ad.title).first()).toBeVisible();
    });

    await ctx.step('The buyer has an unread message in the inbox, and opening it shows the answer', async () => {
      await expect(async () => {
        await buyer.goto('/account/messages');
        await expect(buyer.page.locator(`[data-conversation-id="${conversationId}"]`).getByText(buyer.tr('messaging.unread_label'))).toBeVisible({
          timeout: 3_000,
        });
      }).toPass({ timeout: 45_000, intervals: [1_500, 3_000] });
      await buyer.page.locator(`[data-conversation-id="${conversationId}"]`).click();
      await expect(thread(buyer).getByText(answer)).toBeVisible();
      await buyer.shot('buyer opened the unread chat');
    });
    await ctx.step('The buyer finds the price drop of the saved ad and opens that ad', async () => {
      await expectRowEventually(buyer, '/account/notifications?tab=unread', () => notificationAbout(buyer, ad.title));
      await notificationAbout(buyer, ad.title).first().getByRole('button').click();
      await expect(buyer.page).toHaveURL(new RegExp(`/ads/${ad.id}`));
      await expect(buyer.page.getByRole('heading', { name: ad.title }).first()).toBeVisible();
    });
    await ctx.step('The price drop is read now: it is no longer in the unread list', async () => {
      await openNotifications(buyer, '/account/notifications?tab=unread');
      await expect(notificationAbout(buyer, ad.title)).toHaveCount(0);
      await openNotifications(buyer, '/account/notifications');
      await expect(notificationAbout(buyer, ad.title).first()).toBeVisible();
    });
  },
);

scenario(
  {
    id: 'D7',
    axis: 'D',
    titleEn: 'Marking notifications as read and deleting one',
    titleAr: 'تعليم الإشعارات كمقروءة وحذف إشعار',
  },
  async (ctx) => {
    const first = await createActiveAd(SELLER, { price: 3000 });
    const second = await createActiveAd(SELLER, { price: 3000 });
    for (const ad of [first, second]) {
      await favourite(BUYER, ad.id);
      await lowerPrice(SELLER, ad.id, 2500);
    }

    const buyer = await ctx.actor('buyer', BUYER);
    await buyer.signIn();
    const unreadPath = '/account/notifications?tab=unread';

    await ctx.step('The buyer has two unread notifications', async () => {
      await expectRowEventually(buyer, unreadPath, () => notificationAbout(buyer, second.title));
      await expectRowEventually(buyer, unreadPath, () => notificationAbout(buyer, first.title));
      await buyer.shot('two unread notifications');
    });
    await ctx.step('Selecting them and pressing Read All marks them as read', async () => {
      for (const ad of [first, second]) {
        await notificationAbout(buyer, ad.title).locator('xpath=..').getByRole('checkbox').check();
      }
      await buyer.page.getByRole('button', { name: buyer.tr('notifications.read_all') }).click();
      await expect(notificationAbout(buyer, first.title)).toHaveCount(0);
      await expect(notificationAbout(buyer, second.title)).toHaveCount(0);
    });
    await ctx.step('They are still in the full list, now read', async () => {
      await buyer.goto('/account/notifications');
      await expect(notificationAbout(buyer, first.title)).toBeVisible();
      await expect(notificationAbout(buyer, second.title)).toBeVisible();
    });
    await ctx.step('Deleting one removes only that one', async () => {
      await notificationAbout(buyer, first.title).locator('xpath=..').getByRole('checkbox').check();
      await buyer.page.getByRole('button', { name: buyer.tr('notifications.delete_selected') }).click();
      await expect(notificationAbout(buyer, first.title)).toHaveCount(0);
      await expect(notificationAbout(buyer, second.title)).toBeVisible();
      await buyer.goto('/account/notifications');
      await expect(notificationAbout(buyer, first.title)).toHaveCount(0);
      await expect(notificationAbout(buyer, second.title)).toBeVisible();
      await buyer.shot('one notification deleted');
    });
  },
);

scenario(
  {
    id: 'D8',
    axis: 'D',
    titleEn: 'A deleted ad is handled calmly in saved ads and in the chat',
    titleAr: 'الإعلان المحذوف يُعالَج بهدوء في المفضلة وفي المحادثة',
  },
  async (ctx) => {
    const ad = await createActiveAd(SELLER);
    const kept = await createActiveAd(SELLER);
    await favourite(BUYER, ad.id);
    await favourite(BUYER, kept.id);
    const conversationId = await startConversation(BUYER, ad.id);
    const earlier = `Before the ad was removed ${uniqueToken()}`;
    await sendMessage(BUYER, conversationId, earlier);

    const buyer = await ctx.actor('buyer', BUYER);
    await buyer.signIn();

    await ctx.step('The seller deletes the ad', () => deleteAd(SELLER, ad.id));
    await ctx.step('The saved ads page still opens and no longer lists the deleted ad', async () => {
      await buyer.goto('/account/favorites');
      await expect(buyer.page.getByRole('heading', { name: buyer.tr('favorites.wishlist_title') }).first()).toBeVisible();
      // The list has rendered once the ad that was kept shows; the API leaves deleted ads out of the saved list.
      await expect(buyer.page.getByRole('link', { name: kept.title }).first()).toBeVisible();
      await expect(buyer.page.getByRole('link', { name: ad.title })).toHaveCount(0);
      await expect(buyer.page.locator('[role="alert"]:not(#__next-route-announcer__)')).toHaveCount(0);
      await buyer.shot('saved ads after the ad was deleted');
    });
    await ctx.step('The chat still opens, keeps the earlier messages and says the ad is no longer available', async () => {
      await openConversation(buyer, conversationId);
      await expect(thread(buyer).getByText(earlier)).toBeVisible();
      await expect(buyer.page.getByText(buyer.tr('ads.availability.unavailable'), { exact: true }).first()).toBeVisible();
      await buyer.shot('chat about a deleted ad');
    });
    await ctx.step('The address of the deleted ad shows a normal not-found page', async () => {
      await buyer.page.goto(`${new URL(buyer.page.url()).origin}/ads/${ad.id}`);
      // A signed-in person may get status 200: the server cannot know whether they own the ad. The page is the not-found page.
      await expect(buyer.page.getByRole('heading', { name: buyer.tr('ads.errors.ad_not_found') })).toBeVisible();
    });
    await ctx.step('A visitor without a session gets the real 404 status for the deleted ad', async () => {
      const visitor = await ctx.actor('visitor', null);
      const response = await visitor.page.goto(`${WEB_URL}/ads/${ad.id}`);
      expect(response?.status()).toBe(404);
    });
  },
);

