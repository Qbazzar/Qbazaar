# Design-parity gate

Measures the QBazaar web (`qbazaar-web`) against the original HTML design and reports every difference.
The reference is the source of truth: the prototype at <https://qbazzar.github.io/Qbazaar-front/>
(identical to the local copy in `D:/Doc/q-bazaar`). Figma is only used for pages the HTML lacks.

The gate is its own package. It adds nothing to `qbazaar-web`.

## Run it

```bash
cd tools/parity
npm install
export QB_DEMO_EMAIL=...                        # demo account, from the environment only
export QB_DEMO_PASSWORD=...                    # never write this into a file
npm run gate -- --target https://qbazaar.qa
```

**Signed-in pages need the demo account.** `QB_DEMO_EMAIL` and `QB_DEMO_PASSWORD` are read from the environment only
(never a flag, a file or a log line); both must be set. Without them the signed-in pages (`login: true` in `pages.json`: account,
wallet, messages, notifications, the sell and order pages), their scenarios, their sweeps and the drawer flows are listed under
"Skipped" with the reason. When they are set but the login does not leave `/login`, the report says so under "Skipped" too.
A CI job or a fix agent that verifies signed-in pages must pass both variables through its environment (a secret in CI).
On CI no secret is needed: `parity-local.yml` boots a local API with the design's demo data and a member whose password it generates itself (see CI).

**Ad-hoc probes and scripts** must set the `NEXT_LOCALE` cookie or the site answers in Arabic (its default). Use the gate's own context:

```js
const { launch, targetContext, open } = require('./src/browser');
const browser = await launch({ chromeChannel: 'chrome' });
const context = await targetContext(browser, { target: 'https://qbazaar.qa' }); // locale 'en' unless asked
await open(await context.newPage(), 'https://qbazaar.qa/');
```

| flag | default | meaning |
|---|---|---|
| `--target <url>` | required | the site under test: `https://qbazaar.qa` or a local `next start` |
| `--reference <url\|path>` | `file:///D:/Doc/q-bazaar/` | the design; the GitHub Pages URL works too |
| `--pages a,b` | all in `pages.json` | page ids |
| `--viewports 1440,744,390` | all three | hover states are captured at 1440 only (touch viewports have no hover) |
| `--locale en\|ar` | `en` | `ar` runs the RTL mirroring check only (no reference involved; scenarios, flows and the sweep are skipped) |
| `--out <dir>` | `out/<timestamp>` | `report.json`, `report.md`, `diffs/` |
| `--skip-pages` / `--skip-scenarios` / `--skip-flows` | off | leave out the page audit, the behaviour scenarios or the navigation flows |
| `--only id,id,flows` | all | restrict scenarios by id; `flows` selects the navigation flows |
| `--api <origin>` | `https://api.qbazaar.qa` | the API origin a local target calls; the CORS harness answers for it |
| `--verbose` | off | per-component timings and scenario observation counts |
| `--confirm <baseline.json>` | off | the confirmation pass (CI): the units with findings the baseline does not list are captured up to two more times, each on a fresh page, and only the findings that show up in every capture are reported; the others ("seen once, not confirmed") go to `unconfirmed` in `report.json` and the job summary |

The exit code is 1 when there are findings, 2 when the run itself broke.

Chrome is launched with `channel: 'chrome'`. Pages load with `waitUntil: 'load'` plus explicit waits, DPR 1,
`prefers-reduced-motion: no-preference` (motion is under test) and a hidden caret.

When the target is `localhost`, requests to `https://api.qbazaar.qa` are proxied through Playwright and
answered with CORS headers, so a local build can read the live API.
Scenarios marked `writes: true` (they would post, offer or order) run only against a local target and are listed under "Skipped" otherwise.
A local target here means a local web **and** a local API (`--api http://localhost:8000`): a local build that reads the production
API (the CI runs) never opens a page, scenario, flow or toggle that writes (`config.writesAllowed`).

### Auth steps that need a local run

Three auth pages of the reference are never compared on `https://qbazaar.qa`, because opening or submitting them writes
through the API. A run against `https://qbazaar.qa` lists them under "Skipped" or "Reference pages without a target
route"; they are compared only when `--target` is local (`http://localhost` or `http://127.0.0.1`, any port).

| reference page | on a live run | compared on a local run by |
|---|---|---|
| `enter-code.html` | "Skipped": `pages.json` marks it `writes`, since opening `/verify-otp?phone=…` sends a one-time code | the `enter-code` page audit (and its sweep) |
| `send-code.html` | "Reference pages without a target route": it is the sent state of `/forgot-password`, and the submit mails a reset link | the `forgot-password-sent` scenario (`writes: true`) |
| `verify-identity.html` | "Reference pages without a target route": it is the new-device step of `/login`, which only the API's new-device check shows, so no route opens it | the `enter-code` audit: its layout is enter-code's without the Edit link |

CI runs them on its local stack (see CI). Run them against a local API, so the code and the mail stay on the machine. A local web that calls the live API would send
a real SMS and a real mail.

```bash
# 1. API (qbazaar-api): a local database, no TWILIO_* keys (the code is written to the log), MAIL_MAILER=log
php artisan migrate --seed
php artisan serve                                   # http://localhost:8000

# 2. Web (qbazaar-web): .env.local with NEXT_PUBLIC_API_URL=http://localhost:8000
npm run build && npm run start                       # http://localhost:3000

# 3. Gate (tools/parity): the two pages, and of the scenarios only the sent state (--only also leaves the flows out)
npm run gate -- --target http://localhost:3000 --api http://localhost:8000 --pages enter-code,forgot-password --only forgot-password-sent
```

## What it measures

1. **Text matching.** Every visible text on a reference page is paired with the same text on the target (nearest page position wins).
   Typography is compared on the text element; interactive texts (inside a button, link or tab) are compared with their whole subtree.
2. **Components.** `components.json` names components with a reference and a target selector. `targets.json` maps ids of the
   reference inventory (`spec/*.json`) to target selectors, so the inventory's own selectors drive the reference side.
   Unmatched components are reported as `missing`.
3. **States.** `default`, `:hover` (element, ancestors and the whole subtree), `:focus-visible` and `:active` through
   `CSS.forcePseudoState`. A state reports only what differs beyond the default. When the reference reacts to a state and the target does not,
   one `state-change` finding says so.
4. **Properties.** colour, background, borders per side, radius, shadow, outline, opacity, transform (a state's transform is read as the
   move it adds), filter, cursor, font family and the *rendered* font (`CSS.getPlatformFontsForNode`), size, weight, line height,
   letter spacing, transform/decoration, padding, margin, gap, width/height (fixed-size components only), display, visibility, z-index (overlays).
   Tolerances: colours and fonts exact, sizes +-0.5px, letter spacing +-0.15px, times +-10ms.
5. **Motion.** Transition and animation signatures, `@keyframes` content (read through CDP, so `file://` stylesheets work and the reference
   `file:line` is known), and for JS-driven motion a 25ms frame sequence compared for duration and easing shape.
6. **Scenarios** (`scenarios/*.js`). The same steps run in lockstep on both sides; each `observe` compares existence, text, ARIA state,
   styles and a screenshot crop. Written with the small DSL in `scenarios/dsl.js`.
7. **Flows.** `spec/*.json` lists every click that navigates between reference pages. The matching target element (same text, same
   occurrence, else any link to the destination route) is clicked and must land on the route `pages.json` maps the destination page to.
   Breadcrumbs are matched by their place in the trail (their labels are data). Drawer links run signed in with the target's menu opened
   first (the prototype's drawer is the demo user's menu); footer accordions are opened first. Log-out controls are checked for presence
   and never clicked (that would end the run's session); clicks that save data (Save Search) run only against a local target.
8. **Pixels.** Component crops on both sides, images / video masked, compared with pixelmatch (a pixel differs beyond a colour distance of 0.0935, `PIXEL_THRESHOLD`). Anything from 2% mismatch is reported with a diff PNG.
9. **Icons.** Each icon pair is rasterised and compared (shape score, rendered size, rendered stroke, ink colour). The reference icon is named from
   `reference-icons/` (e.g. `add-ads-pin`). `reference-icons/index.json` lists every glyph with its stroke width, size and the pages that use it.
10. **RTL** (`--locale ar`). `dir="rtl"` must be set, and controls that share a row in English must swap places in Arabic (widths differ between languages, so
    only the order is compared). Pairs that wrap onto two lines in Arabic, and links set inside one sentence of copy (their order follows each
    language's sentence), have no order to compare. Scenarios do not run in Arabic: their selectors name English copy and the reference has no Arabic side.

## Reading report.json

```jsonc
{ "meta": {...}, "totals": {...}, "skipped": [{ "what": "...", "reason": "..." }], "referenceOnly": [...],
  "accepted": [{ "rule": "focus-ring", "reason": "...", "count": 52, "pages": [...], "examples": [...] }],
  "ratios": [{ "key": "en|index|1440|header|default", "ratio": 0.0031, "diffPixels": 357, "totalPixels": 115200,
               "threshold": 0.02, "pass": true }],   // every pixel crop, passing or not
  "findings": [{
    "id": "a1b2c3d4e5f6",        // stable: page|viewport|locale|component|state|property
    "page": "index", "viewport": 1440, "locale": "en",
    "component": "category-tile > t:cars", "state": "hover",
    "category": "typography|colour|spacing|states|motion|behaviour|icons|flows|pixels|missing|rtl",
    "severity": "high|medium|low",
    "property": "font-size", "ref": "20px", "target": "16px",
    "source": "assets/styles.css:123 (.qb-card)",   // reference file:line when known
    "diff": "diffs/index/header-1440-diff.png",     // pixel findings
    "note": "..." }] }
```

The aggregate CI job writes every leg's `ratios` into one `ratios.json` (artifact `parity-local-ratios`). To compare two
runs (the same commit for the noise floor, or two commits that differ only in pixelmatch):
`node scripts/compare-ratios.js <a/ratios.json> <b/ratios.json>`. A report only: exits 0 whatever the deltas or flips;
non-zero only when the arguments or files are bad, or when no crop is in both tables. The aggregate CI job runs it
against the last green run of `main` and puts the result in the job summary (artifact `parity-local-ratios-comparison`).

How a fix agent should use it:

1. Filter by `page` and `category`, start with `severity: high`.
2. `ref` is what the design computes, `target` what the site computes. `source` points at the reference rule that produces the value.
3. **Check Figma before moving the site toward the reference.** The prototype drifts from Figma in places (see the sweep notes
   in the PR); for those the owner's rule is: the reference decides, unless the page is missing from the HTML.
4. Fix, then re-run only the page: `npm run gate -- --target <url> --pages index --viewports 1440`. A fixed finding disappears; its id never changes
   for the same component/state/property, so ids can be tracked across runs.
5. `missing` findings mean the component or text does not exist on the target. `flows` findings mean the click does not reach the mapped route.
6. Do not edit `reference-icons/` while fixing: import the SVGs from there.

## Layout

```
src/        config, browser, capture (CDP), inpage (browser-side code), matching, compare, unit, motion, icons,
            iconLibrary, pixels, scenarios, flows, rtl, audit (page orchestrator), report, cli,
            referenceScripts (the prototype's CDN scripts from the run's cache), confirm + recapture (the confirmation pass)
src/a11y/   the FE-16.7 axe, RTL and Lighthouse audit (see "Accessibility and Lighthouse audit")
scenarios/  behaviour scenarios + dsl.js
spec/       trimmed reference behaviour inventories, one file per stream (scripts/import-spec.js regenerates them)
reference-icons/  the deduplicated reference SVG icon library + index.json
pages.json  reference page <-> target route, login need, aliases; reference pages with no route
components.json, targets.json  component selectors
test/       unit tests: npm test
```

## Tuning notes (what was damped and why)

See the PR description for the list of noisy rules and how each was damped (borders without width, undrawn outlines, transparent shadow stacks,
modern colour spaces, pill radii, translate-only transforms, same-box padding/gap/line-height, typography on text-less elements, cursor on non-interactive
elements, per-state repeats of default diffs).

Second round, from the triage of the first full report:

- **Accepted differences** are counted once per run under `accepted` (report.json) and "Accepted differences" (report.md), never per element:
  - `focus-ring`: the reference declares no focus style (the browser draws its own `auto` ring) and the owner keeps our accessible ring.
    On focus, outline, ring shadow and border colour are compared only where the reference itself changes them (the auth inputs' border colour).
  - `reference-demo-state` / `reference-sample-data`: texts the prototype shows for its demo user (the FA avatar, the guest header on signed-in
    pages, the EN pill) or as sample data (cities, sample categories, seller and chat names). The list, with the pages each entry applies to,
    is `reference-text.json`.
  - `demo-avatar`: the prototype keeps its demo user's FA avatar in the guest header after Login and Sign Up (mobilemenu.js
    guestHeader). A guest has no avatar, so on pages the target opens signed out the page audit hides it on the reference
    before measuring (a style rule), and the header, its icons and buttons are compared like for like. The owner confirmed
    this rule in PR #300.
- **Template wrappers.** The prototype's engine wraps interpolated values in `span.sc-interp`. When such a wrapper is all a chip holds
  (a city pill), box properties (background, border, radius, padding, shadow, size, transition) are read from the chip, on the target too
  when its text sits the same way; text properties stay on the text element.
- **Text pairing** assigns the closest same-text pairs first, so a text shown twice (a city pill and an ad's location) pairs by position,
  not by document order.
- **Native controls.** A checkbox or radio draws no text, so its font and colour are not compared; the reference's unstyled controls report
  the browser's Arial, 13.33px and default cursor, which are not design values.
- **Shadows** with no offset, blur or spread draw nothing whatever their colour.
- **Keyframes** pair with the animations that run on the target (a page fade with a page-sized wrapper), not with any keyframes the target
  defines; all gaps of a page are one finding.
- **Sweep twins.** A native checkbox or radio pairs with the target's control (or the box painted for a hidden one), not its label; every
  sweep finding notes the target twin's markup. A reference element that is not one of its kind's controls (a list card's heart drawn as a
  styled element) pairs with the target control nearest to where it sits, not the first one on the page.
- Scenario steps are retried once after a short pause before a failure is reported (the reference's own pages settle late at times).

Third round, from the live re-run of the tuned gate:

- **Radii** are capped by the box as laid out, before transforms: the home city pills are tilted, and a tilted pill's bounding rect is taller
  than the pill.
- **Margins and gaps.** A margin on a child and a flex/grid gap on its parent draw the same space, so a margin difference counts only when
  the space each element keeps in its parent's flow (margin plus the gap after it) differs.
- **Texts inside components** are compared in their states only; their resting differences (a city label's gap, its font size) showed up again
  under hover and focus. They are now reported once, at rest, and not at all when the component already reported the same descendant with the same values.
- **Scenario copy** drops icons the reference draws as text characters (✕, ›) and masks data with an observation's `textMask` (the share link);
  the hero category panel's names are API data, so its text is not compared (its count and crop are).
- **Flows** wait for the URL to change (up to 8s) instead of a fixed pause, open the footer accordions and wait for their transition before
  looking for a link, and try a refused click once more on a fresh page.
- **Observations** that find their element on one side only look once more after the page settles (a drawer still sliding in), and one that a
  client-side navigation interrupted is read again. Text kept for screen readers only is not compared as copy. A `textMask` can also be a
  function: the gallery counter compares its place in the set (first, #2, last), not the sample ad's photo count.
- **Demo-user state.** The drawer content and the favourite toggle run signed in, like the drawer flows (the prototype is the demo user's
  session; a guest's heart sends them to /login by design). The toggle saves a favourite, so it runs only against a local target.
- **Sweep.** The prototype numbers its template nodes per layout, so an inventory id can name an icon at another width; such elements, and ones
  the prototype re-rendered before the compare, are listed as warnings instead of being compared.

Fourth round (Track G), from the re-run of 2026-10-21 (831 of its 1,977 findings were the gate's own):

- **The box that owns a text.** Both sides carry text in elements that draw nothing themselves (the prototype's
  `span.sc-interp`, the target's label spans). A text's margin, padding, border, background, cursor, size and transition are
  read from the first box around it that holds the same visible text (a footer heading's `h3`, a tile label's `div`, the
  button around a dropdown's label), on each side; plain text units climb too. Its typography stays on the text element.
  When only one side writes its text itself, the other side's typography is read from the one visible element that writes it.
- **Invisible sizers** (a `visibility: hidden` copy of a combobox label that reserves its width) are not texts, descendants or icons.
- **Keyframes** compare by their frames with the sheet's spacing dropped (`opacity:0` in a minified build is `opacity: 0`).
- **Header icons.** At phone and tablet widths the prototype pins its header icons outside `<header>` (`#qb-mglobe`,
  `#qb-mbell`) and draws the burger in CSS; `components.json` names those roots (`refExtra`) and counts CSS-drawn glyphs
  (`countDrawn`). Language flags never count as glyphs.
- **Inputs** pair by the field they stand for (label), then by type in order; a placeholder goes with its input. A wrapper
  around a field (the inbox search label) pairs with the target's box around the same field; a page chip pairs with a target
  chip in the same state (the prototype's current page is 3, the target's 1).
- **Live data.** `pages.json` `liveData` names the inventory elements that exist only when the target lists data (the
  category's ads, the demo account's saved ads and searches); with an empty list they are listed under "Skipped", not as findings.
- **Flows.** Social sign-in (OAuth) is not followed; clicks that start a conversation, send an offer or a purchase request run
  only against a local target; a category crumb may land on any category page (the prototype sends every one to
  all-categories.html); an inventory selector that names another control at a width (template numbering) is a warning.
- **Auth steps that write.** enter-code is the code step of `/verify-otp?phone=…`, which sends a code on open: its
  `pages.json` entry carries `writes`, so pages, flows and the sweep open it only on a local target (listed under "Skipped"
  on live). send-code is the sent state of `/forgot-password`, compared by the `forgot-password-sent` scenario (local only,
  the submit mails a link). verify-identity is reference-only: its counterpart is the new-device step of `/login`, which
  only the API's new-device check shows. How to compare all three locally: "Auth steps that need a local run" above.
- **A session that runs out.** A signed-in page that lands on `/login` lost the demo session mid-run (the API rotates
  refresh tokens), not the page: the gate signs in again and reopens it once. If that sign-in fails as well the page,
  scenario, flow group or sweep is listed under "Skipped"; if the fresh session still lands on `/login`, the page is reported
  once as `page-unavailable` instead of comparing the login form with it.
- **Accepted differences** (one row each in "Accepted differences"): `arabic-font` (Arabic text in Noto Kufi Arabic),
  `svg-flags` (SVG flags, and the language list's own languages), `auth-static-pill` (the static pill of the auth pages that do
  not load auth.js), `copy-5` (the five strings kept in PR #274, listed in `reference-text.json` with the target's wording),
  `escape-key` (an observation right after Escape where the target closed and the prototype stayed open) and
  `signup-extra-fields` (`components.json` `accepted` on sign-up's card: its height and crop).

Fifth round, from the review of Track G (every rule narrower, nothing dropped without a row under "Accepted differences"):

- **List places.** Only the lists `components.json` names in `placeLists` (per side: the home page's Find Places pills,
  staggered by `nth-child` below 1000 px) give their items a place. An item of such a list (three or more) that sits at
  another place on the other side keeps the margin of that place: its margin difference is counted under `list-place`,
  no longer skipped in silence; its other properties, and the margins of items at the same place, are still compared.
  Every other box has no place, so its margin is always compared: the first live check showed the old rule also hid the
  login card's "or continue with" margin (`22px 0 4px` against `0`), a divider at another index among the card's boxes.
- **Arabic font.** `arabic-font` reads the text the element writes itself (`ownCopy`), not the text of the whole unit, and
  that text must be Arabic with no Latin letter: a Latin heading in a panel that also lists العربية is compared. A
  `font-family` difference counts only when Noto Kufi leads the target's stack (a Latin font ahead of it is a Latin font
  choice); a `rendered-font` one only when Noto Kufi drew the text next to fonts the reference drew with too.
- **Live data in the page audit.** A missing component that `pages.json` `liveData` names (the category's ad card) is a
  warning only while the target page lists none of its items, as in the flows and the sweep; with items listed it is a
  `missing-component` finding.
- **Escape.** Only the first observation after an Escape press may accept a closed target under `escape-key`; a later
  observation compares open and closed again.
- **Language list rows.** The row count of a language list is accepted under `svg-flags` only while the target lists no
  more rows than the reference; the heading is still compared.

Sixth round (DES-04, pairing the right nodes):

- **The box of a text** holds that text and nothing else a person sees. Glyphs drawn as characters (a row's ›) do not
  count, so a row with a caret is measured, not its label span; the climb stops before a parent that puts a photo beside
  the text (a seller's link) and a margin is not read from a wrapper that also holds the form field (a dialog label).
- **A heading pairs with a heading** when a text is shown twice (a breadcrumb and the page title).
- `twins.json` names the Following / Followers tab bar (`users.tabs.states`), which is a container and not one control.

## Accessibility and Lighthouse audit

Two more commands share the gate's browser set-up (locale cookie, the localhost CORS harness, the demo login):

```bash
npm run a11y -- --target http://localhost:3000            # axe + document checks + RTL mirroring, ar and en, 390 and 1440
npm run lighthouse -- --target http://localhost:3000      # Lighthouse mobile + desktop, ar and en (npx lighthouse@13.6.0)
```

- **Pages**: home, category, search, product, seller, companies, login, account and post-ad (`src/a11y/pages.js`), plus
  opened states axe cannot reach otherwise: the phone menu, the phone filter sheet and the login form's errors. A state that
  clicks sends no write: the login errors come from submitting the empty form (checked in the browser), and every request to the
  API that is not a GET is aborted.
- **axe** runs the WCAG 2.0/2.1 A and AA rules, WCAG 2.2 AA (target size) and the best practices; the report counts nodes per
  impact, groups the rules, and lists every failing colour pair separately (colours are reported, never changed by a fix).
- **Document checks**: `lang` and `dir` follow the locale, one `main`, one visible `h1`, no skipped heading level.
- **Signed-in pages** use the demo account when `QB_DEMO_EMAIL`/`QB_DEMO_PASSWORD` are set. Without them a stand-in session
  lives in the browser only (`src/a11y/session-stub.js`): a fixture profile, real public data, and no write leaves the browser.
- **Lighthouse** is not a dependency: it runs through npx at a pinned version, or from `LIGHTHOUSE_CLI` when that names a binary
  of the same version installed once (CI does). It cannot sign in, so it covers the public pages.
  Chrome's throw-away profile goes to the OS temp folder; point `TMP`/`TEMP` elsewhere when that folder is shared.
- Output: `a11y.md`/`a11y.json` and `lighthouse.md`/`lighthouse.json` (plus each run's JSON) under `--out` (default `out/<time>`).

## CI

`.github/workflows/web-quality.yml` runs on pull requests that touch `qbazaar-web/**` or `tools/parity/**` (and on demand). Every job builds
the web once (`.github/actions/web-serve`: npm cache, Next.js build cache) and serves it with `next start` on `localhost:3000`, so the CORS
harness lets it read the production API.

| job | what it runs | fails when |
|---|---|---|
| `Web · Parity gate · en 1440` / `en 744` / `en 390` / `ar RTL` | the gate against `--reference https://qbazzar.github.io/Qbazaar-front/`, one leg per English width plus `--locale ar` at all three; the 1440 leg also runs `npm test` | the run breaks (exit 2) |
| `Web · Parity gate` | `scripts/ci-gate.js`: merges the legs per locale (`parity-report` artifact) and writes the job summary | a finding the baseline does not list (or lists at a lower severity), or a leg without a report |
| `Web · Lighthouse + axe` | `npm run a11y` (`--skip-rtl`: the Arabic leg checks RTL) and `npm run lighthouse -- --forms mobile --runs 3` on home, category, search, product and login; `scripts/ci-quality.js` writes the scores into the job summary (`quality-report` artifact) | mobile performance under 90 on any page or locale (the median run) and under the page's baseline floor, a serious or critical axe node the baseline does not list, a contrast pair not in `accepted-contrast.json`, a document check, or a page that was not audited |

- **Signed-in pages** run only when the repository secrets `QB_DEMO_EMAIL` and `QB_DEMO_PASSWORD` both exist; otherwise the gate lists them
  under "Skipped" and the job summary says so. The values are never printed.
- **Local stack** (`.github/workflows/parity-local.yml`, "Parity · local stack"): the gate against a stack that the job boots inside the
  runner, so the signed-in pages and the pages that write are compared without any secret. It runs on pull requests that touch
  `qbazaar-web/**`, `tools/parity/**`, `qbazaar-api/database/**` or the workflow, on pushes to `main` and on demand. One leg per English
  width plus the Arabic RTL check (`Parity · local stack · en 1440` / `en 744` / `en 390` / `ar RTL`), each booting its own stack so the
  scenarios that save data (a saved search, a favourite, a message) cannot disturb another leg, and a last job (`Parity · local stack`)
  that judges the legs with `scripts/ci-gate.js` against `baseline-local.json`. A leg:
  1. starts a MariaDB service and the API (`qbazaar-api`, `php artisan serve`) with `MAIL_MAILER=log`, no `TWILIO_*` keys, the queue on
     `sync` and the `array` cache, so a one-time code or a mail is written to the API log and nothing is sent;
  2. seeds the design's demo data with `php artisan qbazaar:demo --fresh --users=20 --ads=80 --sync-media`: the design's members, titles,
     prices and photos come from `qbazaar-api/database/seeders/Demo/design` in the repository, so no download is involved;
  3. gives the design's signed-in member (Farah, `buyer@demo.qbazaar.qa`) a password generated by `openssl rand` in the job (the step fails unless exactly one row changed) and the design's two saved searches (BMW 320d and 330e): it is masked,
     kept in a file of the runner's temp dir and handed to the gate step as `QB_DEMO_EMAIL` / `QB_DEMO_PASSWORD`; it is never printed or committed;
  4. writes the ids of the seeded rows that `pages.json` names (`{ad}`, `{privateSeller}`, `{businessSeller}`, `{order}`) to a JSON file and
     points `QB_PARITY_IDS` at it (`src/pages.js`: those ids win over the production ones of `pages.json`). `{order}` is an order of the demo
     member that waits for checkout; when the seed made none for her, one waiting order of another member is handed to her in this throwaway database;
  5. builds the web for that API (`.github/actions/web-serve` with `api-url: http://localhost:8000`) and runs
     `npm run gate -- --target http://localhost:3000 --api http://localhost:8000 --confirm baseline-local.json`.

  Because both origins are local, `writesAllowed` is true: the job compares the twelve signed-in pages plus `users` (`/account/following`,
  `/account/followers`) and `checkout` (`/checkout/{order}`), the signed-in scenarios, flows and sweeps, the pages and scenarios that write
  (`enter-code`, and `send-code.html` and `verify-identity.html` through the `forgot-password-sent` scenario and the `enter-code` audit, see
  "Auth steps that need a local run"), the clicks that save data, and the public pages again on the seeded data. The code step of `/verify-otp`
  needs no code to be read: the gate only opens it. The API allows three code sends a minute per phone and address; the `array` cache lives for one
  request, so those counters never accumulate and no production code or limit is touched (the request ceilings are raised by environment variables).
  `CACHE_STORE=array` also means nothing survives between requests, so a future scenario that verifies a one-time code (which the API keeps in the cache)
  needs another store.
- **The data is the same on every run.** The seeder's ids are random ULIDs, and a fresh seed pins no featured company and gives no business a
  logo, so the home rail showed initials tiles whose colour is a hash of the id: another colour on every leg and every run. Before the API starts
  the job gives each business account one of the design's logo files (the seeder's own media path, by email order), pins every business account
  (up to five) in `business_profiles.featured_position`, and gives the demo user the two saved searches of the design, so the findings of two runs
  on one commit are the same. The step fails when a business has no logo or one is not pinned.
- **Accepted entries.** An entry of `baseline-local.json` with a `why` is a decision, not a measurement. The ones that say "Kept on purpose after the
  design review of #358, #359 and #361" are decisions of the project's design review (the review of those three design pull requests), not of the owner
  personally; each says what was kept. An entry is never accepted because it is a flake: the confirmation rounds drop those, and an element that exists
  only in one state of the fixture (`ss.empty.btn`, the empty saved-search list: `liveData.emptyElements` in `pages.json`) is compared only in that state.
- **Lost coverage fails the local job.** `ci-gate.js --require-coverage` (only the local job passes it) fails when a leg's skipped list holds the demo login,
  `needs the demo login`, or a reason starting `stopped:`, `capture failed` or `run failed`, and names the leg and page in the summary, so a leg that lost its login or
  a phase cannot pass on the strength of having no findings. `--title` and `--baseline-name` give the summary the local job's own name and baseline file.
  The build is also searched for the production API host (client bundle and server output) and the job fails if it is there.
- **Local baseline** (`baseline-local.json`): same format and rules as `baseline.json` (stable ids, severity, `measuredOn`), `parity` section only.
  The findings measured by the first runs of the local stack are listed as open residuals (no `why`); an entry with a `why` is an accepted exception
  inherited from `baseline.json` (`npm run baseline -- --file baseline-local.json --inherit baseline.json --run <id> --head <sha> <parity-report dir>`
  refreshes it from the `parity-local-report` artifact). The job blocks only a new or worse finding. Drop an entry when its task fixes it.
- **Baseline** (`baseline.json`): the owner chose a regression guard in #300. It holds the residuals measured on the code of #300
  while FE-16.17, FE-16.18 and FE-16.7 are open. The
  summaries list them with their numbers; only what is new or worse fails. Parity findings are listed by their stable id with their
  severity; a Lighthouse page under 90 gets a floor (the lowest median of two CI runs minus 3 points of run-to-run spread); axe rules
  are listed per page and width with their node count. Drop an entry when its task fixes it: the summaries name the baseline findings
  a run no longer found and the pages that reached 90. After a fix, or once the demo-account secrets bring the signed-in pages in,
  refresh the parity findings from the run's `parity-report` artifact with
  `npm run baseline -- --run <run id> --head <sha> <parity-report dir>` (a refresh keeps the `why` of the entries that are still found). Delete the file and the `--baseline` and `--confirm` flags of the workflow
  to make both checks strict. One axe entry is not a residual: the owner keeps the home carousel dots as the design draws them
  (target-size, 9 px dots 7 px apart), so that entry stays when FE-16.7 closes and must move with the checks if the file goes.
  Parity entries work the same way: one with a `why` is an accepted exception (owner decision 2026-12-04), not a residual, and
  stays when FE-16.17 closes. Eight differences are accepted this way (44 entries): the header bell's unread dot (`header-icon~2`),
  the home hero category cascade, the seller-individual breadcrumbs, the `seller.tabs` margin and the login password eye (24 px target
  for WCAG 2.2), then the category and parent-category filter panel with its live groups, keyword search and location selects, the
  companies search bar without the design's Distance select (companies have no stored position), and the product seller badge that
  keeps its 16 px at 744 where the design squeezes it beside a short sample name. The gate summary counts them apart ("N residuals,
  M accepted"); FE-16.17 can close when the residuals reach 0.
- **Colour contrast**: only the pairs listed in `accepted-contrast.json` (text on background, with the tokens and where the web draws
  them) are accepted, each while both colours are in `qbazaar-web/styles/design-tokens.css` (the owner keeps the exact design colours,
  never darkened). The job summary lists every accepted pair with its node count. Any other pair blocks, even one of two design
  tokens, like every other serious rule.
- **Stability** (the gate used to fail now and then on pull requests that did not touch the page, and pass on a re-run):
  - The prototype's `engine.js` loads React from unpkg.com in `<head>`. When the CDN answered late, the prototype's own
    DOMContentLoaded scripts (`mobilemenu.js`, `photos.js`) edited the raw template before the engine compiled it, every
    `data-dc-tpl` number after the edit moved by a few, and the inventory selectors named other nodes (the category title, filters
    and list cards at 1440 and 390, the parent-category cards at 744: up to 58 findings at once). The reference contexts now answer
    those two scripts from a copy fetched once per run (`src/referenceScripts.js`), so React is always there first, as on a fast CDN.
  - The web reads the live API, so a slow or failed answer empties a list (the all-categories cards). A failed read through the
    CORS harness is tried once more (writes never are), and each leg runs with `--confirm baseline.json`: the page, width and phase
    (page audit, scenario, flows, inventory sweep) of every new finding is captured up to two more times on a fresh page, and
    only a finding that shows up in every capture fails the check. The others are listed under "Seen once, not confirmed" in the job
    summary and in `report.json` (`unconfirmed`), so a person sees how often a flake comes up; the same ids again and again point at a
    fixture that is not steady. A real regression is in every capture, and a step that failed on the reference side is confirmed the
    same way. More than 10 units with new findings is a change across the site: they are not captured again and every new finding
    counts. A capture that breaks proves nothing, so its findings count too (the gate fails closed).
    A unit with 20 or more new findings in one capture was captured in a broken state (a page without its styles, a reference whose
    template shifted): when its second capture is broken too, with other ids, the findings stay and the check fails (`unstable` in
    the summary). Every dropped unit prints a `::warning::` with its count, the first capture's pictures are kept under
    `first-capture/<page>/` in the leg's artifact, and `network-failures.json` lists the HTTP errors and failed requests of the run
    (origin and path only), reference CDN included. A reference script that could not be fetched at the start is asked for again
    by a later context (at most once a minute) and the run prints a warning naming how many were served from memory.
  - A scenario observation waits for the page's finite CSS animations and transitions (at most 1.5 s), so a dialog is not read
    while it fades in.
- Read a run's reports with `gh run download <run-id> --repo Qbazzar/Qbazaar`.
