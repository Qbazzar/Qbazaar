# Product bugs found by the acceptance run

Each entry says what to do, what should happen and what happens. A scenario that fails because of a product bug is
marked with `knownBug` and reported as `known-failing` until the fix is merged; the bug is never hidden by bending the
test. When the bug is fixed the run turns red until the mark is removed. No product code was changed by the acceptance
run.

## Real bugs

### Bug 1: blocked member pages stayed visible (fixed by PR #363, merged)

Scenarios: E9 (and the website part of E5).

Steps: member A blocks member B; still signed in as A, open B's profile `/u/{B}`, B's ad page, `/search` and a leaf
category; then sign in as B and open A's pages.
Expected: neither side sees the other's profile or ads. The API already answered 404 for the pair.
Actual (before the fix): the page kept the anonymous copy it was loaded with and ignored the signed-in 404.
Where: `qbazaar-web/lib/queries/users.ts:59-79` (`initialData`) and `qbazaar-web/app/u/[id]/SellerProfileClient.tsx:26`.
E9 no longer carries the known-bug mark: it must pass now.

### Bug 2: two page loads in a row sign the person out (fixed by PR #365, merged)

Scenarios: C2 (both variants). Run 49109593846.
Steps: signed in as the buyer, open `/ads/{id}` and at once `/ads/{id}/buy`, fill the note, press send.
Expected: the request is sent and the chat opens.
Actual: two session refreshes overlap, the person is signed out and the page goes to `/login?from=/ads/{id}/buy`.
The loss comes through `/api/auth/refresh`, not through a failed API call. The test does not wait or sign in again:
the scenario is the proof of the fix. The run counts every unexpected landing on `/login` (session-lost events) and
saves the failed answers of the API and of `/api/auth/*` in `evidence/debug/<scenario>__api-failures.json`.

### Bug 3: a chat photo is sent as JSON and the API answers 422 (fixed by PR #367, merged)

Scenarios: D2 (both variants). Run 49109593846.
Steps: in a chat, attach a photo and send it.
Expected: the photo appears in the thread.
Actual: the web sends the photo as JSON, the API answers 422, and no image message exists.
The test asks the API for the image message first, so this shows as "no image message".

### Bug 4: not-found pages answer HTTP 200 and hidden payment pages name the feature in the tab title (fixed by PR #367 for the status and PR #364 for the title, both merged)

Scenarios: D8 (deleted ad), C10 (wallet, promotions, promote).
Steps: open the address of a deleted ad; open `/account/wallet`, `/account/promotions`, `/account/ads/{id}/promote`
with payments off.
Expected: the normal not-found page with the status 404 (a signed-in person may keep 200 for an ad: the server cannot
know whether they own it) and the not-found tab title.
Actual: the page shows the not-found text but the status is 200. The wallet, promotions and promote pages sit behind a
client-side sign-in guard. The tab title was not the not-found title (PR #364).
The tests check what the person sees (not-found heading and title, no payment wording), and the 404 status for a
visitor without a session on the deleted ad.

### Bug 5: the right password is refused after a reset (fixed by PR #369, merged)

Scenarios: A5 (first attempt), A10.
Steps: register, ask for a reset link, reset the password (the page signs the member in), sign in with a wrong password,
then with the right one, all inside one minute.
Expected: the right password signs in.
Actual: the API answers 429. The six calls are all counted on the one `throttle:auth` bucket, which allows five a minute per
IP and account. What a member saw: a correct password was refused right after resetting it. PR #369 counts each auth action separately and lifts the 15 minute sign-in lock when a reset succeeds.
A10 covers the real case behind it: five wrong passwords lock the member out, the emailed link resets the password, and
the new password signs in straight away.

### Bug 6: a sent chat photo stays broken until the chat is reopened (fixed by PR #371, merged)

Scenarios: D2 (flaky on the ar phone in run 49121114737).
Steps: in a chat, attach a photo and send it; look at the thread without reloading.
Expected: a loading box, then the photo appears by itself. PR #371 shows a "Getting the photo ready" box (role status) until the preview exists, then the image, and adds the field `media.is_ready`.
Actual: right after sending, the preview is still queued, so the message's `media.url` falls back to the signed original link. The media route answers 404 for that link until the metadata is stripped or a preview exists. The `<img>` asks once and stays broken until the thread is fetched again. Evidence: the first attempt's screenshot shows the broken image with its alt text.
D2 now sends the photo and waits for it to appear without a reload and without reopening the chat, and fails if a broken image is ever visible. The run records every failed image request to `/api/v1/media/` in `debug/<scenario>__api-failures.json`; a 404 there is evidence, not a failure by itself.

### Bug 7: a button pressed in the first moment after a page opens does nothing, and says nothing (fixed by PR #373, merged)

Scenarios: E4 and E5 (English), both attempts, in run 49257926699.
Steps: open a page while signed in and press a button at once (for example the report or support button), before the page has finished restoring the session.
Expected: the press works, or the page tells the person to try again.
Actual: the press is lost without any message. The person sees nothing happen and has to press again.
PR #373 makes a press before the session is restored wait and then run once (block, report, favourite, support form), and a refused code now empties the code boxes. The tests press once, like a person, with no retry.

### Bug 8: sign-in text typed while the page was still loading was lost (fixed by PR #374, merged)

Scenarios: B1 (Arabic) and D2 (English) were flaky in trial run 49649340492: the sign-in stayed on /login.
Steps: open `/login` and start typing the email and password at once, before the page has finished loading.
Expected: what was typed stays in the boxes.
Actual: the page took over `/login` when it finished loading and wiped what was typed, so the person had to type again.
PR #374 keeps what was typed before the page took over, on every public form. PR #377 does the same for the search boxes.

### Bug 9: lines the server writes into a chat followed the account's saved language, not the language of the page (fixed by PR #376, merged)

Scenario: C9 (Arabic run), seen in its video.
Steps: with the website in Arabic and an account whose saved language is English, the seller rejects a purchase request.
Expected: the chat line ("تم رفض طلب الشراء") is in the language of the page, for both sides.
Actual: the line came in the account's saved language (English), mixed into an Arabic page.
Where: lang/en/chat.php and lang/ar/chat.php, `purchase_request.rejected`.
PR #376 sends the page language with every API call and saves it on the account when a signed-in member switches. C9 has a step
that checks the line on both sides.

## Test mistakes that looked like product problems

- A5 (retry): the mail log reader decoded quoted-printable a second time. Laravel's log mailer already decodes it, so a
  token starting with two digits (`token=12ab…`) became a control character. Fixed in lib/auth-flows.ts.
- B3, E2, E3 (Arabic, run 49785929419): the run asked the server for the expected labels in the account's saved
  language (English), so it expected the old, wrong behaviour of bug 9. It now asks in the language of the page.
- D3 (run 49785929419): the send was cut off by an address pattern without a query string; after PR #376 every call
  carries `?lang=`, so nothing was cut and the message was sent. The pattern now allows a query string.
- E5 (run 50095869486): the account was handed a random demo ad that already had an accepted offer, so the server
  rightly refused a new offer (OFFER_010). Only ads without an accepted offer or an order are handed out now.
- E7 (same run): both language runs picked the same ad, so the second chat report was a duplicate and the server
  rightly refused it (REPORT_002). An ad whose chat the reporter already reported is no longer picked.

## By design (not bugs)

These follow the approved design on purpose. They were first listed as bugs by mistake.

- A new chat message has its own unread badge and no bell row.
- The conversation row shows no ad title.
- The report dialog has no free-text field.
- A conversation or a user is reported from the chat menu, not from a separate button.
- The bell's live header already carries the count in its name.
