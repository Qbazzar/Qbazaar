// Finding records: stable ids, severity and the category taxonomy of the report.
const crypto = require('crypto');
const { ratioKey } = require('./ratios');
const { categoryOf, severityOf } = require('./props');

const CATEGORIES = ['typography', 'colour', 'spacing', 'states', 'motion', 'behaviour', 'icons', 'flows', 'pixels', 'missing', 'rtl'];

// Differences the owner accepted once for the whole site: counted, never reported per element.
const ACCEPTED_REASONS = {
  'reference-demo-state': 'Texts the prototype shows only for its demo user or its current language (reference-text.json).',
  'reference-sample-data': 'Sample names in the prototype (cities, categories, sellers, chats); the target shows live data (reference-text.json).',
  'focus-ring': 'The reference declares no focus style of its own (the browser draws its default ring); the target keeps its accessible focus ring by the owner\'s rule. Focus differences in outline, ring shadow and border colour are accepted unless the reference itself changes that property on focus (the auth inputs\' border colour is still compared).',
  'arabic-font': 'Arabic text is drawn in Noto Kufi Arabic on the target (owner pick 2026-10-09); Latin text and digits stay Poppins, Montserrat and Acme and are still compared. Only an element whose own text is Arabic counts, with Noto Kufi first in its font stack, or Noto Kufi next to fonts the reference drew with too.',
  'list-place': 'An item of a list that components.json names in placeLists (the staggered home Find Places pills) that sits at another place in that list of three or more on the other side (sample cities in another order) keeps the margin of that place, not its own, and the row stretches it to the height that place leaves, so a pill drawn fully round on both sides draws half that height as its radius. Margins and radii of items at the same place, radii that are not fully round, and every other list are still compared.',
  'svg-flags': 'The target draws SVG flags where the prototype uses emoji flags, and its language list holds the languages the site ships (English, Arabic), each named in its own script.',
  'auth-static-pill': 'forgot-password, send-code and signup-verify do not load assets/auth.js, so their language pill keeps a static fallback (a 15px rect in place of the flag); the target shows the working pill on every auth page.',
  'copy-5': 'Five copy strings kept on purpose by the owner in the phase-3 copy pass (PR #274): "My orders" (not "Sales Overview"), the purchase and sale captions (not "Transaction History" twice), the offer hint (no 70% claim), the cash-at-handover buy step and the description placeholder (reference-text.json, rule copy-5).',
  'copy-2026-12': 'Headings and labels the owner approved in the December 2026 site copy; the prototype words them differently (reference-text.json lists each string and the target\'s wording).',
  'demo-avatar': 'The prototype keeps the avatar of its demo user (FA) in the guest header after Login and Sign Up; a guest has no avatar, so on pages the target opens signed out the reference header is measured without it (reference-text.json demo-state). The owner confirmed this rule in PR #300.',
  'escape-key': 'Dialogs, drawers and panels close on Escape on the target (keyboard access); the prototype ignores Escape.',
  'signup-extra-fields': 'Sign-up asks for the full name and the phone number (POST /auth/register requires both), so the sign-up card is taller than the reference card.',
};
const ACCEPTED_EXAMPLES = 5;

function stableId(parts) {
  return crypto.createHash('sha1').update(parts.join('|')).digest('hex').slice(0, 12);
}

class Findings {
  constructor() { this.list = []; this.seen = new Set(); this.acceptedByRule = new Map(); this.ratios = []; this.measured = new Map(); }

  add(f) {
    const record = {
      category: f.category || categoryOf(f.property || ''),
      severity: f.severity || severityOf(f.property || ''),
      state: 'default', ...f,
    };
    record.id = stableId([record.page, record.viewport, record.locale || 'en', record.component, record.state, record.property || record.note, record.category]);
    if (this.seen.has(record.id)) return null;
    this.seen.add(record.id);
    this.list.push(record);
    return record;
  }

  /** Keeps one pixel measurement, passing or not; a crop measured again gets "#2", so two runs pair row by row. */
  measure(row) {
    const key = ratioKey(row);
    const times = (this.measured.get(key) || 0) + 1;
    this.measured.set(key, times);
    this.ratios.push({ key: times > 1 ? `${key}#${times}` : key, ...row });
  }

  /** Counts one occurrence of an accepted difference. */
  accept(rule, { page, viewport, component, property, ref, target }, reason = ACCEPTED_REASONS[rule]) {
    const entry = this.acceptedByRule.get(rule) || { rule, reason, count: 0, pages: new Set(), examples: [] };
    entry.count++;
    entry.pages.add(page);
    if (entry.examples.length < ACCEPTED_EXAMPLES) entry.examples.push({ page, viewport, component, property, ref, target });
    this.acceptedByRule.set(rule, entry);
  }

  get accepted() {
    return [...this.acceptedByRule.values()].map((e) => ({ ...e, pages: [...e.pages] }));
  }
}

module.exports = { Findings, CATEGORIES, ACCEPTED_REASONS, stableId };
