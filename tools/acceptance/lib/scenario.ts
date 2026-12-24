import fs from 'node:fs';
import path from 'node:path';

import { expect, test, type BrowserContext, type Page, type TestInfo } from '@playwright/test';

import { account, apiAs, type Account, type ApiClient } from './accounts';
import { API_URL, EVIDENCE_DIR, isLocalUrl, isProductionUrl, WEB_URL } from './env';
import { tr, trPattern, type Locale } from './i18n';
import { resetThrottles } from './stack';

export type Device = 'desktop' | 'phone';
export type Axis = 'A' | 'B' | 'C' | 'D' | 'E' | 'F';

export interface Variant {
  locale: Locale;
  device: Device;
  /** Phone width for the layout checks; 390 when left out. */
  width?: number;
}

export interface KnownBug {
  /** Short, plain sentence of what is wrong in the product. */
  summary: string;
  /** Where the bug is written down (a heading of PRODUCT-BUGS.md). */
  note: string;
}

export interface ScenarioMeta {
  /** Stable id such as "A1"; also the prefix of the video file name. */
  id: string;
  axis: Axis;
  /** What a client would call this check, in plain words. */
  titleEn: string;
  titleAr: string;
  /** Defaults to English on desktop and Arabic on a phone. List all four where both widths and languages matter. */
  variants?: Variant[];
  knownBug?: KnownBug;
}

export const DEFAULT_VARIANTS: Variant[] = [
  { locale: 'en', device: 'desktop' },
  { locale: 'ar', device: 'phone' },
];

export const ALL_VARIANTS: Variant[] = [
  { locale: 'en', device: 'desktop' },
  { locale: 'en', device: 'phone' },
  { locale: 'ar', device: 'desktop' },
  { locale: 'ar', device: 'phone' },
];

const VIEWPORTS = {
  desktop: { width: 1440, height: 900 },
  phone: { width: 390, height: 844 },
} as const;

/** Big enough to read the text in the video; the screenshots keep the full size. */
const VIDEO_SIZE = {
  desktop: { width: 1280, height: 800 },
  phone: { width: 390, height: 844 },
} as const;

/** One person on one screen: a browser context with a video, plus an API client for setting data up. */
export class Actor {
  constructor(
    readonly name: string,
    readonly page: Page,
    readonly context: BrowserContext,
    readonly who: Account | null,
    readonly locale: Locale,
    private readonly scenarioCtx: ScenarioContext,
  ) {
    // Only status, path and time are kept (no query, no headers, no bodies), so nothing secret can end up in the evidence.
    page.on('response', (response) => {
      const url = response.url();
      const isApi = url.startsWith(API_URL);
      const isWebAuth = url.startsWith(WEB_URL) && new URL(url).pathname.startsWith('/api/auth/');
      // Photos are plain image requests to the media route; they are listed on whichever local host the signed link names.
      const isMedia = isLocalUrl(url) && new URL(url).pathname.startsWith('/api/v1/media/');
      if (response.status() < 400 || !(isApi || isWebAuth || isMedia)) return;
      const pathName = new URL(url).pathname;
      this.failedResponses.push({ status: response.status(), path: pathName, at: new Date().toISOString() });
      // A photo link answers 404/5xx while its preview is still being made (bug 6); that stays evidence only.
      if (response.status() >= 500 && isApi && !pathName.startsWith('/api/v1/media/')) this.serverErrors.push(`${response.status()} ${pathName}`);
    });
    // A request that never got an answer (reset, aborted, refused) has status 0; images are included on purpose.
    page.on('requestfailed', (request) => {
      const url = request.url();
      if (!isLocalUrl(url)) return;
      // A page the person left (or reloaded) aborts its own requests; that is not a failure.
      if (request.failure()?.errorText === 'net::ERR_ABORTED') return;
      this.failedResponses.push({ status: 0, path: `${new URL(url).pathname} (${request.resourceType()}: ${request.failure()?.errorText ?? 'failed'})`, at: new Date().toISOString() });
    });
    page.on('framenavigated', (frame) => {
      if (frame !== page.mainFrame() || !this.signedIn || this.signingIn) return;
      const landed = new URL(frame.url());
      if (landed.pathname === '/login' && landed.searchParams.has('from')) this.reportSessionLost();
    });
  }

  private signedIn = false;
  private signingIn = false;

  /** After a deliberate sign-out the person is a guest again, so a gate sending them to /login is expected. */
  markSignedOut(): void {
    this.signedIn = false;
  }

  /** 5xx answers of the API (the media route excluded): the API itself broke, which fails the scenario. */
  readonly serverErrors: string[] = [];

  readonly failedResponses: Array<{ status: number; path: string; at: string }> = [];

  /** A signed-in person was sent to /login in the middle of a flow: counted, never hidden. */
  reportSessionLost(): void {
    this.scenarioCtx.sessionLost.push({
      actor: this.name,
      url: this.page.url().replace(/\?.*$/, ''),
      at: new Date().toISOString(),
      recent401s: this.failedResponses.filter((item) => item.status === 401).slice(-5),
      recentFailedAnswers: this.failedResponses.slice(-8),
    });
  }

  get api(): ApiClient {
    if (!this.who) throw new Error(`${this.name} is a guest and has no API client`);
    return apiAs(this.who.key);
  }

  tr(key: string, vars?: Record<string, string | number>): string {
    return tr(this.locale, key, vars);
  }

  async goto(pathName: string): Promise<void> {
    await this.page.goto(`${WEB_URL}${pathName}`);
  }

  /** A page of the API's own server (the staff screens under /admin), not of the web app. */
  async gotoApiPage(pathName: string): Promise<void> {
    await this.page.goto(`${API_URL}${pathName}`);
  }

  /** Signs in through the real sign-in screen (the way a person does). */
  async signIn(options: { from?: string } = {}): Promise<void> {
    if (!this.who) throw new Error('A guest cannot sign in');
    this.signingIn = true;
    await this.goto(options.from ? `/login?from=${encodeURIComponent(options.from)}` : '/login');
    await this.page.locator('input[autocomplete="username"]').fill(this.who.email);
    await this.page.locator('input[type="password"]').fill(this.who.password);
    await this.page.getByRole('button', { name: tr(this.locale, 'auth.login.submit') }).click();
    await expect(this.page).not.toHaveURL(/\/login(\?|$)/);
    this.signingIn = false;
    this.signedIn = true;
  }

  async shot(name: string): Promise<void> {
    await this.scenarioCtx.shot(this, name);
  }

  /** The page must never scroll sideways. */
  async expectNoHorizontalScroll(): Promise<void> {
    await expect
      .poll(() => this.page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), {
        message: 'the page scrolls sideways',
      })
      .toBeLessThanOrEqual(0);
  }
}

export class ScenarioContext {
  readonly actors: Actor[] = [];
  readonly violations: string[] = [];
  /** What the browser refused under a Content Security Policy, from every page and popup. */
  readonly cspViolations: string[] = [];
  /** Uncaught script errors; only the scenarios that ask for it fail on them. */
  readonly pageErrors: string[] = [];
  readonly sessionLost: Array<{ actor: string; url: string; at: string; recent401s: unknown[]; recentFailedAnswers: unknown[] }> = [];
  private shots = 0;

  constructor(
    readonly meta: ScenarioMeta,
    readonly variant: Variant,
    private readonly info: TestInfo,
    private readonly browser: import('@playwright/test').Browser,
  ) {}

  get locale(): Locale {
    return this.variant.locale;
  }

  get isPhone(): boolean {
    return this.variant.device === 'phone';
  }

  tr(key: string, vars?: Record<string, string | number>): string {
    return tr(this.locale, key, vars);
  }

  trPattern(key: string): RegExp {
    return trPattern(this.locale, key);
  }

  /** A person with their own browser and video. `accountKey` null is a guest. */
  async actor(name: string, accountKey: string | null, options: { locale?: Locale; device?: Device } = {}): Promise<Actor> {
    const locale = options.locale ?? this.locale;
    const device = options.device ?? this.variant.device;
    const width = options.device ? undefined : this.variant.width;
    const viewport = width ? { width, height: 844 } : VIEWPORTS[device];
    const context = await this.browser.newContext({
      viewport,
      locale: locale === 'ar' ? 'ar-QA' : 'en-US',
      // A member in Qatar: chat times follow the device, order dates are always in Qatar time.
      timezoneId: 'Asia/Qatar',
      isMobile: device === 'phone',
      hasTouch: device === 'phone',
      recordVideo: { dir: this.info.outputPath(`video-${name}`), size: VIDEO_SIZE[device] },
    });
    await context.addCookies([{ name: 'NEXT_LOCALE', value: locale, url: WEB_URL }]);
    await this.guardOrigins(context);
    await this.watchScripts(name, context);
    const page = await context.newPage();
    const actor = new Actor(name, page, context, accountKey ? account(accountKey) : null, locale, this);
    this.actors.push(actor);
    return actor;
  }

  private async watchScripts(name: string, context: BrowserContext): Promise<void> {
    await context.addInitScript(() => {
      document.addEventListener('securitypolicyviolation', (event) => {
        console.error(`CSP-VIOLATION ${event.violatedDirective} ${event.blockedURI}`);
      });
    });
    context.on('console', (message) => {
      if (message.type() === 'error' && /CSP-VIOLATION|Content Security Policy/.test(message.text())) this.cspViolations.push(`${name}: ${message.text()}`);
    });
    context.on('weberror', (failure) => this.pageErrors.push(`${name}: ${failure.error().message}`));
  }

  /** Only the local stack is reachable; a call to production is aborted and fails the scenario. */
  private async guardOrigins(context: BrowserContext): Promise<void> {
    await context.route('**/*', async (route) => {
      const url = route.request().url();
      if (url.startsWith('data:') || url.startsWith('blob:') || isLocalUrl(url)) return route.continue();
      if (isProductionUrl(url)) this.violations.push(`blocked a request to production: ${new URL(url).hostname}`);
      return route.abort('blockedbyclient');
    });
  }

  serverErrors(): string[] {
    return this.actors.flatMap((actor) => actor.serverErrors.map((item) => `${actor.name}: ${item}`));
  }

  async shot(actor: Actor, name: string): Promise<void> {
    const dir = path.join(EVIDENCE_DIR, 'screenshots');
    fs.mkdirSync(dir, { recursive: true });
    this.shots += 1;
    const file = path.join(dir, `${this.baseName()}__${String(this.shots).padStart(2, '0')}-${slug(name)}.jpg`);
    await actor.page.screenshot({ path: file, type: 'jpeg', quality: 85 });
    await this.info.attach(`screenshot:${name}`, { body: Buffer.from(`screenshots/${path.basename(file)}`), contentType: 'text/plain' });
  }

  step<T>(title: string, body: () => Promise<T>): Promise<T> {
    return test.step(title, body);
  }

  /** A retry starts clean: only the videos and screenshots of the final attempt stay (debug files of a failed attempt are kept as evidence). */
  clearEarlierAttempt(): void {
    for (const folder of ['videos', 'screenshots']) {
      const dir = path.join(EVIDENCE_DIR, folder);
      if (!fs.existsSync(dir)) continue;
      for (const name of fs.readdirSync(dir)) if (name.startsWith(`${this.baseName()}__`)) fs.rmSync(path.join(dir, name));
    }
  }

  baseName(): string {
    return `${this.meta.id}__${this.variant.locale}-${this.variant.device}${this.variant.width ? this.variant.width : ''}`;
  }

  /** For a failed scenario: what each person saw at the end (a picture and the visible text), under evidence/debug. */
  async captureFailure(): Promise<void> {
    const dir = path.join(EVIDENCE_DIR, 'debug');
    fs.mkdirSync(dir, { recursive: true });
    for (const actor of this.actors) {
      const base = path.join(dir, `${this.baseName()}__${slug(actor.name)}`);
      try {
        await actor.page.screenshot({ path: `${base}.png`, timeout: 5000 });
        const text = await actor.page.evaluate(() => document.body.innerText.slice(0, 4000));
        fs.writeFileSync(`${base}.txt`, `${actor.page.url()}\n\n${text}\n`);
      } catch {
        // The page may already be closed; the error of the scenario is what matters.
      }
    }
  }

  /** Saves the failed API calls of every person and reports each "session lost" event as an annotation of the scenario. */
  recordSessionEvidence(): void {
    const failed = this.actors.flatMap((actor) => actor.failedResponses.map((item) => ({ actor: actor.name, ...item })));
    const dir = path.join(EVIDENCE_DIR, 'debug');
    if (failed.length > 0 || this.sessionLost.length > 0) {
      fs.mkdirSync(dir, { recursive: true });
      fs.writeFileSync(
        path.join(dir, `${this.baseName()}__api-failures.json`),
        `${JSON.stringify({ sessionLost: this.sessionLost, failedApiResponses: failed }, null, 2)}\n`,
      );
    }
    if (this.sessionLost.length === 0) return;
    const detail = JSON.stringify({ count: this.sessionLost.length, events: this.sessionLost });
    this.info.annotations.push({ type: 'session-lost', description: detail });
  }

  /** Closes every browser (which finishes the videos) and copies them next to the report. */
  async finish(): Promise<void> {
    const dir = path.join(EVIDENCE_DIR, 'videos');
    fs.mkdirSync(dir, { recursive: true });
    for (const actor of this.actors) {
      const video = actor.page.video();
      await actor.context.close();
      if (!video) continue;
      const target = path.join(dir, `${this.baseName()}__${slug(actor.name)}.webm`);
      await video.saveAs(target);
      // The attachment carries the file name inside the evidence folder, which is what results.json lists.
      await this.info.attach(`video:${actor.name}`, { body: Buffer.from(`videos/${path.basename(target)}`), contentType: 'text/plain' });
    }
  }
}

function slug(text: string): string {
  return text.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
}

/** Declares one acceptance scenario; it runs once per variant, each with its own videos. */
export function scenario(meta: ScenarioMeta, body: (ctx: ScenarioContext) => Promise<void>): void {
  for (const variant of meta.variants ?? DEFAULT_VARIANTS) {
    const label = `${variant.locale.toUpperCase()} ${variant.device === 'phone' ? `phone ${variant.width ?? 390}` : 'desktop 1440'}`;
    const annotation = [
      { type: 'axis', description: meta.axis },
      { type: 'scenario', description: meta.id },
      { type: 'title-en', description: meta.titleEn },
      { type: 'title-ar', description: meta.titleAr },
      { type: 'locale', description: variant.locale },
      { type: 'device', description: variant.device === 'phone' ? String(variant.width ?? 390) : '1440' },
      ...(meta.knownBug ? [{ type: 'known-bug', description: `${meta.knownBug.summary} | ${meta.knownBug.note}` }] : []),
    ];

    test(`${meta.id} · ${meta.titleEn} [${label}]`, { annotation }, async ({ browser }, info) => {
      if (meta.knownBug) test.fail(true, meta.knownBug.summary);
      resetThrottles();
      const ctx = new ScenarioContext(meta, variant, info, browser);
      ctx.clearEarlierAttempt();
      try {
        await body(ctx);
        expect(ctx.violations, 'the scenario must never reach production').toEqual([]);
        expect(ctx.serverErrors(), 'the API must never answer with a server error (5xx)').toEqual([]);
        expect(ctx.cspViolations, 'no page may break its Content Security Policy').toEqual([]);
      } catch (error) {
        await ctx.captureFailure();
        throw error;
      } finally {
        ctx.recordSessionEvidence();
        await ctx.finish();
      }
    });
  }
}

export { expect };
