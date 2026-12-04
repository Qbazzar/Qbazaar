// The public read paths as visitors walk them: the home feed, a category with
// filters, a keyword search, a listing and a seller's page (OPS-18.17).
//
//   k6 run -e BASE_URL=https://api.staging.example -e PROFILE=load mix.js
//
// Each VU is an anonymous visitor. Every iteration picks one journey by weight
// (WEIGHTS="home:25,category:25,search:20,ad:20,seller:10") and pauses between
// its steps (THINK_MIN..THINK_MAX seconds). Smoke runs take every journey and
// every branch in turn, so one short run touches every endpoint.
//
// Signed in: when LOAD_EMAIL and LOAD_PASSWORD hold a STAGING account (passed
// with -e or the environment, never written to a file), setup() signs in once
// and a second scenario (SIGNED_IN_SHARE of the VUs, default 0.1) reads the
// account pages with that token; teardown() signs out. Without them only the
// public scenario runs.
//
// One load generator is one IP: raise API_GUEST_REQUESTS_PER_MINUTE,
// SEARCH_REQUESTS_PER_MINUTE (and API_REQUESTS_PER_MINUTE for the signed-in
// scenario) on staging first, or the rate limiter answers instead of the
// server. Every 429 is counted in rate_limited, whose threshold is zero.

import http from 'k6/http';
import { check, fail, group, sleep } from 'k6';
import exec from 'k6/execution';
import { Counter } from 'k6/metrics';
import { BASE_URL } from './lib/config.js';
import { SMOKE, journeyScenario, p95, stageTags, stageThresholds, thinkSeconds } from './lib/profiles.js';

const SEARCH_TERMS = (__ENV.SEARCH_TERMS || 'سيارة,تويوتا,شقة للايجار,ايفون,iphone 15,samsung,لابتوب,كنب,دراجة,iphnoe,toyta,ساعة')
  .split(',')
  .map((term) => term.trim())
  .filter(Boolean);
const SORTS = ['latest', 'price_asc', 'price_desc', 'most_viewed'];
const CONDITIONS = ['new', 'like_new', 'used'];
const PRICE_BANDS = [
  [0, 500],
  [500, 2000],
  [2000, 10000],
  [10000, 100000],
];
const FEED_PAGES = Number(__ENV.FEED_PAGES || 20);
const SIGNED_IN = Boolean(__ENV.LOAD_EMAIL && __ENV.LOAD_PASSWORD);
// Seven visitors in ten use the site in Arabic; fixed per VU.
const LOCALE = __ENV.LOCALE || (Math.random() < 0.7 ? 'ar' : 'en');

const rateLimited = new Counter('rate_limited');

const VUS = Number(__ENV.VUS || 200);
const scenarios = { visitors: journeyScenario('visit', { vus: VUS, smokeVus: 2, smokeIterations: 10 }) };
if (SIGNED_IN) {
  scenarios.members = journeyScenario('member', {
    vus: VUS,
    share: Number(__ENV.SIGNED_IN_SHARE || 0.1),
    smokeVus: 1,
    smokeIterations: 2,
  });
}

const ENDPOINT_P95 = {
  home: 500,
  categories: 300,
  category: 400,
  listing: 600,
  listing_filtered: 800,
  suggestions: 250,
  search: 500,
  search_filtered: 600,
  ad: 400,
  similar: 500,
  view: 300,
  seller_profile: 400,
  seller_ads: 500,
  seller_reviews: 400,
  companies: 500,
  ...(SIGNED_IN
    ? { me: 300, account_summary: 400, unread: 250, notifications_unread: 250, favorites: 500, conversations: 500, home_member: 600 }
    : {}),
};

const thresholds = {
  http_req_failed: ['rate<0.01'],
  checks: ['rate>0.99'],
  rate_limited: ['count<1'],
  ...stageThresholds('http_req_duration', p95(800)),
  ...stageThresholds('http_req_failed', 'rate<0.01'),
};
Object.keys(ENDPOINT_P95).forEach((name) => {
  thresholds[`http_req_duration{name:${name}}`] = [p95(ENDPOINT_P95[name])];
});

export const options = {
  scenarios,
  thresholds,
  setupTimeout: '2m',
};

function baseParams(name, token) {
  const headers = { Accept: 'application/json', 'Accept-Language': LOCALE };
  if (token) {
    headers.Authorization = `Bearer ${token}`;
  }
  return { headers, tags: { name } };
}

// Inside a scenario: the same, plus the stress stage.
function params(name, token) {
  const base = baseParams(name, token);
  return { ...base, tags: stageTags(base.tags) };
}

function record(res, name, expected = 200) {
  if (res.status === 429) {
    rateLimited.add(1);
  }
  check(res, { [`${name} ${expected}`]: (r) => r.status === expected });
  return res;
}

function get(path, name, token) {
  return record(http.get(`${BASE_URL}${path}`, params(name, token)), name);
}

function idsOf(res) {
  if (res.status !== 200) {
    return [];
  }
  const ids = res.json('data.#.id');
  return Array.isArray(ids) ? ids : [];
}

function pick(list) {
  return list[Math.floor(Math.random() * list.length)];
}

// Smoke runs take every optional branch, so each endpoint gets a request.
function chance(probability) {
  return SMOKE || Math.random() < probability;
}

function think() {
  sleep(thinkSeconds());
}

// A browser session id, as the web sends with each view (X-Session-Id).
const SESSION_ID = `k6-${__VU}-${Date.now().toString(36)}`;

// The listing page: the ad, the similar ones and the view the web records.
function openAd(id) {
  const ad = get(`/api/v1/ads/${id}`, 'ad');
  get(`/api/v1/ads/${id}/similar`, 'similar');
  const view = params('view');
  view.headers['X-Session-Id'] = SESSION_ID;
  record(http.post(`${BASE_URL}/api/v1/ads/${id}/view`, null, view), 'view', 204);
  return ad;
}

function filterQuery() {
  const query = [`sort=${pick(SORTS)}`];
  if (chance(0.5)) {
    const [min, max] = pick(PRICE_BANDS);
    query.push(`price_min=${min}`, `price_max=${max}`);
  }
  if (chance(0.4)) {
    query.push(`condition=${pick(CONDITIONS)}`);
  }
  if (chance(0.3)) {
    query.push(`page=${2 + Math.floor(Math.random() * 3)}`);
  }
  return query.join('&');
}

const journeys = {
  home(data) {
    group('home', () => {
      get('/api/v1/home', 'home');
      get('/api/v1/categories/main', 'categories');
    });
    think();
    if (chance(0.5)) {
      openAd(pick(data.adIds));
    }
  },

  category(data) {
    const category = pick(data.categories);
    let ids = [];
    group('category', () => {
      get(`/api/v1/categories/${category.slug}`, 'category');
      ids = idsOf(get(`/api/v1/ads?category_id=${category.id}&sort=latest`, 'listing'));
    });
    think();
    const filtered = idsOf(get(`/api/v1/ads?category_id=${category.id}&${filterQuery()}`, 'listing_filtered'));
    think();
    const candidates = filtered.length > 0 ? filtered : ids;
    if (candidates.length > 0) {
      openAd(pick(candidates));
    }
  },

  search(data) {
    const term = pick(SEARCH_TERMS);
    const prefix = term.slice(0, Math.max(2, Math.ceil(term.length / 2)));
    let ids = [];
    group('search', () => {
      get(`/api/v1/search/suggestions?q=${encodeURIComponent(prefix)}`, 'suggestions');
      ids = idsOf(get(`/api/v1/search?q=${encodeURIComponent(term)}&page=1&per_page=20`, 'search'));
    });
    think();
    if (chance(0.5)) {
      const category = pick(data.categories);
      const refined = idsOf(
        get(`/api/v1/search?q=${encodeURIComponent(term)}&category_slug=${category.slug}&${filterQuery()}`, 'search_filtered'),
      );
      ids = refined.length > 0 ? refined : ids;
      think();
    }
    if (ids.length > 0) {
      openAd(pick(ids));
    }
  },

  ad() {
    const page = 1 + Math.floor(Math.random() * FEED_PAGES);
    const ids = idsOf(get(`/api/v1/ads?page=${page}`, 'listing'));
    think();
    if (ids.length > 0) {
      openAd(pick(ids));
    }
  },

  seller(data) {
    const ad = openAd(pick(data.adIds));
    const sellerId = ad.status === 200 ? ad.json('data.user.id') : null;
    think();
    if (sellerId) {
      group('seller', () => {
        const pages = [
          ['seller_profile', `/api/v1/users/${sellerId}/public-profile`],
          ['seller_ads', `/api/v1/users/${sellerId}/ads`],
          ['seller_reviews', `/api/v1/users/${sellerId}/reviews`],
        ];
        // The seller page loads its three parts in parallel, as the web does.
        const responses = http.batch(pages.map(([name, path]) => ['GET', `${BASE_URL}${path}`, null, params(name)]));
        responses.forEach((res, index) => record(res, pages[index][0]));
      });
      think();
    }
    if (chance(0.2)) {
      get('/api/v1/companies', 'companies');
    }
  },
};

const weights = (__ENV.WEIGHTS || 'home:25,category:25,search:20,ad:20,seller:10').split(',').map((entry) => {
  const [name, weight] = entry.split(':');
  if (!journeys[name.trim()] || !(Number(weight) >= 0)) {
    throw new Error(`WEIGHTS entries look like "search:20" with a journey of ${Object.keys(journeys).join(', ')}; got "${entry}"`);
  }
  return [name.trim(), Number(weight)];
});
const totalWeight = weights.reduce((sum, [, weight]) => sum + weight, 0);
if (totalWeight <= 0) {
  throw new Error('WEIGHTS must give at least one journey a weight above 0');
}

function nextJourney() {
  if (SMOKE) {
    return weights[exec.scenario.iterationInTest % weights.length][0];
  }
  let roll = Math.random() * totalWeight;
  for (const [name, weight] of weights) {
    roll -= weight;
    if (roll < 0) {
      return name;
    }
  }
  return weights[weights.length - 1][0];
}

function signIn() {
  const res = http.post(
    `${BASE_URL}/api/v1/auth/login`,
    JSON.stringify({ identifier: __ENV.LOAD_EMAIL, password: __ENV.LOAD_PASSWORD }),
    { headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, tags: { name: 'login' } },
  );
  if (res.status === 202) {
    fail('Sign-in asked for a new-device check: turn AUTH_NEW_DEVICE_CHECK_ENABLED off on staging (DOCS/LOAD-TEST.md).');
  }
  const token = res.status === 200 ? res.json('data.tokens.access_token') : null;
  if (!token) {
    fail(`Sign-in with LOAD_EMAIL failed (HTTP ${res.status}); use a staging account that signs in with a password.`);
  }
  return token;
}

// The pools every VU draws from: the main categories and a few pages of live listings.
export function setup() {
  const categoriesRes = http.get(`${BASE_URL}/api/v1/categories/main`, baseParams('setup'));
  const categories = (categoriesRes.status === 200 ? categoriesRes.json('data') || [] : []).map((category) => ({
    id: category.id,
    slug: category.slug,
  }));

  let adIds = [];
  for (let page = 1; page <= 3; page += 1) {
    adIds = adIds.concat(idsOf(http.get(`${BASE_URL}/api/v1/ads?page=${page}`, baseParams('setup'))));
  }

  if (categories.length === 0 || adIds.length === 0) {
    fail(`No categories (HTTP ${categoriesRes.status}) or no live listings at ${BASE_URL}: seed staging first (DOCS/LOAD-TEST.md).`);
  }

  return { categories, adIds, token: SIGNED_IN ? signIn() : null };
}

export function visit(data) {
  journeys[nextJourney()](data);
}

export function member(data) {
  group('member', () => {
    get('/api/v1/me', 'me', data.token);
    get('/api/v1/account/summary', 'account_summary', data.token);
    get('/api/v1/conversations/unread-count', 'unread', data.token);
    get('/api/v1/account/notifications/unread-count', 'notifications_unread', data.token);
  });
  think();
  get('/api/v1/account/favorites', 'favorites', data.token);
  get('/api/v1/conversations', 'conversations', data.token);
  think();
  get('/api/v1/home', 'home_member', data.token);
  think();
}

export function teardown(data) {
  if (data && data.token) {
    http.post(`${BASE_URL}/api/v1/auth/logout`, null, baseParams('logout', data.token));
  }
}
