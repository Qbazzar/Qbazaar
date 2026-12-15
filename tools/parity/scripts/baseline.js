#!/usr/bin/env node
// Rewrites the parity section of baseline.json from the reports of one CI run (the `parity-report` artifact: one
// report.json per locale), so the gate knows exactly the findings that run measured. The quality section (Lighthouse
// floors, axe rules) is kept as it is: it is edited by hand, with the reason next to each entry.
// Usage: node scripts/baseline.js --run <actions run id> --head <commit sha> <report dir|report.json> [...]
//        [--file baseline.json] [--inherit baseline.json]
// --inherit: a finding that another baseline lists with a "why" (an accepted exception) keeps that why here, so the
// local job's baseline does not turn an owner-accepted difference back into a residual.
const fs = require('fs');
const path = require('path');
const { parseArgs } = require('../src/config');

const DEFAULT_FILE = path.join(__dirname, '..', 'baseline.json');

/** report.json files under each path: the file itself, a dir holding one, or the locale dirs of a merged report. */
function reportFiles(paths) {
  return paths.flatMap((p) => {
    if (fs.statSync(p).isFile()) return [p];
    if (fs.existsSync(path.join(p, 'report.json'))) return [path.join(p, 'report.json')];
    return fs.readdirSync(p).map((dir) => path.join(p, dir, 'report.json')).filter((file) => fs.existsSync(file));
  });
}

const describe = (f) => [f.page, f.viewport, f.locale, f.component, f.property || f.note].join(' ');
const order = (a, b) => describe(a).localeCompare(describe(b));

/**
 * The findings of the reports, keyed by their stable id, in page order so a refresh diffs line by line. `previous` is
 * the findings of the baseline being refreshed: an accepted exception keeps its "why"; an id no run found drops with it.
 */
function baselineFindings(reports, previous = {}) {
  const findings = reports.flatMap((report) => report.findings).sort(order);
  return Object.fromEntries(findings.map((f) => [f.id, {
    severity: f.severity,
    what: describe(f),
    ...(previous[f.id]?.why && { why: previous[f.id].why }),
  }]));
}

// One finding per line: the file stays readable and a refresh shows which findings came and went.
function formatBaseline(data) {
  const { findings, ...parity } = data.parity;
  const text = JSON.stringify({ ...data, parity: { ...parity, findings: '__FINDINGS__' } }, null, 2);
  const lines = Object.entries(findings).map(([id, entry]) => `      ${JSON.stringify(id)}: ${JSON.stringify(entry)}`);
  return `${text.replace('"__FINDINGS__"', lines.length ? `{\n${lines.join(',\n')}\n    }` : '{}')}\n`;
}

function main(argv) {
  const args = parseArgs(argv);
  const valueFlags = new Set(['--run', '--head', '--file', '--inherit']);
  const paths = argv.filter((arg, i) => !arg.startsWith('--') && !valueFlags.has(argv[i - 1]));
  if (!args.run || !args.head || !paths.length) throw new Error('usage: node scripts/baseline.js --run <id> --head <sha> <report dir|report.json> [...] [--file baseline.json] [--inherit baseline.json]');
  const file = String(args.file || DEFAULT_FILE);
  const current = fs.existsSync(file) ? JSON.parse(fs.readFileSync(file, 'utf8')) : {};
  const reports = reportFiles(paths).map((report) => JSON.parse(fs.readFileSync(report, 'utf8')));
  if (!reports.length) throw new Error(`no report.json under ${paths.join(', ')}`);
  const inherited = args.inherit ? JSON.parse(fs.readFileSync(String(args.inherit), 'utf8')).parity?.findings : {};
  const previous = { ...inherited, ...current.parity?.findings };
  const parity = { ...current.parity, measuredOn: { run: String(args.run), head: String(args.head) }, findings: baselineFindings(reports, previous) };
  fs.writeFileSync(file, formatBaseline({ ...current, parity }));
  console.log(`${file}: ${Object.keys(parity.findings).length} parity findings of run ${args.run}`);
}

if (require.main === module) main(process.argv.slice(2));

module.exports = { baselineFindings, formatBaseline, reportFiles };
