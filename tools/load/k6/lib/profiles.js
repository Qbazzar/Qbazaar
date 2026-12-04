// Load shapes for the journey scripts (mix.js, sockets.js), picked with
// PROFILE (OPS-18.17, DOCS/LOAD-TEST.md):
//
//   smoke   a few VUs for a few iterations: proves the script, the target and
//           the data before anything heavier. The default.
//   load    ramps to the expected peak (VUS) and holds it (DURATION, 20m).
//   stress  climbs in steps to 4 x VUS. Every request is tagged with its step
//           (stage:0, stage:1, ...) and each step has its own thresholds, so
//           the summary shows the step where latency or errors first fail:
//           the breaking point.
//   soak    holds VUS for hours (SOAK_DURATION, 2h) to surface leaks, growing
//           queues and slow drifts.
//
// STAGES ("50:2m,200:10m,0:1m") replaces the ramp of any profile but smoke.

import execution from 'k6/execution';

export const PROFILE = (__ENV.PROFILE || 'smoke').toLowerCase();

const PROFILES = ['smoke', 'load', 'stress', 'soak'];

if (!PROFILES.includes(PROFILE)) {
  throw new Error(`PROFILE must be one of ${PROFILES.join(', ')}; got "${PROFILE}"`);
}

export const SMOKE = PROFILE === 'smoke';

// Latency targets are written for a load generator next to the server.
// THRESHOLD_SCALE stretches them all, e.g. 2 when testing through Cloudflare
// from another continent; smoke runs only check that things work (x10).
const THRESHOLD_SCALE = Number(__ENV.THRESHOLD_SCALE || (SMOKE ? 10 : 1));

export function p95(ms) {
  return `p(95)<${Math.round(ms * THRESHOLD_SCALE)}`;
}

function durationMs(text) {
  const units = { ms: 1, s: 1000, m: 60000, h: 3600000 };
  let total = 0;
  String(text).replace(/(\d+(?:\.\d+)?)(ms|s|m|h)/g, (_, value, unit) => {
    total += Number(value) * units[unit];
    return '';
  });
  if (total <= 0) {
    throw new Error(`Durations look like "90s", "5m" or "1h30m"; got "${text}"`);
  }
  return total;
}

function parseStages(spec) {
  return spec.split(',').map((stage) => {
    const [target, duration] = stage.split(':');
    if (!duration || Number.isNaN(Number(target))) {
      throw new Error(`STAGES entries look like "100:5m"; got "${stage}"`);
    }
    durationMs(duration.trim());
    return { target: Number(target), duration: duration.trim() };
  });
}

function rampStages(vus) {
  switch (PROFILE) {
    case 'load':
      return [
        { target: vus, duration: '5m' },
        { target: vus, duration: __ENV.DURATION || '20m' },
        { target: 0, duration: '2m' },
      ];
    case 'stress':
      return [
        { target: Math.ceil(vus / 2), duration: '3m' },
        { target: vus, duration: '5m' },
        { target: vus * 2, duration: '5m' },
        { target: vus * 3, duration: '5m' },
        { target: vus * 4, duration: '5m' },
        { target: 0, duration: '3m' },
      ];
    default:
      return [
        { target: vus, duration: '5m' },
        { target: vus, duration: __ENV.SOAK_DURATION || '2h' },
        { target: 0, duration: '5m' },
      ];
  }
}

// End of each stage, in ms from the start of the scenario (ramping profiles).
let stageEnds = [];

// A scenario of virtual users that each walk the journeys with think time.
// vus is the peak of a load run (stress climbs to 4 x vus); share scales every
// step of the ramp (or of STAGES) for a scenario that runs beside another one.
export function journeyScenario(exec, { vus, share = 1, smokeVus = 2, smokeIterations }) {
  if (SMOKE) {
    const smokeCount = Number(__ENV.SMOKE_VUS || smokeVus);
    return {
      executor: 'shared-iterations',
      exec,
      vus: smokeCount,
      iterations: Number(__ENV.SMOKE_ITERATIONS || smokeIterations || smokeCount * 5),
      maxDuration: __ENV.SMOKE_MAX_DURATION || '3m',
    };
  }

  const ramp = __ENV.STAGES ? parseStages(__ENV.STAGES) : rampStages(vus);
  const stages = ramp.map((stage) => ({
    duration: stage.duration,
    target: stage.target === 0 ? 0 : Math.max(1, Math.round(stage.target * share)),
  }));
  let end = 0;
  stageEnds = stages.map((stage) => (end += durationMs(stage.duration)));

  return {
    executor: 'ramping-vus',
    exec,
    startVUs: 0,
    stages,
    gracefulRampDown: '30s',
  };
}

// Tags for a request or a metric inside a scenario: on stress runs, the stage
// it ran in (stage:0, stage:1, ...). Not for setup() or teardown().
export function stageTags(tags) {
  if (PROFILE !== 'stress' || stageEnds.length === 0) {
    return tags;
  }
  const elapsed = Date.now() - execution.scenario.startTime;
  const index = stageEnds.findIndex((stageEnd) => elapsed < stageEnd);
  return { ...tags, stage: String(index < 0 ? stageEnds.length - 1 : index) };
}

// One threshold per stage of a stress run, e.g. stageThresholds('http_req_failed', 'rate<0.01').
export function stageThresholds(metric, rule) {
  const thresholds = {};
  if (PROFILE === 'stress') {
    stageEnds.forEach((_, index) => {
      thresholds[`${metric}{stage:${index}}`] = [rule];
    });
  }
  return thresholds;
}

// Pause between two steps of a journey, like a person reading the page.
// THINK_SCALE shrinks it (0.1 in smoke runs) without changing the mix.
const THINK_MIN = Number(__ENV.THINK_MIN || 2);
const THINK_MAX = Number(__ENV.THINK_MAX || 8);
const THINK_SCALE = Number(__ENV.THINK_SCALE || (SMOKE ? 0.1 : 1));

export function thinkSeconds() {
  return (THINK_MIN + Math.random() * Math.max(0, THINK_MAX - THINK_MIN)) * THINK_SCALE;
}
