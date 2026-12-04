// CLI arguments, environment and constants shared by every module.
const path = require('path');

const ROOT = path.resolve(__dirname, '..');
const DEFAULT_REFERENCE = 'file:///D:/Doc/q-bazaar/';
const LOCAL_ORIGIN = /^https?:\/\/(localhost|127\.0\.0\.1)(:|\/|$)/;
const VIEWPORT_HEIGHTS = { 1440: 900, 744: 1133, 390: 844 };

function parseArgs(argv) {
  const args = {};
  for (let i = 0; i < argv.length; i++) {
    if (!argv[i].startsWith('--')) continue;
    const key = argv[i].slice(2);
    const next = argv[i + 1];
    args[key] = next && !next.startsWith('--') ? (i++, next) : true;
  }
  return args;
}

function toReferenceBase(value) {
  if (/^https?:\/\//.test(value) || value.startsWith('file://')) return value.replace(/\/?$/, '/');
  return 'file:///' + path.resolve(value).replaceAll('\\', '/').replace(/^\/+/, '').replace(/\/?$/, '/');
}

// The demo account comes from the environment only (never a flag, a file or a log line).
const DEMO_ENV = ['QB_DEMO_EMAIL', 'QB_DEMO_PASSWORD'];
const NEEDS_LOGIN = `needs the demo login: set ${DEMO_ENV.join(' and ')} in the environment`;

function demoCredentials(env = process.env) {
  const [email, password] = DEMO_ENV.map((name) => (env[name] || '').trim());
  return email && password ? { email, password } : null;
}

function buildConfig(argv, env = process.env) {
  const args = parseArgs(argv);
  if (!args.target) throw new Error('--target <url> is required');
  const viewports = String(args.viewports || '1440,744,390').split(',').map(Number);
  const target = String(args.target).replace(/\/$/, '');
  const apiOrigin = String(args.api || 'https://api.qbazaar.qa');
  const localTarget = LOCAL_ORIGIN.test(target);
  return {
    target,
    reference: toReferenceBase(String(args.reference || DEFAULT_REFERENCE)),
    pages: args.pages ? String(args.pages).split(',') : null,
    viewports: viewports.map((width) => ({ width, height: VIEWPORT_HEIGHTS[width] || 900 })),
    locale: String(args.locale || 'en'),
    out: path.resolve(String(args.out || path.join(ROOT, 'out', new Date().toISOString().replace(/[:.]/g, '-')))),
    localTarget,
    // Steps that write (a one-time code, a reset mail, a report, a saved search) need the web and the API it calls to be
    // local: a local build that reads the production API, as on CI, must never write there.
    writesAllowed: localTarget && LOCAL_ORIGIN.test(apiOrigin),
    only: args.only ? String(args.only).split(',') : null,
    verbose: Boolean(args.verbose),
    skipPages: Boolean(args['skip-pages']),
    skipInventory: Boolean(args['skip-inventory']),
    skipFlows: Boolean(args['skip-flows']),
    skipScenarios: Boolean(args['skip-scenarios']),
    // A baseline file: new findings outside it are captured once more and count only when found again (confirm.js).
    confirm: args.confirm ? path.resolve(String(args.confirm)) : null,
    demo: demoCredentials(env),
    apiOrigin,
    chromeChannel: String(args.channel || 'chrome'),
  };
}

module.exports = { ROOT, NEEDS_LOGIN, buildConfig, parseArgs, toReferenceBase, demoCredentials };
