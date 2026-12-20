// Browser lifecycle: deterministic contexts, demo login and the localhost CORS harness.
const { chromium } = require('playwright');
const { buildConfig } = require('./config');
const { createProxyHandler } = require('./proxy');
const { serveReferenceScripts } = require('./referenceScripts');
const { watchContext } = require('./netlog');

const FREEZE_CSS = '*{caret-color:transparent !important}';

// Chrome draws text with LCD (subpixel) antialiasing only where the text sits on an opaque, uncomposited layer, so
// the same glyphs came out with colour fringes on one side and in grey on the other (the header's Login button).
// Grey antialiasing on both sides leaves the crops comparing the glyphs, not the layer they were painted on.
const CHROME_ARGS = ['--disable-lcd-text'];

async function launch(config) {
  return chromium.launch({ channel: config.chromeChannel, args: CHROME_ARGS });
}

/** Relaunches Chrome when it went away mid-run (killed or crashed), so the next page or group still runs. */
async function ensureBrowser(env) {
  if (env.browser.isConnected()) return;
  console.log('(chrome went away, relaunching)');
  env.browser = await launch(env.config);
}

async function proxyApiWithCors(context, config) {
  const origin = new URL(config.target).origin;
  const cors = {
    'access-control-allow-origin': origin,
    'access-control-allow-credentials': 'true',
    'access-control-allow-headers': '*',
    'access-control-allow-methods': 'GET,POST,PUT,PATCH,DELETE,OPTIONS',
  };
  await context.route(`${config.apiOrigin}/**`, createProxyHandler(cors));
}

// prefers-reduced-motion stays OFF: motion is under test.
async function newContext(browser, config, { width, height }, { side, storageState, locale, signedIn }) {
  const context = await browser.newContext({
    viewport: { width, height },
    deviceScaleFactor: 1,
    reducedMotion: 'no-preference',
    storageState: side === 'target' ? storageState : undefined,
  });
  if (side === 'target') {
    // Without the cookie the site answers in Arabic (its default locale).
    await context.addCookies([{ name: 'NEXT_LOCALE', value: locale, url: config.target }]);
    if (config.localTarget) await proxyApiWithCors(context, config);
  } else {
    await serveReferenceScripts(context);
    // The prototype draws Login and Sign Up in its header until its demo auth flag is set (mobilemenu.js guestHeader).
    if (signedIn) await context.addInitScript(() => localStorage.setItem('qbAuth', '1'));
  }
  watchContext(context, side);
  await context.addInitScript((css) => {
    const style = document.createElement('style');
    style.textContent = css;
    document.addEventListener('DOMContentLoaded', () => document.head.appendChild(style));
  }, FREEZE_CSS);
  return context;
}

async function waitForSettled(page, quietMs = 500, maxMs = 15000) {
  await page.evaluate(() => document.fonts.ready);
  await page.evaluate(({ quietMs, maxMs }) => new Promise((resolve) => {
    let timer = setTimeout(done, quietMs);
    const limit = setTimeout(done, maxMs);
    const observer = new MutationObserver(() => { clearTimeout(timer); timer = setTimeout(done, quietMs); });
    observer.observe(document.documentElement, { subtree: true, childList: true, attributes: true });
    function done() { observer.disconnect(); clearTimeout(limit); clearTimeout(timer); resolve(); }
  }), { quietMs, maxMs });
}

// Lazy sections only render after a scroll pass.
async function scrollThrough(page) {
  await page.evaluate(async () => {
    const step = Math.max(400, innerHeight * 0.8);
    for (let y = 0; y < document.body.scrollHeight; y += step) { scrollTo(0, y); await new Promise((r) => setTimeout(r, 120)); }
    scrollTo(0, 0);
  });
}

async function open(page, url, { scroll = true } = {}) {
  const response = await page.goto(url, { waitUntil: 'load', timeout: 180000 });
  await page.waitForTimeout(1500);
  if (scroll) await scrollThrough(page);
  await waitForSettled(page);
  await page.waitForTimeout(300);
  return { status: response ? response.status() : 0, url: page.url() };
}

/**
 * A target context for ad-hoc probes and scripts, set up like the gate's own: NEXT_LOCALE (English unless asked),
 * the CORS harness for a localhost target, DPR 1. Usage: `await targetContext(browser, { target: 'https://qbazaar.qa' })`.
 */
function targetContext(browser, { target, locale = 'en', viewport = { width: 1440, height: 900 }, storageState } = {}) {
  const config = buildConfig(['--target', target], {});
  return newContext(browser, config, viewport, { side: 'target', storageState, locale });
}

/** Signs the demo account in once; returns its storage state, or null without credentials or when the login fails. */
async function loginDemo(browser, config) {
  if (!config.demo) return null;
  const { email, password } = config.demo;
  const context = await newContext(browser, config, config.viewports[0], { side: 'target', locale: 'en' });
  const page = await context.newPage();
  await open(page, `${config.target}/login`, { scroll: false });
  await page.fill('input[type=email], input[name=identifier], input[name=email], input[name=login]', email);
  await page.fill('input[type=password]', password);
  await Promise.all([
    page.waitForURL((u) => !/\/login/.test(u.toString()), { timeout: 120000 }).catch(() => {}),
    page.click('button[type=submit]'),
  ]);
  await page.waitForTimeout(3000);
  const signedIn = !new URL(page.url()).pathname.startsWith('/login');
  const state = signedIn ? await context.storageState() : null;
  await context.close();
  return state;
}

module.exports = { launch, ensureBrowser, newContext, targetContext, open, loginDemo, waitForSettled, FREEZE_CSS, CHROME_ARGS };
