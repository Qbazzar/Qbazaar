# QBazaar acceptance run (recorded)

Plays the client's acceptance axes on the website like a person would, in English and Arabic, at phone width
(360 / 390 / 430) and desktop (1440), and records one video per scenario (one per person when two accounts talk).

It runs only in CI: workflow **Acceptance · recorded run** (`.github/workflows/acceptance.yml`, manual or on a pull
request touching this folder). The workflow boots a throwaway stack inside the runner (MariaDB, API with the demo
seed, a queue worker, the built web) and uploads the artifact `acceptance-recorded-run-<run id>`:

- `results.json`: per scenario the axis, English and Arabic title, result, retries, duration, video files, steps.
- `videos/*.webm`, `screenshots/*.jpg`.

## Safety

- Every origin must be local (`lib/env.ts`, the workflow's first step and the web build check). Requests to any
  other host are aborted in the browser, and one to qbazaar.qa fails the scenario.
- Mail and SMS use the log drivers; one-time codes and reset links are read from the stack's own log
  (`lib/stack.ts`), never from a real provider.
- Accounts are created in the throwaway database with random passwords that are masked in the log
  (`stack/accounts.php`, `accounts.spec.json`). Traces are off; the reporter scrubs passwords and codes from text.

## Axes

A account · B ads · C cash-only deals · D messages, favourites, notifications · E reports, support, blocking ·
F language and layout. A scenario is declared with `scenario({ id, axis, titleEn, titleAr, variants }, body)`
(`lib/scenario.ts`). A scenario that fails because the product is wrong is not bent: it is marked with `knownBug`
(a plain summary and the heading of `PRODUCT-BUGS.md`), runs as an expected failure, and is reported as
`known-failing`. When the bug is fixed the run turns red until the mark is removed.
The same rule is written in `PRODUCT-BUGS.md`.

## What fails a run

- A failed scenario, or a known-bug scenario that now passes (remove the mark).
- An answer of 5xx from the API during a scenario. The media route `/api/v1/media/` is the one exception: it answers
  404 for a photo whose preview is still being made (bug 6), which stays evidence in `debug/` only.
- A scenario that was expected but left no result (`totals.expected`, `totals.ran` and `totals.missing` in
  `results.json`).
- A scenario that passed only on a retry is not red, but it is counted (`totals.passedOnRetry`) and the error of every
  attempt is listed (`attemptErrors`) in `results.json` and in the job summary.
