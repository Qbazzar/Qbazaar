// Prints a Markdown table of evidence/results.json for the job summary of the run.
import fs from 'node:fs';
import path from 'node:path';

const dir = path.resolve(process.env.ACCEPTANCE_EVIDENCE_DIR ?? 'evidence');
const file = path.join(dir, 'results.json');

if (!fs.existsSync(file)) {
  console.log('### Acceptance run\n\nNo results.json was written: the run stopped before the first scenario.');
  process.exit(0);
}

const { totals, scenarios } = JSON.parse(fs.readFileSync(file, 'utf8'));
const icon = { passed: 'PASS', failed: 'FAIL', 'known-failing': 'KNOWN BUG', 'fixed-but-marked-known-failing': 'FIXED (remove the mark)', skipped: 'SKIPPED' };

console.log('### Acceptance run (recorded)\n');
console.log(`Scenarios: ${totals.scenarios} | passed ${totals.passed} | failed ${totals.failed} | known product bugs ${totals.knownFailing} | passed on retry ${totals.passedOnRetry ?? 0} | retried ${totals.retried} | session-lost events ${totals.sessionLostEvents ?? 0}\n`);
console.log(`Expected ${totals.expected ?? '?'} | ran ${totals.ran ?? totals.scenarios}\n`);
if ((totals.missing ?? []).length > 0) {
  console.log(`**INCOMPLETE RUN: ${totals.missing.length} expected scenario(s) left no result**\n\n${totals.missing.map((title) => `- ${title}`).join('\n')}\n`);
}
console.log('| Axis | Scenario | Variant | Result | Retries | Seconds |');
console.log('| --- | --- | --- | --- | --- | --- |');
for (const s of scenarios) {
  console.log(`| ${s.axis} | ${s.scenario} ${s.titleEn} | ${s.locale} ${s.device} | ${icon[s.result]} | ${s.retries} | ${Math.round(s.durationMs / 1000)} |`);
}
for (const s of scenarios.filter((item) => item.result === 'failed')) {
  console.log(`\n**${s.scenario} (${s.locale} ${s.device}) failed**\n\n\`\`\`\n${(s.error ?? '').slice(0, 800)}\n\`\`\``);
}
for (const s of scenarios.filter((item) => item.passedOnRetry)) {
  const errors = (s.attemptErrors ?? []).map((error, index) => (error ? `attempt ${index + 1}: ${error.slice(0, 400)}` : null)).filter(Boolean);
  console.log(`\n**${s.scenario} (${s.locale} ${s.device}) passed only on retry**\n\n\`\`\`\n${errors.join('\n---\n')}\n\`\`\``);
}
