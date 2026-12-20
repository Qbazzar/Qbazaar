// Capacity run: one scenario climbs step by step until it breaks (issue #191).
//
//   k6 run -e SCENARIO=feed|search|chat|upload -e BASE_URL=http://127.0.0.1 ... capacity.js
//
// Each step holds one level for STEP_SECONDS (default 70). The summary
// (`<SCENARIO>-breakpoint.json` in OUT_DIR) lists p95, p99, requests and
// failures per step and the first step that breaks its targets: a p95 above
// the target, or more than 1% failures. DOCS/LOAD-TEST.md, "Capacity run".
//
//   feed    levels = visitors per second, each: home, one feed page, one ad
//   search  levels = visitors per second, each: suggestions and a search
//   chat    levels = messages per second; sockets grow with them (SOCKETS_MAX
//           at the last step), each subscribed to its user and conversation
//   upload  levels = photo batches per second (IMAGES_PER_BATCH photos each)
//
// chat and upload need USERS_FILE (qbazaar:load-users); chat needs REVERB_KEY
// and WS_URL; upload needs IMAGE_FILE. RATES replaces the levels.

import http from 'k6/http';
import ws from 'k6/ws';
import { check, sleep } from 'k6';
import exec from 'k6/execution';
import { Counter, Rate, Trend } from 'k6/metrics';
import { BASE_URL, headers, nextUser, pick, requireUsers } from './lib/config.js';
import { refuseProduction } from './lib/target.js';
import { buildReport, currentStep, stepOfMoment, stepStages, stepThresholds, textSummary } from './lib/breakpoint.js';

const SCENARIO = __ENV.SCENARIO;
const STEP_SECONDS = Number(__ENV.STEP_SECONDS || 70);
const OUT_DIR = __ENV.OUT_DIR || '/out';
const MAX_VUS = Number(__ENV.MAX_VUS || 1500);

const DEFAULT_LEVELS = {
  feed: '5,10,20,30,40,60,80,100,130,160',
  search: '5,10,20,30,40,60,80,100,130,160',
  chat: '5,10,20,40,60,80,100,130,160,200',
  upload: '1,2,3,4,5,6,8,10,12,15',
};
const UNITS = { feed: 'visitors/s', search: 'visitors/s', chat: 'messages/s', upload: 'batches/s' };

if (!DEFAULT_LEVELS[SCENARIO]) {
  throw new Error('Set SCENARIO to feed, search, chat or upload');
}

const LEVELS = (__ENV.RATES || DEFAULT_LEVELS[SCENARIO]).split(',').map(Number);
const TOTAL_SECONDS = LEVELS.length * STEP_SECONDS + 10;

const wsFailed = new Rate('ws_failed');
const delivery = new Trend('chat_delivery_ms', true);
const delivered = new Counter('chat_delivered');

function requestSeries(name, p95Max) {
  return {
    label: name,
    trend: { metric: 'http_req_duration', tags: `name:${name}` },
    rate: { metric: 'http_req_failed', tags: `name:${name}` },
    count: { metric: 'http_reqs', tags: `name:${name}` },
    collapse: true,
    p95Max,
  };
}

// What each scenario measures, with the p95 target in ms (the targets of mix.js, search.js, chat.js and upload.js).
const SERIES = {
  feed: [requestSeries('home', 500), requestSeries('feed', 500), requestSeries('ad', 400)],
  search: [requestSeries('suggestions', 200), requestSeries('search', 400)],
  chat: [
    requestSeries('send', 500),
    {
      label: 'delivery',
      trend: { metric: 'chat_delivery_ms', tags: '' },
      count: { metric: 'chat_delivered', tags: '' },
      p95Max: 1500,
      relaxable: true,
    },
    { label: 'socket', rate: { metric: 'ws_failed', tags: '' } },
  ],
  upload: [requestSeries('upload', 8000)],
}[SCENARIO];

const NEEDS_USERS = SCENARIO === 'chat' || SCENARIO === 'upload';
const pool = NEEDS_USERS ? requireUsers(SCENARIO === 'chat' ? 'conversation_id' : 'ad_id') : [];
const PHOTO = SCENARIO === 'upload' ? open(__ENV.IMAGE_FILE, 'b') : null;
const PER_BATCH = Math.min(10, Number(__ENV.IMAGES_PER_BATCH || 4));
const SOCKETS_MAX = Math.min(pool.length, Number(__ENV.SOCKETS_MAX || 2000));
// Sockets held at each step: they grow with the message rate, to SOCKETS_MAX at the last step.
const SOCKET_LEVELS = LEVELS.map((_, i) => Math.round((SOCKETS_MAX * (i + 1)) / LEVELS.length));
const WS_BASE = SCENARIO === 'chat' ? (__ENV.WS_URL || BASE_URL.replace(/^http/, 'ws')).replace(/\/+$/, '') : '';

if (SCENARIO === 'chat') {
  refuseProduction('WS_URL', WS_BASE);
  if (!__ENV.REVERB_KEY) {
    throw new Error('Set REVERB_KEY to the REVERB_APP_KEY of the stack');
  }
}

function arrival(exec_) {
  return {
    executor: 'ramping-arrival-rate',
    exec: exec_,
    startRate: LEVELS[0],
    timeUnit: '1s',
    preAllocatedVUs: Math.min(100, MAX_VUS),
    maxVUs: MAX_VUS,
    stages: stepStages(LEVELS, STEP_SECONDS),
  };
}

function scenarios() {
  if (SCENARIO !== 'chat') {
    return { [SCENARIO]: arrival(SCENARIO) };
  }
  return {
    sockets: {
      executor: 'ramping-vus',
      exec: 'holdSocket',
      startVUs: 0,
      stages: stepStages(SOCKET_LEVELS, STEP_SECONDS),
      gracefulRampDown: '10s',
      gracefulStop: '10s',
    },
    messages: arrival('sendMessage'),
  };
}

export const options = {
  scenarios: scenarios(),
  thresholds: stepThresholds(SERIES, LEVELS.length, SCENARIO === 'upload' ? 90000 : 30000),
  summaryTrendStats: ['avg', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'],
};

function tags(name) {
  return { name, step: String(currentStep(STEP_SECONDS)) };
}

export function feed() {
  const home = http.get(`${BASE_URL}/api/v1/home`, { headers: headers(), tags: tags('home') });
  check(home, { 'home 200': (r) => r.status === 200 });

  const page = 1 + Math.floor(Math.random() * Number(__ENV.FEED_PAGES || 50));
  const list = http.get(`${BASE_URL}/api/v1/ads?page=${page}&per_page=20`, { headers: headers(), tags: tags('feed') });
  check(list, { 'feed 200': (r) => r.status === 200 });

  const ids = list.status === 200 ? list.json('data.#.id') || [] : [];
  if (ids.length > 0) {
    const ad = http.get(`${BASE_URL}/api/v1/ads/${pick(ids)}`, { headers: headers(), tags: tags('ad') });
    check(ad, { 'ad 200': (r) => r.status === 200 });
  }
}

const TERMS = (__ENV.SEARCH_TERMS || 'سيارة,تويوتا,شقة للايجار,ايفون,iphone 15,samsung,لابتوب,كنب,دراجة,iphnoe,toyta,ساعة')
  .split(',')
  .map((term) => term.trim())
  .filter(Boolean);

export function search() {
  const term = encodeURIComponent(pick(TERMS));
  const hints = http.get(`${BASE_URL}/api/v1/search/suggestions?q=${term}`, { headers: headers(), tags: tags('suggestions') });
  check(hints, { 'suggestions 200': (r) => r.status === 200 });

  const found = http.get(`${BASE_URL}/api/v1/search?q=${term}&page=1&per_page=20`, { headers: headers(), tags: tags('search') });
  check(found, { 'search 200': (r) => r.status === 200 });
}

export function upload() {
  const user = nextUser(pool);
  const body = {};
  for (let i = 0; i < PER_BATCH; i += 1) {
    body[`images[${i}]`] = http.file(PHOTO, `load-${i}.jpg`, 'image/jpeg');
  }

  const sent = http.post(`${BASE_URL}/api/v1/ads/${user.ad_id}/images`, body, {
    headers: headers(user),
    tags: tags('upload'),
    timeout: '120s',
  });
  check(sent, { 'upload accepted': (r) => r.status === 201 });

  // The ad never reaches its image cap: every batch is removed again.
  const ids = sent.status === 201 ? sent.json('data.images.#.id') || [] : [];
  for (const id of ids) {
    http.del(`${BASE_URL}/api/v1/media/${id}`, null, { headers: headers(user), tags: tags('delete') });
  }
}

export function sendMessage() {
  // Only members whose socket is open send, so every message can be timed on its way back.
  const user = pool[exec.scenario.iterationInTest % Math.max(1, SOCKET_LEVELS[Math.min(currentStep(STEP_SECONDS), LEVELS.length - 1)])];
  const sent = http.post(
    `${BASE_URL}/api/v1/conversations/${user.conversation_id}/messages`,
    JSON.stringify({ body: `load test lt:${Date.now()}` }),
    { headers: { ...headers(user), 'Content-Type': 'application/json' }, tags: tags('send') },
  );
  check(sent, { 'message accepted': (r) => r.status === 201 || r.status === 200 });
}

// Private channels are authorised by the API with the member's token.
function authorise(user, socketId, channel) {
  const res = http.post(
    `${BASE_URL}/api/v1/broadcasting/auth`,
    { socket_id: socketId, channel_name: channel },
    { headers: headers(user), tags: tags('broadcast_auth') },
  );
  return res.status === 200 ? res.json('auth') || res.json('data.auth') || null : null;
}

function subscribe(socket, user, socketId, channel) {
  const auth = authorise(user, socketId, channel);
  if (auth) {
    socket.send(JSON.stringify({ event: 'pusher:subscribe', data: { auth, channel } }));
  }
  return auth !== null;
}

export function holdSocket() {
  const user = pool[exec.scenario.iterationInTest % pool.length];
  const step = String(currentStep(STEP_SECONDS));
  const channel = `private-conversation.${user.conversation_id}`;
  const url = `${WS_BASE}/app/${__ENV.REVERB_KEY}?protocol=7&client=k6&version=8.4.0&flash=false`;
  let subscribed = false;

  const res = ws.connect(url, { tags: { name: 'ws' } }, (socket) => {
    socket.on('message', (raw) => {
      const frame = JSON.parse(raw);
      if (frame.event === 'pusher:connection_established') {
        const socketId = JSON.parse(frame.data).socket_id;
        subscribe(socket, user, socketId, `private-user.${user.user_id}`);
        subscribe(socket, user, socketId, channel);
      } else if (frame.event === 'pusher_internal:subscription_succeeded' && frame.channel === channel) {
        subscribed = true;
      } else if (frame.event === 'pusher:ping') {
        socket.send(JSON.stringify({ event: 'pusher:pong', data: {} }));
      } else if (frame.event === 'message.sent') {
        const marker = /lt:(\d{13})/.exec(String(frame.data));
        if (marker) {
          const sentAt = Number(marker[1]);
          const sentStep = { step: String(stepOfMoment(sentAt, STEP_SECONDS)) };
          delivery.add(Date.now() - sentAt, sentStep);
          delivered.add(1, sentStep);
        }
      }
    });
    // A socket counts as good when it holds a subscription to its conversation ten seconds after it opened.
    socket.setTimeout(() => wsFailed.add(!subscribed, { step }), 10000);
    socket.setInterval(() => socket.send(JSON.stringify({ event: 'pusher:ping', data: {} })), 25000);
    const left = TOTAL_SECONDS - exec.instance.currentTestRunDuration / 1000;
    socket.setTimeout(() => socket.close(), Math.max(1, left) * 1000);
  });

  if (!res || res.status !== 101) {
    wsFailed.add(true, { step });
    sleep(1);
  }
}

export function handleSummary(data) {
  const report = buildReport({
    data,
    scenario: SCENARIO,
    series: SERIES,
    levels: LEVELS,
    stepSeconds: STEP_SECONDS,
    levelUnit: UNITS[SCENARIO],
    extra: { socketsMax: SCENARIO === 'chat' ? SOCKETS_MAX : null, imagesPerBatch: SCENARIO === 'upload' ? PER_BATCH : null },
  });

  return {
    [`${OUT_DIR}/${SCENARIO}-breakpoint.json`]: JSON.stringify(report, null, 2),
    [`${OUT_DIR}/${SCENARIO}-summary.json`]: JSON.stringify(data),
    stdout: textSummary(report),
  };
}
