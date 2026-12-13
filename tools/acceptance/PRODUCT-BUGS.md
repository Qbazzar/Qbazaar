# Product bugs found by the acceptance run

Each entry is written for the owner: what to do, what should happen, what happens. Scenarios that hit one are marked
`knownBug` and point here. No product code was changed by the acceptance run.

## Bug 1: blocked member pages stay visible

Scenarios: E9 (and the website part of E5).

Steps:
1. Member A blocks member B (from B's profile page, or from the blocked-users page).
2. Still signed in as A, open B's profile page `/u/{B}` (and B's ad pages).
3. Sign in as B and open A's profile page.

Expected: both sides see "User not found" / "We couldn't find this ad". The API already answers 404 for the pair.

Actual: the page keeps showing the profile. The server renders the anonymous public profile, and the signed-in
request that follows answers 404, but the page keeps the first copy and never shows the not-found view.

Where: `qbazaar-web/lib/queries/users.ts:59-79` (`usePublicProfileQuery` is seeded with `initialData`, so the data is
kept after the error) and `qbazaar-web/app/u/[id]/SellerProfileClient.tsx:26` (`if (data)` is checked before the
404 branch at line 49). The ad page may behave the same way.

## Bug 2: no notification or bell row for a new chat message

Steps: member A sends a chat message to member B; B opens the notifications list.
Expected: a row for the new message, and the bell count goes up.
Actual: no row. The chat notification is a push only.
Where: `qbazaar-api/app/Notifications/Messaging/ChatPushNotification.php:29-35`.

## Bug 3: the conversation row has no ad title

Steps: open the messages list with a conversation about an ad.
Expected: the row names the ad the chat is about.
Actual: the row shows the other member and the last message only.

## Bug 4: the bell badge name has no count

Steps: have unread notifications and inspect the bell button.
Expected: an accessible name that includes the number of unread notifications.
Actual: the name of the button is the label only; the count is not in it.
Where: `qbazaar-web/components/notifications/NotificationsBadge.tsx:42-54`.

## Bug 5: the report dialog has no details field

Steps: open "Report Ad" or "Report" on a profile.
Expected: a free-text details field (the API accepts `description`).
Actual: only the reason list. The reporter cannot explain the problem.
Where: `qbazaar-web/components/reports/ReportDialog.tsx`.

## Bug 6: no way to report a conversation or a message from the website

Steps: open a chat.
Expected: a report entry for the conversation and for a single message (the API supports both targets).
Actual: reports exist for ads and users only. Scenario E7 reports a conversation and a message through the API.
