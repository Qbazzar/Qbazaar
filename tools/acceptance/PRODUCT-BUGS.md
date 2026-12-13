# Product bugs found by the acceptance run

Each entry says what to do, what should happen and what happens. A scenario that fails because of a product bug stays
red in the run until the fix is merged; the bug is never hidden by bending the test. No product code was changed by
the acceptance run.

## Real bugs

### Bug 1: blocked member pages stayed visible (fixed by PR #363, merged)

Scenarios: E9 (and the website part of E5).

Steps: member A blocks member B; still signed in as A, open B's profile `/u/{B}`, B's ad page, `/search` and a leaf
category; then sign in as B and open A's pages.
Expected: neither side sees the other's profile or ads. The API already answered 404 for the pair.
Actual (before the fix): the page kept the anonymous copy it was loaded with and ignored the signed-in 404.
Where: `qbazaar-web/lib/queries/users.ts:59-79` (`initialData`) and `qbazaar-web/app/u/[id]/SellerProfileClient.tsx:26`.
E9 no longer carries the known-bug mark: it must pass now.

### Bug 2: two page loads in a row sign the person out (fix: PR #365)

Scenarios: C2 (both variants). Run 49109593846.
Steps: signed in as the buyer, open `/ads/{id}` and at once `/ads/{id}/buy`, fill the note, press send.
Expected: the request is sent and the chat opens.
Actual: two session refreshes overlap, the person is signed out and the page goes to `/login?from=/ads/{id}/buy`.
The loss comes through `/api/auth/refresh`, not through a failed API call. The test does not wait or sign in again:
the scenario is the proof of the fix. The run counts every unexpected landing on `/login` (session-lost events) and
saves the failed answers of the API and of `/api/auth/*` in `evidence/debug/<scenario>__api-failures.json`.

### Bug 3: a chat photo is sent as JSON and the API answers 422 (fix: branch fix/chat-photo-and-missing-pages)

Scenarios: D2 (both variants). Run 49109593846.
Steps: in a chat, attach a photo and send it.
Expected: the photo appears in the thread.
Actual: the web sends the photo as JSON, the API answers 422, and no image message exists.
The test asks the API for the image message first, so this shows as "no image message".

### Bug 4: not-found pages answer HTTP 200 (fix: branch fix/chat-photo-and-missing-pages, and PR #364 for the tab title)

Scenarios: D8 (deleted ad), C10 (wallet, promotions, promote).
Steps: open the address of a deleted ad; open `/account/wallet`, `/account/promotions`, `/account/ads/{id}/promote`
with payments off.
Expected: the normal not-found page with the status 404 (a signed-in person may keep 200 for an ad: the server cannot
know whether they own it) and the not-found tab title.
Actual: the page shows the not-found text but the status is 200. The wallet, promotions and promote pages sit behind a
client-side sign-in guard. The tab title was not the not-found title (PR #364).
The tests check what the person sees (not-found heading and title, no payment wording), and the 404 status for a
visitor without a session on the deleted ad.

## By design (not bugs)

These follow the approved design on purpose. They were first listed as bugs by mistake.

- A new chat message has its own unread badge and no bell row.
- The conversation row shows no ad title.
- The report dialog has no free-text field.
- A conversation or a user is reported from the chat menu, not from a separate button.
- The bell's live header already carries the count in its name.
