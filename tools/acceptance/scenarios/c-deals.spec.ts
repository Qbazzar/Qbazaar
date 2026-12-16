import { account } from '../lib/accounts';
import { serverChatLine } from '../lib/i18n';
import {
  afterReload,
  amountText,
  cardWith,
  createLiveAd,
  dealAtCheckout,
  dealAwaitingHandover,
  dealCompleted,
  DATE_AND_TIME,
  dialogOf,
  gotoSignedIn,
  expectCashOnly,
  messageWithDate,
  openChat,
  openOrder,
  openOrderFromList,
  orderIdFromUrl,
  ruleOnDispute,
  sendRequest,
  uniqueTitle,
  checkout,
} from '../lib/deals-flows';
import { signInAdmin } from '../lib/admin';
import { WEB_URL } from '../lib/env';
import { ALL_VARIANTS, expect, scenario, type ScenarioContext } from '../lib/scenario';
import type { Actor } from '../lib/scenario';

// Axis C: cash-only deals. Every scenario makes its own ad (a unique title) and its own deal. The deal is brought to the
// stage under test through the API; what the scenario checks is done on the screen. Everything is paid in cash at handover.

const BUYER = 'c_buyer';

/** The conversation id the web keeps in the address (`?c=`) after a request or an offer is sent. */
function conversationIdFromUrl(actor: Actor): string {
  const id = new URL(actor.page.url()).searchParams.get('c');
  if (!id) throw new Error(`Not in a conversation: ${actor.page.url()}`);
  return id;
}

/** The order id the buyer's "Continue to order" button points at. */
async function orderIdFromCard(buyer: Actor, ctx: ScenarioContext): Promise<string> {
  const link = buyer.page.getByRole('link', { name: ctx.tr('orders.card.checkout') }).last();
  await expect(link).toBeVisible();
  const id = /\/checkout\/([^/?#]+)/.exec((await link.getAttribute('href')) ?? '')?.[1];
  if (!id) throw new Error('The checkout link of the card has no order id');
  return decodeURIComponent(id);
}

async function signInBoth(ctx: ScenarioContext, sellerKey: string): Promise<{ buyer: Actor; seller: Actor }> {
  const buyer = await ctx.actor('buyer', BUYER);
  const seller = await ctx.actor('seller', sellerKey);
  await ctx.step('The buyer signs in', () => buyer.signIn());
  await ctx.step('The seller signs in', () => seller.signIn());
  return { buyer, seller };
}

async function openOrderOf(ctx: ScenarioContext, who: Actor, orderId: string, label: string): Promise<void> {
  await ctx.step(`${label} opens the order`, () => openOrder(who, orderId));
}

scenario(
  {
    id: 'C1',
    axis: 'C',
    titleEn: 'A buyer makes an offer, the seller counters, the buyer accepts: both see the agreed price',
    titleAr: 'مشترٍ يقدّم عرضاً والبائع يردّ بعرض مقابل والمشتري يقبل: الطرفان يريان السعر المتفق عليه',
  },
  async (ctx) => {
    const ad = await createLiveAd('c_seller', 'Offer deal', 1500);
    const { buyer, seller } = await signInBoth(ctx, 'c_seller');
    const counterPrice = 1350;

    await ctx.step('The buyer opens the ad and starts an offer', async () => {
      await gotoSignedIn(buyer, `/ads/${ad.id}/offer`);
      await buyer.page.getByLabel(ctx.tr('orders.deal.your_offer')).fill('1200');
      await buyer.shot('offer form filled');
      await buyer.page.getByRole('button', { name: ctx.tr('orders.deal.send_offer') }).click();
      await expect(buyer.page).toHaveURL(/\/account\/messages\?c=/);
    });
    const conversation = conversationIdFromUrl(buyer);

    await ctx.step('The offer card is in the chat of the buyer', async () => {
      await expect(cardWith(buyer.page, '1,200.00').first()).toBeVisible();
    });

    await ctx.step('The seller opens the chat, sees the offer and answers with a counter-offer', async () => {
      await openChat(seller, conversation);
      await afterReload(seller, async () => {
        await expect(cardWith(seller.page, '1,200.00').first()).toBeVisible({ timeout: 3_000 });
      });
      await seller.shot('seller sees the offer');
      await cardWith(seller.page, '1,200.00').first().getByRole('button', { name: ctx.tr('orders.card.counter') }).click();
      await dialogOf(seller.page).getByLabel(ctx.tr('orders.card.counter_dialog.amount')).fill(String(counterPrice));
      await dialogOf(seller.page).getByRole('button', { name: ctx.tr('orders.card.counter_dialog.submit') }).click();
      await expect(cardWith(seller.page, amountText(counterPrice)).first()).toBeVisible();
    });

    await ctx.step('The buyer sees the counter-offer and accepts it', async () => {
      await openChat(buyer, conversation);
      await afterReload(buyer, async () => {
        await expect(cardWith(buyer.page, amountText(counterPrice)).first()).toBeVisible({ timeout: 3_000 });
      });
      await buyer.shot('buyer sees the counter-offer');
      await cardWith(buyer.page, amountText(counterPrice)).last().getByRole('button', { name: ctx.tr('orders.card.accept_request') }).click();
      await dialogOf(buyer.page).getByRole('button', { name: ctx.tr('orders.card.accept_offer_confirm.confirm') }).click();
      await expect(buyer.page.getByRole('link', { name: ctx.tr('orders.card.checkout') }).last()).toBeVisible();
    });

    await ctx.step('The buyer sees the agreed price in the order list and on the order', async () => {
      await openOrderFromList(buyer, ad.title, 'buyer');
      await expect(buyer.page.locator('main')).toContainText(amountText(counterPrice));
      await buyer.shot('agreed price, buyer side');
    });

    await ctx.step('The seller sees the same agreed price in the sales list and on the order', async () => {
      await openOrderFromList(seller, ad.title, 'seller');
      await expect(seller.page.locator('main')).toContainText(amountText(counterPrice));
      await seller.shot('agreed price, seller side');
    });
  },
);

scenario(
  {
    id: 'C2',
    axis: 'C',
    titleEn: 'A buyer sends a purchase request, the seller is notified, accepts it, and an order is created',
    titleAr: 'مشترٍ يرسل طلب شراء والبائع يُشعَر ويقبله فيُنشأ الطلب',
  },
  async (ctx) => {
    const ad = await createLiveAd('c_seller', 'Purchase request', 900);
    const { buyer, seller } = await signInBoth(ctx, 'c_seller');

    await ctx.step('The buyer opens "Buy now" and sends a purchase request', async () => {
      await buyer.goto(`/ads/${ad.id}`);
      await gotoSignedIn(buyer, `/ads/${ad.id}/buy`);
      await buyer.page.locator('textarea').first().fill('I can collect it this weekend.');
      await buyer.shot('purchase request form');
      await buyer.page.getByRole('button', { name: ctx.tr('orders.deal.send_request') }).click();
      await expect(buyer.page).toHaveURL(/\/account\/messages\?c=/);
    });
    const conversation = conversationIdFromUrl(buyer);

    await ctx.step('The seller is notified about the request', async () => {
      await gotoSignedIn(seller, '/account/notifications');
      await afterReload(seller, async () => {
        await expect(seller.page.getByText(ad.title).first()).toBeVisible({ timeout: 3_000 });
      });
      await seller.shot('seller notification');
    });

    await ctx.step('The seller opens the chat and sees the purchase request', async () => {
      await openChat(seller, conversation);
      await expect(seller.page.getByRole('article').filter({ hasText: ctx.tr('orders.card.purchase_title') }).first()).toBeVisible();
      await seller.shot('purchase request card');
    });

    await ctx.step('The seller accepts the request and confirms', async () => {
      await seller.page.getByRole('button', { name: ctx.tr('orders.card.accept_request') }).first().click();
      await dialogOf(seller.page).getByRole('button', { name: ctx.tr('orders.card.accept_request_confirm.confirm') }).click();
      await expect(seller.page.getByRole('button', { name: ctx.tr('orders.card.accept_request') })).toHaveCount(0);
    });

    await ctx.step('An order now exists for the buyer, waiting for checkout', async () => {
      await openChat(buyer, conversation);
      await afterReload(buyer, async () => {
        await expect(buyer.page.getByRole('link', { name: ctx.tr('orders.card.checkout') }).last()).toBeVisible({ timeout: 3_000 });
      });
      const orderId = await orderIdFromCard(buyer, ctx);
      await openOrder(buyer, orderId);
      await expect(buyer.page.getByText(ad.title).first()).toBeVisible();
      await expect(buyer.page.getByText(ctx.tr('orders.status.order.created')).first()).toBeVisible();
      await buyer.shot('order created');
    });

    await ctx.step('The seller finds the same order in the sales list', async () => {
      await openOrderFromList(seller, ad.title, 'seller');
      await expect(seller.page.getByText(ad.title).first()).toBeVisible();
    });
  },
);

scenario(
  {
    id: 'C3',
    axis: 'C',
    titleEn: 'The order page shows the stages and the full history, who did what and when, to both sides',
    titleAr: 'صفحة الطلب تعرض المراحل والسجل الكامل: من فعل ماذا ومتى، للطرفين',
  },
  async (ctx) => {
    const ad = await createLiveAd('c_seller2', 'Order stages', 800);
    const deal = await dealAwaitingHandover(ad, BUYER);
    const orderId = deal.orderId as string;
    const { buyer, seller } = await signInBoth(ctx, 'c_seller2');

    for (const [label, person, other] of [
      ['The buyer', buyer, 'seller'],
      ['The seller', seller, 'buyer'],
    ] as const) {
      await openOrderOf(ctx, person, orderId, label);
      await ctx.step(`${label} sees the stages of the order`, async () => {
        await expect(person.page.getByText(ctx.tr('orders.detail.step.placed')).first()).toBeVisible();
        await expect(person.page.getByText(ctx.tr('orders.detail.step.checked_out')).first()).toBeVisible();
        await expect(person.page.getByText(ctx.tr('orders.status.order.awaiting_handover')).first()).toBeVisible();
        await expect(person.page.locator('ol time').first()).toHaveText(DATE_AND_TIME);
      });
      await ctx.step(`${label} sees the history with who did what and when`, async () => {
        const history = person.page.locator('section[aria-labelledby="order-history"]');
        await expect(history).toBeVisible();
        await expect(history.getByText(ctx.tr('orders.detail.history.title')).first()).toBeVisible();
        for (const actor of ['you', other]) {
          const meta = ctx.tr('orders.detail.history.meta', { actor: ctx.tr(`orders.detail.history.actor.${actor}`) });
          await expect(history.getByText(messageWithDate(meta)).first(), `a history line by "${actor}" with its date and time`).toBeVisible();
        }
        await person.shot('stages and history');
      });
    }
  },
);

scenario(
  {
    id: 'C4',
    axis: 'C',
    titleEn: 'The seller confirms the handover and the order moves on for both sides',
    titleAr: 'البائع يؤكد التسليم ويتقدّم الطلب عند الطرفين',
  },
  async (ctx) => {
    const ad = await createLiveAd('c_seller2', 'Handover', 700);
    const orderId = (await dealAwaitingHandover(ad, BUYER)).orderId as string;
    const { buyer, seller } = await signInBoth(ctx, 'c_seller2');

    await openOrderOf(ctx, seller, orderId, 'The seller');
    await ctx.step('The seller confirms the handover after getting the cash', async () => {
      await seller.page.getByRole('button', { name: ctx.tr('orders.detail.confirm_handover') }).click();
      await seller.shot('handover confirmation');
      await dialogOf(seller.page).getByRole('button', { name: ctx.tr('orders.detail.confirm_dialog.confirm') }).click();
      await expect(seller.page.getByText(ctx.tr('orders.status.order.completed')).first()).toBeVisible();
      await expect(seller.page.getByText(ctx.tr('orders.detail.step.handed_over')).first()).toBeVisible();
      await seller.shot('handed over, seller side');
    });

    await openOrderOf(ctx, buyer, orderId, 'The buyer');
    await ctx.step('The buyer sees the order as handed over too', async () => {
      await expect(buyer.page.getByText(ctx.tr('orders.status.order.completed')).first()).toBeVisible();
      await expect(buyer.page.getByText(ctx.tr('orders.detail.step.handed_over')).first()).toBeVisible();
      await buyer.shot('handed over, buyer side');
    });
  },
);

scenario(
  {
    id: 'C5',
    axis: 'C',
    titleEn: 'The buyer confirms "I received it" and the order is completed',
    titleAr: 'المشتري يؤكد «استلمت» ويكتمل الطلب',
  },
  async (ctx) => {
    const ad = await createLiveAd('c_seller3', 'Receipt', 600);
    const orderId = (await dealCompleted(ad, BUYER)).orderId as string;
    const { buyer, seller } = await signInBoth(ctx, 'c_seller3');

    const buyerDone = messageWithDate(ctx.tr('orders.detail.receipt.buyer_done'));
    const sellerDone = messageWithDate(ctx.tr('orders.detail.receipt.seller_done'));

    await openOrderOf(ctx, buyer, orderId, 'The buyer');
    await ctx.step('The buyer confirms that the item was received', async () => {
      const confirm = buyer.page.getByRole('button', { name: ctx.tr('orders.detail.receipt.action') });
      await expect(confirm).toBeVisible();
      await expect(buyer.page.getByText(buyerDone)).toHaveCount(0);
      await confirm.click();
      await expect(buyer.page.getByText(buyerDone).first()).toBeVisible();
      await expect(confirm).toHaveCount(0);
      await expect(buyer.page.getByText(ctx.tr('orders.detail.history.buyer_received')).first()).toBeVisible();
      await buyer.shot('receipt confirmed');
    });

    await openOrderOf(ctx, seller, orderId, 'The seller');
    await ctx.step('The seller sees that the buyer confirmed receipt', async () => {
      await expect(seller.page.getByText(sellerDone).first()).toBeVisible();
      await expect(seller.page.getByText(ctx.tr('orders.status.order.completed')).first()).toBeVisible();
      await seller.shot('receipt seen by seller');
    });
  },
);

scenario(
  {
    id: 'C6',
    axis: 'C',
    titleEn: 'An order is cancelled with a reason and the other side sees the reason and the history',
    titleAr: 'إلغاء الطلب مع ذكر السبب، والطرف الآخر يرى السبب والسجل',
  },
  async (ctx) => {
    const ad = await createLiveAd('c_seller3', 'Cancel', 650);
    const orderId = (await dealAwaitingHandover(ad, BUYER)).orderId as string;
    const reason = `Plans changed, sorry ${uniqueTitle('ref')}`;
    const { buyer, seller } = await signInBoth(ctx, 'c_seller3');

    await openOrderOf(ctx, buyer, orderId, 'The buyer');
    await ctx.step('The buyer cancels the order and gives a reason', async () => {
      await buyer.page.getByRole('button', { name: ctx.tr('orders.detail.cancel_order') }).click();
      await dialogOf(buyer.page).getByLabel(ctx.tr('orders.detail.cancel_dialog.reason')).fill(reason);
      await buyer.shot('cancel with a reason');
      await dialogOf(buyer.page).getByRole('button', { name: ctx.tr('orders.detail.cancel_dialog.confirm') }).click();
      await expect(buyer.page.getByText(ctx.tr('orders.status.order.cancelled')).first()).toBeVisible();
      await expect(buyer.page.getByText(reason).first()).toBeVisible();
    });

    await openOrderOf(ctx, seller, orderId, 'The seller');
    await ctx.step('The seller sees the cancelled order, the reason and the history', async () => {
      await expect(seller.page.getByText(ctx.tr('orders.status.order.cancelled')).first()).toBeVisible();
      await expect(seller.page.getByText(reason).first()).toBeVisible();
      const history = seller.page.locator('section[aria-labelledby="order-history"]');
      await expect(history).toBeVisible();
      await expect(history.getByText(reason).first()).toBeVisible();
      await expect(history.getByText(ctx.tr('orders.detail.history.actor.buyer')).first()).toBeVisible();
      await seller.shot('cancelled order seen by seller');
    });
  },
);

scenario(
  {
    id: 'C7',
    axis: 'C',
    titleEn: 'A buyer reports a problem, staff rule on it with a reason, and both sides see the decision',
    titleAr: 'مشترٍ يبلّغ عن مشكلة والإدارة تحكم مع ذكر السبب والطرفان يريان القرار',
  },
  async (ctx) => {
    const ad = await createLiveAd('c_seller4', 'Dispute', 750);
    const orderId = (await dealCompleted(ad, BUYER)).orderId as string;
    const complaint = 'The item does not match the description in the ad.';
    const ruling = `After review the sale is cancelled for the buyer, ref ${uniqueTitle('r')}.`;
    const { buyer, seller } = await signInBoth(ctx, 'c_seller4');
    const staff = await ctx.actor('staff', 'admin', { device: 'desktop' });

    await openOrderOf(ctx, buyer, orderId, 'The buyer');
    await ctx.step('The buyer reports a problem with the order', async () => {
      await buyer.page.getByRole('button', { name: ctx.tr('orders.detail.report_problem') }).click();
      await dialogOf(buyer.page).getByLabel(ctx.tr('orders.detail.report_dialog.reason')).fill(complaint);
      await buyer.shot('problem report');
      await dialogOf(buyer.page).getByRole('button', { name: ctx.tr('orders.detail.report_dialog.submit') }).click();
      await expect(buyer.page.getByText(ctx.tr('orders.status.order.disputed')).first()).toBeVisible();
    });

    await ctx.step('Staff sign in to the staff screens', () => signInAdmin(staff));
    await ctx.step('Staff rule for the buyer and write the reason', async () => {
      await ruleOnDispute(staff, ad.title, 'buyer', ruling);
      await staff.shot('ruling recorded');
    });

    for (const [label, person] of [
      ['The buyer', buyer],
      ['The seller', seller],
    ] as const) {
      await openOrderOf(ctx, person, orderId, label);
      await ctx.step(`${label} sees the decision and the reason`, async () => {
        await expect(person.page.getByText(ctx.tr('orders.detail.ruling_cancelled')).first()).toBeVisible();
        await expect(person.page.getByText(ruling).first()).toBeVisible();
        await person.shot('ruling seen');
      });
    }
  },
);

scenario(
  {
    id: 'C8',
    axis: 'C',
    titleEn: 'After completion the buyer reviews the seller and the review shows on the seller profile',
    titleAr: 'بعد اكتمال الطلب يقيّم المشتري البائع ويظهر التقييم في ملف البائع',
  },
  async (ctx) => {
    const ad = await createLiveAd('c_seller4', 'Review', 550);
    const orderId = (await dealCompleted(ad, BUYER)).orderId as string;
    const comment = `Smooth handover, would buy again ${uniqueTitle('rv')}`;
    const buyer = await ctx.actor('buyer', BUYER);
    await ctx.step('The buyer signs in', () => buyer.signIn());

    await openOrderOf(ctx, buyer, orderId, 'The buyer');
    await ctx.step('The buyer rates the seller with five stars and a comment', async () => {
      await buyer.page.getByRole('button', { name: ctx.tr('reviews.rate_seller') }).click();
      const dialog = dialogOf(buyer.page);
      await dialog.locator('fieldset label').nth(4).click();
      await dialog.getByLabel(ctx.tr('reviews.comment_label')).fill(comment);
      await buyer.shot('review form');
      await dialog.getByRole('button', { name: ctx.tr('reviews.submit') }).click();
      await expect(buyer.page.getByText(ctx.tr('reviews.submit_success')).first()).toBeVisible();
    });

    await ctx.step('The review shows on the seller profile', async () => {
      await buyer.goto(`/u/${account('c_seller4').id}`);
      await buyer.page.getByRole('tab', { name: new RegExp(ctx.tr('reviews.title')) }).click();
      await expect(buyer.page.getByText(comment).first()).toBeVisible();
      await buyer.shot('review on the seller profile');
    });
  },
);

scenario(
  {
    id: 'C9',
    axis: 'C',
    titleEn: 'A seller rejects a purchase request and the buyer sees that it was rejected',
    titleAr: 'البائع يرفض طلب شراء والمشتري يرى أنه رُفض',
  },
  async (ctx) => {
    const ad = await createLiveAd('c_seller_biz', 'Reject request', 500);
    const deal = await sendRequest(ad, BUYER);
    const { buyer, seller } = await signInBoth(ctx, 'c_seller_biz');

    await ctx.step('The seller opens the chat and rejects the request', async () => {
      await openChat(seller, deal.conversationId);
      await afterReload(seller, async () => {
        await expect(seller.page.getByRole('button', { name: ctx.tr('orders.card.decline') }).first()).toBeVisible({ timeout: 3_000 });
      });
      await seller.shot('request before rejecting');
      await seller.page.getByRole('button', { name: ctx.tr('orders.card.decline') }).first().click();
      await expect(seller.page.getByText(ctx.tr('orders.card.outcome.request_rejected')).first()).toBeVisible();
      await seller.shot('request rejected');
    });

    await ctx.step('The buyer sees the rejection and cannot continue to an order', async () => {
      await openChat(buyer, deal.conversationId);
      await afterReload(buyer, async () => {
        await expect(buyer.page.getByText(ctx.tr('orders.card.outcome.request_rejected')).first()).toBeVisible({ timeout: 3_000 });
      });
      await expect(buyer.page.getByRole('link', { name: ctx.tr('orders.card.checkout') })).toHaveCount(0);
      await buyer.shot('rejection seen by the buyer');
    });

    await ctx.step('The line the server writes into the chat is in the language of the page, not of the saved account language', async () => {
      // Both accounts have English saved, so in the Arabic run a wrong (account) language would show the English line.
      const other = ctx.locale === 'ar' ? 'en' : 'ar';
      if (ctx.locale === 'ar') {
        expect(account(BUYER).language, 'the buyer has another language saved than the page').toBe('en');
        expect(account('c_seller_biz').language, 'the seller has another language saved than the page').toBe('en');
      }
      const line = serverChatLine(ctx.locale, 'purchase_request', 'rejected');
      const wrong = serverChatLine(other, 'purchase_request', 'rejected');
      for (const [label, person] of [['seller', seller], ['buyer', buyer]] as const) {
        await expect(person.page.getByText(line, { exact: true }).filter({ visible: true }).first(), `the ${label} sees "${line}" in the chat`).toBeVisible();
        await expect(person.page.getByText(wrong, { exact: true }), `the ${label} sees no line in the other language`).toHaveCount(0);
      }
      await buyer.shot('chat line in the page language');
    });
  },
);

scenario(
  {
    id: 'C10',
    axis: 'C',
    titleEn: 'With payments switched off, no electronic payment option appears on the home, listing, ad, request, checkout, order, account and messages pages: cash only',
    titleAr: 'والدفع الإلكتروني متوقف، لا يظهر أي خيار دفع إلكتروني في الصفحة الرئيسية وقوائم الإعلانات وصفحة الإعلان والطلب وإتمام الطلب والطلبات والحساب والرسائل: نقداً فقط',
    variants: ALL_VARIANTS,
  },
  async (ctx) => {
    const ad = await createLiveAd('c_seller5', 'Cash only', 450);
    const guest = await ctx.actor('visitor', null);
    const { buyer, seller } = await signInBoth(ctx, 'c_seller5');

    await ctx.step('The home, listing and categories pages offer no electronic payment', async () => {
      for (const [label, path] of [
        ['home page', '/'],
        ['all ads', '/ads'],
        ['categories', '/categories'],
      ] as const) {
        await guest.goto(path);
        await expectCashOnly(guest.page, label);
      }
      await guest.shot('listing pages');
    });

    await ctx.step('The ad page offers no electronic payment', async () => {
      await guest.goto(`/ads/${ad.id}`);
      await expect(guest.page.getByText(ad.title).first()).toBeVisible();
      await expectCashOnly(guest.page, 'ad page, visitor');
      await buyer.goto(`/ads/${ad.id}`);
      await expectCashOnly(buyer.page, 'ad page, buyer');
      await seller.goto(`/ads/${ad.id}`);
      await expectCashOnly(seller.page, 'ad page, owner');
      await guest.shot('ad page');
    });

    await ctx.step('The purchase request page offers no electronic payment', async () => {
      await gotoSignedIn(buyer, `/ads/${ad.id}/buy`);
      await expect(buyer.page.getByRole('button', { name: ctx.tr('orders.deal.send_request') })).toBeVisible();
      await expectCashOnly(buyer.page, 'buy page');
      await buyer.shot('buy page');
    });

    // The ad is reserved for the buyer once the request is accepted, so the order is made after the buy page was seen.
    const deal = await dealAtCheckout(ad, BUYER);
    const orderId = deal.orderId as string;

    await ctx.step('The checkout offers cash only', async () => {
      await gotoSignedIn(buyer, `/checkout/${orderId}`);
      await expect(buyer.page.getByRole('button', { name: ctx.tr('orders.checkout.place_order') })).toBeVisible();
      const methods = buyer.page.locator('input[name="payment_method"]');
      await expect(methods).toHaveCount(1);
      await expect(methods.first()).toHaveValue('cash');
      await expectCashOnly(buyer.page, 'checkout page');
      await buyer.shot('checkout, cash only');
    });

    await checkout(deal);

    for (const [label, person] of [
      ['buyer', buyer],
      ['seller', seller],
    ] as const) {
      await ctx.step(`The order page of the ${label} offers no electronic payment`, async () => {
        await openOrder(person, orderId);
        await expectCashOnly(person.page, `order page, ${label}`);
        await person.shot(`order page, ${label}`);
      });
    }

    await ctx.step('The account pages have no wallet or promotion links and no promote button', async () => {
      for (const [label, person, path] of [
        ['buyer account', buyer, '/account'],
        ['orders', buyer, '/account/orders'],
        ['sales', seller, '/account/orders?role=seller'],
        ['seller ads', seller, '/account/ads'],
        ['seller account', seller, '/account'],
        ['messages', buyer, '/account/messages'],
      ] as const) {
        await gotoSignedIn(person, path);
        await expectCashOnly(person.page, label);
      }
      await seller.shot('seller ads, no promote');
    });

    await ctx.step('The wallet, promotions and promote pages do not exist', async () => {
      for (const [label, person, path] of [
        ['wallet', buyer, '/account/wallet'],
        ['promotions', buyer, '/account/promotions'],
        ['promote', seller, `/account/ads/${ad.id}/promote`],
      ] as const) {
        await person.page.goto(`${WEB_URL}${path}`);
        // The status is not checked: the server answers 200 with the not-found page (see PRODUCT-BUGS.md, bug 4).
        await expect(person.page.getByRole('heading', { name: ctx.tr('errors.not_found_heading') }), label).toBeVisible();
        await expect(person.page, label).toHaveTitle(new RegExp(ctx.tr('errors.not_found_title')));
        await expectCashOnly(person.page, label);
      }
      await seller.shot('promote page is not found');
    });

    await ctx.step('The order is still a plain cash order in the order list', async () => {
      await openOrderFromList(buyer, ad.title, 'buyer');
      expect(orderIdFromUrl(buyer.page)).toBe(orderId);
    });
  },
);
