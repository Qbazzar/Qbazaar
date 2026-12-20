// Breaking-point bookkeeping for capacity.js (issue #191, DOCS/LOAD-TEST.md).
//
// A capacity run climbs through fixed steps (rate 5, 10, 20, ...). Every
// request and every socket result carries a `step` tag, k6 keeps one sub-metric
// per step, and the end-of-test summary is turned into a table: p95, p99,
// requests and failures per step, and the first step that breaks its targets.

import exec from 'k6/execution';

export const FAILURE_LIMIT = 0.01;

// Step the test is in now. `offsetSeconds` is the start time of a scenario that does not start with the test.
export function currentStep(stepSeconds, offsetSeconds = 0) {
  const elapsed = exec.instance.currentTestRunDuration / 1000 - offsetSeconds;
  return Math.max(0, Math.floor(elapsed / stepSeconds));
}

// Step a moment (epoch ms) belongs to, for a result that arrives later than the request.
export function stepOfMoment(epochMs, stepSeconds) {
  const startedAt = Date.now() - exec.instance.currentTestRunDuration;
  return Math.max(0, Math.floor((epochMs - startedAt) / (stepSeconds * 1000)));
}

// A short ramp to the step's level, then a hold: the whole step has the same load.
export function stepStages(levels, stepSeconds, rampSeconds = 10) {
  return levels.flatMap((level) => [
    { target: level, duration: `${rampSeconds}s` },
    { target: level, duration: `${stepSeconds - rampSeconds}s` },
  ]);
}

function key(metric, tags, step) {
  return `${metric}{${tags ? `${tags},` : ''}step:${step}}`;
}

// One series is one thing the run measures: { label, trend, rate, count, p95Max }, where each of
// trend / rate / count is { metric, tags } and p95Max is the p95 target in ms.
// The thresholds below exist to make k6 keep a sub-metric for every step; the abort rules stop a run
// that has collapsed (nearly all requests failing, or p95 beyond reason) instead of climbing on.
export function stepThresholds(series, steps, collapseP95Ms = 30000) {
  const thresholds = {};
  for (let step = 0; step < steps; step += 1) {
    for (const item of series) {
      if (item.trend) {
        thresholds[key(item.trend.metric, item.trend.tags, step)] = [
          { threshold: `p(95)<${collapseP95Ms}`, abortOnFail: true, delayAbortEval: '20s' },
        ];
      }
      if (item.rate) {
        thresholds[key(item.rate.metric, item.rate.tags, step)] = item.collapse
          ? [{ threshold: 'rate<0.9', abortOnFail: true, delayAbortEval: '20s' }]
          : ['rate<=1'];
      }
      if (item.count) {
        thresholds[key(item.count.metric, item.count.tags, step)] = ['count>=0'];
      }
    }
  }
  return thresholds;
}

function value(metrics, metricKey, stat) {
  const metric = metrics[metricKey];
  return metric && metric.values && metric.values[stat] !== undefined ? metric.values[stat] : null;
}

function readSeries(metrics, item, step, stepSeconds) {
  const passes = item.rate ? value(metrics, key(item.rate.metric, item.rate.tags, step), 'passes') : null;
  const fails = item.rate ? value(metrics, key(item.rate.metric, item.rate.tags, step), 'fails') : null;
  const counted = item.count ? value(metrics, key(item.count.metric, item.count.tags, step), 'count') : null;
  // A rate-only series (the sockets) is counted by its samples.
  const requests = counted !== null ? counted : passes !== null ? passes + fails : null;
  const p95 = item.trend ? value(metrics, key(item.trend.metric, item.trend.tags, step), 'p(95)') : null;
  const p99 = item.trend ? value(metrics, key(item.trend.metric, item.trend.tags, step), 'p(99)') : null;
  const failed = item.rate ? value(metrics, key(item.rate.metric, item.rate.tags, step), 'rate') : null;

  return {
    label: item.label,
    requests,
    perSecond: requests === null ? null : Math.round((requests / stepSeconds) * 10) / 10,
    p95: p95 === null ? null : Math.round(p95),
    p99: p99 === null ? null : Math.round(p99),
    failureRate: failed === null ? null : Math.round(failed * 10000) / 10000,
    failures: passes,
  };
}

function breaches(item, cell) {
  const found = [];
  if (item.p95Max !== undefined && cell.p95 !== null && cell.p95 > item.p95Max) {
    found.push(`${item.label} p95 ${cell.p95} ms > ${item.p95Max} ms`);
  }
  if (cell.failureRate !== null && cell.failureRate > FAILURE_LIMIT) {
    found.push(`${item.label} failures ${(cell.failureRate * 100).toFixed(1)}% > 1%`);
  }
  if (item.count && cell.requests === 0) {
    found.push(`${item.label} no answers`);
  }
  return found;
}

// `levels` are the planned rates, one per step; `data` is the handleSummary argument.
// A series marked `relaxable` whose target is already missed at the lightest step cannot tell where the load
// breaks the system: it is judged against twice its own light-load p95 instead, and the report says so.
function effectiveSeries(series, metrics, stepSeconds) {
  const relaxed = [];
  const used = series.map((item) => {
    const first = item.relaxable ? readSeries(metrics, item, 0, stepSeconds) : null;
    if (first && first.p95 !== null && first.p95 > item.p95Max) {
      relaxed.push({ label: item.label, target: item.p95Max, lightLoadP95: first.p95 });
      return { ...item, p95Max: first.p95 * 2 };
    }
    return item;
  });
  return { used, relaxed };
}

export function buildReport({ data, scenario, series: planned, levels, stepSeconds, levelUnit, extra }) {
  const { used: series, relaxed } = effectiveSeries(planned, data.metrics, stepSeconds);
  const steps = levels.map((level, step) => {
    const cells = series.map((item) => readSeries(data.metrics, item, step, stepSeconds));
    const found = series.flatMap((item, index) => breaches(item, cells[index]));
    return { step, level, cells, breaches: found, broken: found.length > 0 };
  });
  const first = steps.find((entry) => entry.broken);
  const reached = steps.filter((entry) => entry.cells.some((cell) => cell.requests));
  const steady = first ? steps[first.step - 1] || null : reached[reached.length - 1] || null;

  return {
    scenario,
    stepSeconds,
    levelUnit,
    startedAtMs: Date.now() - data.state.testRunDurationMs,
    durationMs: data.state.testRunDurationMs,
    steps,
    breakingStep: first ? first.step : null,
    breakingLevel: first ? first.level : null,
    steadyLevel: steady ? steady.level : null,
    abortedEarly: reached.length < levels.length && !first,
    relaxed,
    extra: extra || {},
  };
}

export function textSummary(report) {
  const lines = [`${report.scenario}: ${report.steps.length} steps of ${report.stepSeconds}s (${report.levelUnit})`];
  for (const entry of report.steps) {
    const cells = entry.cells
      .map((cell) => `${cell.label} p95=${cell.p95 === null ? '-' : cell.p95}ms n=${cell.requests === null ? '-' : cell.requests}`)
      .join('  ');
    lines.push(`  step ${entry.step} @ ${entry.level}: ${cells}${entry.broken ? '  BROKEN: ' + entry.breaches.join('; ') : ''}`);
  }
  lines.push(
    report.breakingStep === null
      ? '  no breaking point reached in the planned steps'
      : `  breaking point: step ${report.breakingStep} at ${report.breakingLevel} ${report.levelUnit}; last good level ${report.steadyLevel}`,
  );
  return `${lines.join('\n')}\n`;
}
