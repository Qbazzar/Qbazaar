// Concurrent WebSockets on Reverb: how many open, subscribed sockets the box
// holds (OPS-18.17, OPS-18.14).
//
//   k6 run -e WS_URL=wss://ws.staging.example -e REVERB_KEY=<staging REVERB_APP_KEY> \
//          -e PROFILE=load -e SOCKETS=2000 sockets.js
//
// Each VU is one browser tab: it opens a socket with the Pusher protocol (as
// pusher-js does), subscribes to a public channel (WS_CHANNEL, default
// "load-test"; public channels need no auth, so the API is not involved),
// answers the server's pings and holds the socket for HOLD_SECONDS before it
// reconnects, which also gives a steady trickle of new connections. The VU
// count is the number of sockets: SOCKETS is the peak of a load run, stress
// climbs to 4 x SOCKETS.
//
// REVERB_KEY is the staging app key (public: the web bundle carries it).
// WS_ORIGIN sets the Origin header when REVERB_ALLOWED_ORIGINS is not "*".
// chat.js covers private channels and message delivery times.

import ws from 'k6/ws';
import { check } from 'k6';
import { Counter, Rate, Trend } from 'k6/metrics';
import { SMOKE, journeyScenario, p95, stageTags, stageThresholds } from './lib/profiles.js';
import { targetUrl } from './lib/target.js';

const WS_BASE = targetUrl('WS_URL', 'wss://ws.staging.example');
const KEY = __ENV.REVERB_KEY;
const CHANNEL = __ENV.WS_CHANNEL || 'load-test';
const HOLD_MS = Number(__ENV.HOLD_SECONDS || (SMOKE ? 10 : 300)) * 1000;
// pusher-js pings after activity_timeout (30 s on Reverb) of silence; so does
// this script, or Reverb's stale-connection sweep would close the socket.
const PING_MS = Number(__ENV.PING_SECONDS || 25) * 1000;

if (!KEY) {
  throw new Error('Set REVERB_KEY to the staging REVERB_APP_KEY (public; the web bundle carries it)');
}

const established = new Trend('pusher_established_ms', true);
const subscribed = new Trend('pusher_subscribe_ms', true);
const subscribeOk = new Rate('pusher_subscribed');
const heldFull = new Rate('socket_held');
const pusherErrors = new Counter('pusher_errors');
const socketErrors = new Counter('socket_errors');

const scenario = journeyScenario('holdSocket', {
  vus: Number(__ENV.SOCKETS || 2000),
  smokeVus: 5,
  smokeIterations: 5,
});

export const options = {
  scenarios: { sockets: scenario },
  thresholds: {
    ws_connecting: [p95(1000)],
    pusher_established_ms: [p95(1500)],
    pusher_subscribe_ms: [p95(500)],
    pusher_subscribed: ['rate>0.99'],
    socket_held: ['rate>0.99'],
    pusher_errors: ['count<1'],
    socket_errors: ['count<1'],
    ...stageThresholds('ws_connecting', p95(1000)),
    ...stageThresholds('pusher_subscribed', 'rate>0.99'),
  },
};

const url = `${WS_BASE}/app/${KEY}?protocol=7&client=js&version=8.4.0&flash=false`;

function frameData(frame) {
  if (typeof frame.data !== 'string') {
    return frame.data || {};
  }
  try {
    return JSON.parse(frame.data);
  } catch (error) {
    return {};
  }
}

export function holdSocket() {
  const tags = stageTags({ name: 'reverb' });
  const headers = __ENV.WS_ORIGIN ? { Origin: __ENV.WS_ORIGIN } : {};
  const opened = Date.now();
  let subscribeSentAt = 0;
  let isSubscribed = false;

  const res = ws.connect(url, { headers, tags }, (socket) => {
    socket.on('message', (raw) => {
      let frame;
      try {
        frame = JSON.parse(raw);
      } catch (error) {
        socketErrors.add(1, tags);
        return;
      }

      switch (frame.event) {
        case 'pusher:connection_established':
          established.add(Date.now() - opened, tags);
          subscribeSentAt = Date.now();
          socket.send(JSON.stringify({ event: 'pusher:subscribe', data: { channel: CHANNEL } }));
          break;
        case 'pusher_internal:subscription_succeeded':
          isSubscribed = true;
          subscribed.add(Date.now() - subscribeSentAt, tags);
          break;
        case 'pusher:ping':
          socket.send(JSON.stringify({ event: 'pusher:pong', data: {} }));
          break;
        case 'pusher:error':
          // 4100 over capacity (max_connections), 4001 unknown key, 4009 origin not allowed.
          pusherErrors.add(1, { ...tags, code: String(frameData(frame).code || 'unknown') });
          break;
        default:
          break;
      }
    });

    socket.on('error', () => socketErrors.add(1, tags));
    socket.on('close', () => heldFull.add(Date.now() - opened >= HOLD_MS - 1000, tags));
    socket.setInterval(() => socket.send(JSON.stringify({ event: 'pusher:ping', data: {} })), PING_MS);
    socket.setTimeout(() => socket.close(), HOLD_MS);
  });

  check(res, { 'socket upgraded (101)': (r) => Boolean(r) && r.status === 101 });
  subscribeOk.add(isSubscribed, tags);
}
