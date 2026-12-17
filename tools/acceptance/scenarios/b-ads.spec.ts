import { signInAdmin } from '../lib/admin';
import {
  addPhotos,
  adminApproveAd,
  adminForceExpire,
  adminRejectAd,
  adStatus,
  chooseCategory,
  createLiveAd,
  createPendingAd,
  expectSearchResult,
  fillAdForm,
  findOwnAd,
  myAdRow,
  openMyAds,
  otherCategoryPath,
  ownAds,
  publishFromForm,
  purchaseRequestStatus,
  reviewHeading,
  sendPurchaseRequest,
  statusPattern,
  uniqueTitle,
  categoryPath,
  chooseFirstOption,
} from '../lib/ads-flows';
import { ALL_VARIANTS, expect, scenario } from '../lib/scenario';

// Axis B: ads. Every scenario has its own seller (b1_seller ... b8_seller) because a seller may submit only a few
// ads a day. b_buyer is the buyer of B6. Staff screens are Arabic and always driven on a desktop.

const BUYER = 'b_buyer';
const REJECT_REASON = 'misleading';
const STAFF_NOTE = 'Staff-only note of the acceptance run';

scenario(
  {
    id: 'B1',
    axis: 'B',
    titleEn: 'A seller posts a complete ad and sends it for review',
    titleAr: 'بائع ينشر إعلاناً كاملاً ويرسله للمراجعة',
    variants: ALL_VARIANTS,
  },
  async (ctx) => {
    const seller = await ctx.actor('seller', 'b1_seller');
    const title = uniqueTitle('Acceptance B1');

    await ctx.step('Sign in as the seller', () => seller.signIn());
    await ctx.step('Fill the whole form: title, category, price, place and two photos', async () => {
      await seller.goto('/post-ad');
      await fillAdForm(seller, { title, photos: 2 });
      await seller.shot('form-filled');
    });
    await ctx.step('Publish and see the "under review" screen', async () => {
      await publishFromForm(seller);
      await seller.shot('under-review');
    });
    await ctx.step('The ad is in My ads, with its photo and an "in review" badge', async () => {
      await openMyAds(seller);
      const row = myAdRow(seller, title);
      await expect(row).toHaveCount(1);
      await expect(row).toContainText(statusPattern(seller, 'pending'));
      await expect(row.locator('img').first()).toBeVisible();
      await seller.shot('my-ads');
    });
    await ctx.step('The seller owns exactly one such ad, and the API says it is waiting for review', async () => {
      const mine = (await ownAds('b1_seller')).filter((ad) => ad.title === title);
      expect(mine).toHaveLength(1);
      expect(mine[0].status).toBe('pending');
    });
  },
);

scenario(
  {
    id: 'B2',
    axis: 'B',
    titleEn: 'A seller saves a draft, comes back, finishes it and publishes',
    titleAr: 'بائع يحفظ مسودة ثم يعود ويكملها وينشرها',
  },
  async (ctx) => {
    const seller = await ctx.actor('seller', 'b2_seller');
    const title = uniqueTitle('Acceptance B2');

    await ctx.step('Sign in and fill the form without photos', async () => {
      await seller.signIn();
      await seller.goto('/post-ad');
      await fillAdForm(seller, { title, photos: 0 });
    });
    await ctx.step('Save it as a draft and see the confirmation', async () => {
      await seller.page.getByRole('button', { name: seller.tr('post_ad.actions.save_draft') }).click();
      await expect(seller.page.getByText(seller.tr('post_ad.toast.draft_saved')).first()).toBeVisible();
      await seller.shot('draft-saved');
    });
    await ctx.step('The draft is listed under Drafts', async () => {
      await openMyAds(seller, 'drafts');
      await expect(myAdRow(seller, title)).toHaveCount(1);
      await expect(myAdRow(seller, title)).toContainText(statusPattern(seller, 'draft'));
    });
    await ctx.step('Open it again: everything typed earlier is still there', async () => {
      await myAdRow(seller, title).getByRole('link', { name: seller.tr('account.my_ads.complete') }).click();
      await expect(seller.page.locator('#post-ad-title')).toHaveValue(title);
      await expect(seller.page.locator('#post-ad-price')).not.toHaveValue('');
      await seller.shot('draft-reopened');
    });
    await ctx.step('Add the photos and publish', async () => {
      await addPhotos(seller, 2);
      await publishFromForm(seller);
    });
    await ctx.step('It is waiting for review, not a draft any more, and there is still one ad with this title', async () => {
      await expect.poll(async () => (await findOwnAd('b2_seller', title))?.status).toBe('pending');
      expect((await ownAds('b2_seller')).filter((ad) => ad.title === title)).toHaveLength(1);
    });
  },
);

scenario(
  {
    id: 'B3',
    axis: 'B',
    titleEn: 'Staff reject an ad with a reason and the owner sees the reason',
    titleAr: 'الإدارة ترفض إعلاناً مع سبب ويرى صاحبه السبب',
  },
  async (ctx) => {
    const ad = await createPendingAd('b3_seller', 'Acceptance B3');
    const staff = await ctx.actor('moderator', 'moderator', { device: 'desktop' });
    const owner = await ctx.actor('owner', 'b3_seller');

    await ctx.step('The moderator opens the ad in the staff screens and rejects it with a reason', async () => {
      await signInAdmin(staff);
      await adminRejectAd(staff, ad.id, REJECT_REASON, STAFF_NOTE);
      await staff.shot('rejected');
    });
    await ctx.step('The API now reports the ad as rejected, with a reason for the owner', async () => {
      await expect.poll(async () => (await findOwnAd('b3_seller', ad.title))?.status).toBe('rejected');
      const mine = await findOwnAd('b3_seller', ad.title);
      expect(mine?.status_reason?.code).toBe(REJECT_REASON);
      expect(mine?.status_reason?.label).toBeTruthy();
    });
    await ctx.step('The owner sees "Rejected" and the reason in My ads, and not the staff note', async () => {
      await owner.signIn();
      await openMyAds(owner);
      const row = myAdRow(owner, ad.title);
      await expect(row).toContainText(statusPattern(owner, 'rejected'));
      // The reason in the language of the page, as the website asks for it.
      const reason = (await findOwnAd('b3_seller', ad.title, ctx.locale))?.status_reason?.label ?? '';
      expect(reason, 'the server gives a reason in the page language').toBeTruthy();
      await expect(row).toContainText(reason);
      await expect(row).not.toContainText(STAFF_NOTE);
      await owner.shot('owner-sees-reason');
    });
  },
);

scenario(
  {
    id: 'B4',
    axis: 'B',
    titleEn: 'The owner fixes a rejected ad, resubmits, staff approve and a guest finds it',
    titleAr: 'صاحب الإعلان يصلح إعلاناً مرفوضاً ويعيد إرساله فيعتمده الفريق ويجده الزائر',
  },
  async (ctx) => {
    const ad = await createPendingAd('b4_seller', 'Acceptance B4');
    const staff = await ctx.actor('moderator', 'moderator', { device: 'desktop' });
    const owner = await ctx.actor('owner', 'b4_seller');
    const guest = await ctx.actor('guest', null);

    await ctx.step('Staff reject the ad', async () => {
      await signInAdmin(staff);
      await adminRejectAd(staff, ad.id, REJECT_REASON, STAFF_NOTE);
      await expect.poll(async () => (await findOwnAd('b4_seller', ad.title))?.status).toBe('rejected');
    });
    await ctx.step('The owner opens the rejected ad, improves the text and adds a photo', async () => {
      await owner.signIn();
      await owner.goto(`/account/ads/${ad.id}/edit`);
      await expect(owner.page.locator('#post-ad-title')).toHaveValue(ad.title);
      await owner.page.locator('#post-ad-description').fill(`${ad.title}. Fixed after the review: accurate description, pickup only.`);
      await addPhotos(owner, 1);
      await owner.shot('rejected-ad-fixed');
    });
    await ctx.step('The owner sends it for review again', async () => {
      await publishFromForm(owner);
      await expect.poll(async () => (await findOwnAd('b4_seller', ad.title))?.status).toBe('pending');
    });
    await ctx.step('The moderator approves it', async () => {
      await adminApproveAd(staff, ad.id);
      await expect.poll(async () => adStatus('b4_seller', ad.id)).toBe('active');
    });
    await ctx.step('A guest finds the ad by searching for its title', async () => {
      await expectSearchResult(guest, ad.title, true);
      await guest.shot('found-in-search');
    });
    await ctx.step('A guest opens the ad page directly', async () => {
      await guest.goto(`/ads/${ad.id}`);
      await expect(guest.page.getByRole('heading', { name: ad.title })).toBeVisible();
      await guest.shot('ad-page');
    });
  },
);

scenario(
  {
    id: 'B5',
    axis: 'B',
    titleEn: 'The owner edits a live ad and the public page shows the change',
    titleAr: 'صاحب الإعلان يعدّل إعلاناً منشوراً وتظهر التعديلات للجميع',
  },
  async (ctx) => {
    const ad = await createLiveAd('b5_seller', 'Acceptance B5', 500);
    const owner = await ctx.actor('owner', 'b5_seller');
    const guest = await ctx.actor('guest', null);

    await ctx.step('The owner opens the live ad for editing and changes the price', async () => {
      await owner.signIn();
      await owner.goto(`/account/ads/${ad.id}/edit`);
      await expect(owner.page.locator('#post-ad-title')).toHaveValue(ad.title);
      await owner.page.locator('#post-ad-price').fill('777');
      await owner.shot('price-edited');
    });
    await ctx.step('Save the changes and come back to My ads, where the ad is still active', async () => {
      await owner.page.getByRole('button', { name: owner.tr('post_ad.actions.save_changes') }).click();
      await expect(owner.page).toHaveURL(/\/account\/ads(\?|$)/);
      await expect(myAdRow(owner, ad.title)).toContainText(statusPattern(owner, 'active'));
    });
    await ctx.step('A guest sees the new price on the public page', async () => {
      await expect(async () => {
        await guest.goto(`/ads/${ad.id}`);
        await expect(guest.page.getByRole('main')).toContainText(/777|٧٧٧/, { timeout: 4_000 });
      }).toPass({ timeout: 60_000, intervals: [2_000, 4_000] });
      await guest.shot('public-page-new-price');
    });
  },
);

scenario(
  {
    id: 'B6',
    axis: 'B',
    titleEn: 'The owner marks an ad as sold: the page shows it, listings drop it, the buyer is told',
    titleAr: 'صاحب الإعلان يحدده كمباع فتظهر الحالة ويختفي من القوائم ويُبلَّغ المشتري',
  },
  async (ctx) => {
    const ad = await createLiveAd('b6_seller', 'Acceptance B6', 500);
    const request = await sendPurchaseRequest(BUYER, ad.id);
    const owner = await ctx.actor('owner', 'b6_seller');
    const guest = await ctx.actor('guest', null);
    const buyer = await ctx.actor('buyer', BUYER);

    await ctx.step('The owner marks the ad as sold and confirms the question', async () => {
      await owner.signIn();
      await openMyAds(owner);
      await myAdRow(owner, ad.title).getByRole('button', { name: owner.tr('ads.actions.mark_sold') }).click();
      const dialog = owner.page.getByRole('dialog');
      await expect(dialog).toContainText(owner.tr('ads.actions.mark_sold_confirm_body'));
      await owner.shot('mark-sold-question');
      await dialog.getByRole('button', { name: owner.tr('ads.actions.mark_sold_confirm') }).click();
      await expect(owner.page.getByText(owner.tr('ads.actions.mark_sold_success')).first()).toBeVisible();
    });
    await ctx.step('My ads shows the ad as sold', async () => {
      await expect(myAdRow(owner, ad.title)).toContainText(statusPattern(owner, 'sold'));
    });
    await ctx.step('A guest sees the sold state on the ad page, without the buy buttons', async () => {
      await expect(async () => {
        await guest.goto(`/ads/${ad.id}`);
        await expect(guest.page.getByText(guest.tr('ads.status.sold'), { exact: true }).first()).toBeVisible({ timeout: 4_000 });
      }).toPass({ timeout: 60_000, intervals: [2_000, 4_000] });
      await expect(guest.page.getByRole('button', { name: guest.tr('ads.actions.buy_now') })).toHaveCount(0);
      await guest.shot('sold-page');
    });
    await ctx.step('The ad is no longer in the search results', async () => {
      await expectSearchResult(guest, ad.title, false);
    });
    await ctx.step('The buyer was told: the purchase request is closed in the chat', async () => {
      await expect.poll(() => purchaseRequestStatus(request.id)).toBe('cancelled');
      await buyer.signIn();
      await buyer.goto(`/account/messages?c=${request.conversationId}`);
      await expect(buyer.page.getByText(buyer.tr('orders.card.outcome.request_cancelled')).first()).toBeVisible();
      await buyer.shot('buyer-request-closed');
    });
  },
);

scenario(
  {
    id: 'B7',
    axis: 'B',
    titleEn: 'An ad that expires shows as expired and the owner renews it',
    titleAr: 'إعلان تنتهي صلاحيته يظهر كمنتهٍ ويجدده صاحبه',
  },
  async (ctx) => {
    // Expiry is reached through the staff "force expire" action (admin route ads.force-expire): waiting 30 days or
    // editing the database would not be the product's own path.
    const ad = await createLiveAd('b7_seller', 'Acceptance B7', 500);
    const staff = await ctx.actor('moderator', 'moderator', { device: 'desktop' });
    const owner = await ctx.actor('owner', 'b7_seller');

    await ctx.step('The moderator ends the validity of the ad from the staff screens', async () => {
      await signInAdmin(staff);
      await adminForceExpire(staff, ad.id);
      await staff.shot('force-expired');
    });
    await ctx.step('The owner sees the ad under Expired', async () => {
      await expect.poll(async () => adStatus('b7_seller', ad.id)).toBe('expired');
      await owner.signIn();
      await openMyAds(owner, 'expired');
      const row = myAdRow(owner, ad.title);
      await expect(row).toContainText(statusPattern(owner, 'expired'));
      await owner.shot('expired');
    });
    await ctx.step('The owner renews it and it is active again', async () => {
      await myAdRow(owner, ad.title).getByRole('button', { name: owner.tr('ads.actions.renew') }).click();
      await expect(owner.page.getByText(owner.tr('ads.actions.renew_success')).first()).toBeVisible();
      await expect.poll(async () => adStatus('b7_seller', ad.id)).toBe('active');
      await openMyAds(owner, 'active');
      await expect(myAdRow(owner, ad.title)).toContainText(statusPattern(owner, 'active'));
      await owner.shot('renewed');
    });
  },
);

scenario(
  {
    id: 'B8',
    axis: 'B',
    titleEn: 'Pressing publish twice or reloading never creates a second ad',
    titleAr: 'الضغط على النشر مرتين أو إعادة تحميل الصفحة لا ينشئ إعلاناً مكرراً',
  },
  async (ctx) => {
    const seller = await ctx.actor('seller', 'b8_seller');
    const title = uniqueTitle('Acceptance B8');

    await ctx.step('Fill the form and accept the terms', async () => {
      await seller.signIn();
      await seller.goto('/post-ad');
      await fillAdForm(seller, { title, photos: 1 });
      await publishFromForm(seller, { confirm: false });
    });
    await ctx.step('Double-click "Confirm & Publish"', async () => {
      await seller.page.getByRole('button', { name: seller.tr('post_ad.actions.confirm_publish') }).dblclick();
      await expect(reviewHeading(seller)).toBeVisible();
    });
    await ctx.step('Reload the screen and open My ads: once the list is drawn, the ad is there exactly once', async () => {
      await seller.page.reload();
      await openMyAds(seller);
      await expect(myAdRow(seller, title).first()).toBeVisible();
      await expect(myAdRow(seller, title)).toHaveCount(1);
    });
    await ctx.step('The API list, read after the screen is drawn, also holds the ad exactly once', async () => {
      expect((await ownAds('b8_seller')).filter((ad) => ad.title === title)).toHaveLength(1);
      await seller.shot('one-ad-only');
    });
  },
);

scenario(
  {
    id: 'B9',
    axis: 'B',
    titleEn: 'Changing the category keeps the form usable and empty fields get clear messages',
    titleAr: 'تغيير التصنيف يُبقي النموذج صالحاً وتظهر رسائل واضحة للحقول الفارغة',
  },
  async (ctx) => {
    const seller = await ctx.actor('seller', 'b_seller');
    const title = uniqueTitle('Acceptance B9');

    await ctx.step('Sign in and press "Add Ads" on an empty form', async () => {
      await seller.signIn();
      await seller.goto('/post-ad');
      await seller.page.getByRole('button', { name: seller.tr('post_ad.actions.add_ads') }).click();
    });
    await ctx.step('Every required field says what is missing, in this language', async () => {
      for (const key of ['title_required', 'category_required', 'description_required', 'price_required', 'location_required', 'photos_required']) {
        await expect(seller.page.getByText(seller.tr(`post_ad.errors.${key}`)).first()).toBeVisible();
      }
      await seller.shot('empty-form-errors');
    });
    await ctx.step('A title that is too short gets its own message', async () => {
      await seller.page.locator('#post-ad-title').fill('abc');
      await seller.page.getByRole('button', { name: seller.tr('post_ad.actions.add_ads') }).click();
      await expect(seller.page.getByText(seller.tr('post_ad.errors.title_min')).first()).toBeVisible();
    });
    await ctx.step('Choose a category, then change it to another one', async () => {
      await seller.page.locator('#post-ad-title').fill(title);
      await chooseCategory(seller, await categoryPath(seller.locale));
      await chooseCategory(seller, await otherCategoryPath(seller.locale));
    });
    await ctx.step('The form still works: the new category is shown, the typed title stayed and the old errors are gone', async () => {
      const newPath = await otherCategoryPath(seller.locale);
      await expect(seller.page.locator('#post-ad-categoryId')).toHaveText(newPath.join(' > '));
      await expect(seller.page.locator('#post-ad-title')).toHaveValue(title);
      await seller.page.locator('#post-ad-description').fill(`${title}. Typed after the category change.`);
      await seller.page.locator('#post-ad-price').fill('123');
      await chooseFirstOption(seller.page, seller.page.locator('#post-ad-locationId'));
      for (const key of ['title_required', 'title_min', 'category_required', 'description_required', 'price_required', 'location_required']) {
        await expect(seller.page.getByText(seller.tr(`post_ad.errors.${key}`))).toHaveCount(0);
      }
      await expect(seller.page.getByText(seller.tr('post_ad.errors.photos_required')).first()).toBeVisible();
      await seller.shot('form-after-category-change');
    });
  },
);
