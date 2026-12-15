import { expect, scenario, ALL_VARIANTS, type Actor, type Variant } from '../lib/scenario';
import { tr } from '../lib/i18n';
import { sqlScalar } from '../lib/stack';

// Axis F: language and layout. Pages are found through the product's own words and the demo data of the stack.

const WIDTHS = [360, 390, 430] as const;
const PHONE_WIDTHS: Variant[] = WIDTHS.flatMap((width) => [
  { locale: 'en' as const, device: 'phone' as const, width },
  { locale: 'ar' as const, device: 'phone' as const, width },
]);

function demoAdId(): string {
  const id = sqlScalar("SELECT id FROM ads WHERE status = 'active' ORDER BY published_at DESC LIMIT 1");
  if (!id) throw new Error('the demo data has no active ad');
  return id;
}

/** Opens a page and waits until something of it is on screen, then checks that it does not scroll sideways. */
async function openAndCheckWidth(actor: Actor, path: string): Promise<void> {
  await actor.goto(path);
  await expect(actor.page.locator('main, h1, h2').first()).toBeVisible();
  await actor.expectNoHorizontalScroll();
}

/** Desktop: the panel opens when the pointer rests on the globe (a click would toggle it shut again). Phone: a tap. */
async function openLanguageMenu(actor: Actor, pageLocale: 'en' | 'ar' = actor.locale): Promise<void> {
  const globe = actor.page.getByRole('button', { name: tr(pageLocale, 'layout.language.label') });
  const desktop = (actor.page.viewportSize()?.width ?? 0) > 760;
  if (desktop) await globe.hover();
  else await globe.click();
  await expect(actor.page.getByRole('group', { name: tr(pageLocale, 'layout.language.title') })).toBeVisible();
}

scenario(
  {
    id: 'F1',
    axis: 'F',
    titleEn: 'Switching between English and Arabic changes the text and the direction, and is remembered',
    titleAr: 'التبديل بين الإنجليزية والعربية يغيّر النص والاتجاه ويُحفظ',
    variants: ALL_VARIANTS,
  },
  async (ctx) => {
    const other = ctx.locale === 'en' ? 'ar' : 'en';
    const visitor = await ctx.actor('visitor', null);
    const html = visitor.page.locator('html');
    const directionOf = (locale: string) => (locale === 'ar' ? 'rtl' : 'ltr');

    await ctx.step('Open the home page in the starting language', async () => {
      await visitor.goto('/');
      await expect(html).toHaveAttribute('lang', ctx.locale);
      await expect(html).toHaveAttribute('dir', directionOf(ctx.locale));
      await visitor.shot('starting language');
    });
    await ctx.step('Open the language menu and choose the other language', async () => {
      await openLanguageMenu(visitor);
      await visitor.page.locator(`button[lang="${other}"]`).click();
    });
    await ctx.step('The page now speaks the other language and its direction follows', async () => {
      await expect(html).toHaveAttribute('lang', other);
      await expect(html).toHaveAttribute('dir', directionOf(other));
      await expect(visitor.page.getByRole('button', { name: tr(other, 'layout.language.label') })).toBeVisible();
      await visitor.shot('other language');
    });
    await ctx.step('The choice survives a reload and a visit to another page', async () => {
      await visitor.page.reload();
      await expect(html).toHaveAttribute('lang', other);
      await visitor.goto('/categories');
      await expect(html).toHaveAttribute('lang', other);
      await expect(html).toHaveAttribute('dir', directionOf(other));
    });
    await ctx.step('Switching back restores the starting language', async () => {
      await visitor.goto('/');
      await openLanguageMenu(visitor, other);
      await visitor.page.locator(`button[lang="${ctx.locale}"]`).click();
      await expect(html).toHaveAttribute('lang', ctx.locale);
    });
  },
);

scenario(
  {
    id: 'F2',
    axis: 'F',
    titleEn: 'In Arabic the pages are laid out right to left',
    titleAr: 'في العربية تُعرض الصفحات من اليمين إلى اليسار',
    variants: [
      { locale: 'ar', device: 'desktop' },
      { locale: 'ar', device: 'phone' },
    ],
  },
  async (ctx) => {
    const visitor = await ctx.actor('visitor', null);
    const adId = demoAdId();

    for (const [name, path] of [
      ['home page', '/'],
      ['search results', '/ads'],
      ['an ad', `/ads/${adId}`],
      ['sign-in page', '/login'],
    ] as const) {
      await ctx.step(`The ${name} is right to left and does not scroll sideways`, async () => {
        await openAndCheckWidth(visitor, path);
        await expect(visitor.page.locator('html')).toHaveAttribute('dir', 'rtl');
        await expect(visitor.page.locator('html')).toHaveAttribute('lang', 'ar');
        await visitor.shot(name);
      });
    }

    await ctx.step('The header is mirrored: the logo is on the right and the tools on the left', async () => {
      await visitor.goto('/');
      const logo = visitor.page.locator('header').getByRole('link', { name: ctx.tr('brand.name') }).first();
      // The header holds a desktop and a phone copy of the bell; only the one on screen counts.
      const tools = visitor.page.locator('header').getByRole('link', { name: ctx.tr('account.nav.notifications') }).locator('visible=true').first();
      await expect(logo).toBeVisible();
      await expect(tools).toBeVisible();
      const width = visitor.page.viewportSize()!.width;
      const logoBox = (await logo.boundingBox())!;
      expect(logoBox.x + logoBox.width / 2, 'the logo sits in the right half').toBeGreaterThan(width / 2);
      const toolsBox = (await tools.boundingBox())!;
      expect(toolsBox.x + toolsBox.width / 2, 'the tools sit in the left half').toBeLessThan(width / 2);
    });
  },
);

scenario(
  {
    id: 'F3',
    axis: 'F',
    titleEn: 'No page scrolls sideways on phones of 360, 390 and 430 pixels',
    titleAr: 'لا توجد صفحة تتحرك أفقيًا على الجوالات بعرض 360 و390 و430',
    variants: PHONE_WIDTHS,
  },
  async (ctx) => {
    const adId = demoAdId();
    const visitor = await ctx.actor('visitor', null);
    const member = await ctx.actor('member', 'f_user');

    for (const [name, path] of [
      ['home page', '/'],
      ['all ads', '/ads'],
      ['an ad', `/ads/${adId}`],
      ['categories', '/categories'],
      ['sign-in page', '/login'],
      ['sign-up page', '/register'],
      ['help centre', '/help'],
    ] as const) {
      await ctx.step(`Public: the ${name} fits the screen`, () => openAndCheckWidth(visitor, path));
    }
    await visitor.shot('public pages checked');

    await ctx.step('Sign in as a member', () => member.signIn());
    for (const [name, path] of [
      ['account', '/account'],
      ['messages', '/account/messages'],
      ['my ads', '/account/ads'],
      ['notifications', '/account/notifications'],
      ['favourites', '/account/favorites'],
      ['orders', '/account/orders'],
    ] as const) {
      await ctx.step(`Signed in: the ${name} page fits the screen`, () => openAndCheckWidth(member, path));
    }
    await member.shot('member pages checked');
  },
);

scenario(
  {
    id: 'F4',
    axis: 'F',
    titleEn: 'On a phone the menu opens and every destination in it can be reached',
    titleAr: 'على الجوال تُفتح القائمة ويمكن الوصول إلى كل وجهة فيها',
    variants: [
      { locale: 'en', device: 'phone', width: 390 },
      { locale: 'ar', device: 'phone', width: 390 },
    ],
  },
  async (ctx) => {
    const member = await ctx.actor('member', 'f_user');
    await ctx.step('Sign in as a member', () => member.signIn());

    const openMenu = async () => {
      await member.page.getByRole('button', { name: ctx.tr('layout.menu.open') }).click();
      await expect(member.page.getByRole('dialog')).toBeVisible();
    };

    await ctx.step('Open the menu on the home page', async () => {
      await member.goto('/');
      await openMenu();
      await member.shot('phone menu open');
    });

    const hrefs = await member.page.getByRole('dialog').locator('nav a[href^="/"]').evaluateAll((links) =>
      links.map((link) => link.getAttribute('href') ?? '').filter((href) => href !== '/post-ad'),
    );
    expect(hrefs.length, 'the menu lists its destinations').toBeGreaterThanOrEqual(6);

    for (const href of hrefs) {
      await ctx.step(`The menu entry ${href} opens its page`, async () => {
        await member.goto('/');
        await openMenu();
        await member.page.getByRole('dialog').locator(`a[href="${href}"]`).click();
        const wanted = new URL(href, 'http://local.invalid').pathname;
        await expect(member.page).toHaveURL((url) => url.pathname === wanted);
        await expect(member.page.getByRole('heading', { name: ctx.tr('errors.not_found_heading') })).toHaveCount(0);
        await member.expectNoHorizontalScroll();
      });
    }

    await ctx.step('The add-ad button of the menu is reachable', async () => {
      await member.goto('/');
      await openMenu();
      await member.page.getByRole('dialog').locator('a[href="/post-ad"]').click();
      await expect(member.page).toHaveURL(/\/post-ad/);
    });
  },
);

