# QBazaar — Error Code Catalog

All API errors carry a stable `code` field. Frontend clients use the `message_key`
field for i18n lookup; the `message` is a human-readable fallback in the
requested locale.

> Format: `<DOMAIN>_<NUMBER>` — e.g. `AUTH_001`, `AD_005`.
> Domain prefixes are short upper-case words (`AUTH`, `AD`, `UPLOAD`, …); numbers are zero-padded to 3 digits.
> The code-side list is `qbazaar-api/app/Exceptions/ErrorCode.php` (codes + default HTTP status); keep this file in step with it.

## Cross-cutting

| Code | Meaning | HTTP |
|------|---------|------|
| `VALIDATION_FAILED` | Request body failed validation. `details` carries field errors. | 422 |
| `RATE_LIMIT_EXCEEDED` | Too many requests for the current rate-limit tier. | 429 |
| `SERVER_ERROR` | Unhandled server-side error. | 500 |
| `REQUEST_IN_PROGRESS` | An identical request (same idempotency key, or a concurrent image upload to the same ad) is still running; retry shortly. | 409 |
| `NOT_FOUND` | Unknown route or resource. A missing record bound from the URL answers with its own code instead (`AD_001`, `USER_001`, `OFFER_001`, …). | 404 |
| `FORBIDDEN` | A policy refused the action; domain refusals keep their own codes (`AD_003`, `TICKET_002`, …). | 403 |

## Auth (Sprint 1)

| Code | Meaning | HTTP |
|------|---------|------|
| `AUTH_001` | Invalid credentials (email/phone + password mismatch) | 401 |
| `AUTH_002` | Account suspended | 403 |
| `AUTH_003` | Phone not verified — endpoint requires verified phone | 403 |
| `AUTH_004` | OTP expired | 410 |
| `AUTH_005` | OTP invalid (wrong code, or max attempts exceeded) | 422 |
| `AUTH_006` | Rate limit on auth: OTP or step-up code send inside the cooldown, or the login identifier is locked after repeated failed sign-ins, or the step-up password is locked after repeated wrong ones (`details.retry_after` in seconds) | 429 |
| `AUTH_007` | Email already exists | 422 |
| `AUTH_008` | Phone already exists | 422 |
| `AUTH_009` | Token expired | 401 |
| `AUTH_010` | Token invalid (malformed / revoked) | 401 |
| `AUTH_011` | Registration details required: the email code (or Google/Apple token) is valid but no account exists yet. Resend with `full_name`, `phone`, `account_type`, `accepted_terms`. `details` carries `email`, `ticket` (single-use, 10 minutes; send it instead of the code or token when completing sign-up) and `full_name` when the provider shared it | 422 |
| `AUTH_012` | New-device `challenge_token` is unknown or expired — sign in again to get a new one | 401 |
| `AUTH_013` | Google / Apple `id_token` (or Google code, Facebook access token, sign-up ticket) failed verification (signature, issuer, audience, expiry or unverified email) | 401 |
| `AUTH_014` | Password sign-in is turned off (`AUTH_PASSWORD_LOGIN_ENABLED=false`) — use the email code | 403 |
| `AUTH_016` | The Facebook account shares no email address, so it cannot be linked or used to sign up — add a confirmed email on Facebook or use another sign-in method | 422 |
| `AUTH_015` | That social provider is not configured on the server, or its key endpoint is unreachable | 503 |
| `AUTH_018` | The account has neither a verified phone nor a verified email, so the new-device code has nowhere safe to go — contact support (no tokens are issued) | 403 |
| `AUTH_017` | The new-device code could not be sent by any verified channel (SMS provider or mailer down or not configured). No tokens are issued; try again shortly | 503 |

## Bot protection (Cloudflare Turnstile)

| Code | Meaning | HTTP |
|------|---------|------|
| `TURNSTILE_001` | Turnstile check failed: the `X-Turnstile-Token` header is missing, invalid, expired or already used. Get a fresh token from the widget and retry. Only returned while `TURNSTILE_ENABLED=true`. | 422 |

## Users (Sprint 2)

| Code | Meaning | HTTP |
|------|---------|------|
| `USER_001` | User not found | 404 |
| `USER_002` | Cannot block an admin / super admin | 403 |
| `USER_003` | Cannot block yourself | 422 |
| `USER_004` | Password change, or adding or removing a payout bank account: the current password is wrong (a missing one, or one sent alongside `reauth_code` or by an account without a password, is a `VALIDATION_FAILED` error) | 422 |
| `USER_005` | Account deactivation or deletion: the password confirmation is wrong or missing (for deletion, a missing one, or one sent alongside `reauth_code` or by an account without a password, is a `VALIDATION_FAILED` error) | 422 |
| `USER_006` | A block exists between the two users (either side blocked the other): purchase requests and orders cannot be created | 403 |

## Social (follows, business profiles)

| Code | Meaning | HTTP |
|------|---------|------|
| `FOLLOW_001` | Cannot follow yourself | 422 |
| `FOLLOW_002` | Cannot follow: one of the two users has blocked the other | 403 |
| `BIZ_001` | Only business accounts can have a business profile | 403 |
| `BIZ_002` | A business application is already waiting for review (one open application per user) | 422 |
| `BIZ_003` | The business application was already decided (staff acted on a stale page) | 422 |
| `BIZ_004` | The account is already a verified business | 422 |
| `BIZ_005` | The account is not verified, so there is no badge to revoke | 422 |
| `BIZ_006` | The featured companies list is full (`qbazaar.business.featured_max`) | 422 |
| `BIZ_007` | The company is already featured (staff acted on a stale page) | 422 |
| `BIZ_008` | The company is not featured, so there is nothing to remove | 422 |

## Home curation (admin)

| Code | Meaning | HTTP |
|------|---------|------|
| `HOME_001` | The home section already holds as many picked ads as it shows | 422 |
| `HOME_002` | The ad is already picked for this home section | 422 |

## Categories & Locations (Sprint 3)

| Code | Meaning | HTTP |
|------|---------|------|
| `CAT_001` | Category not found | 404 |
| `LOC_001` | Location not found | 404 |

## Uploads (Sprint 4)

| Code | Meaning | HTTP |
|------|---------|------|
| `UPLOAD_001` | File too large (> `qbazaar.uploads.max_image_size_kb`, 5MB by default) | 413 |
| `UPLOAD_002` | Unsupported MIME type | 422 |
| `UPLOAD_003` | Max images per ad reached (platform setting `ad_max_images`, default 20) | 422 |
| `UPLOAD_004` | File magic bytes mismatch declared MIME | 422 |

## Ads (Sprint 5)

| Code | Meaning | HTTP |
|------|---------|------|
| `AD_001` | Ad not found | 404 |
| `AD_002` | Ad not active — cannot perform this action | 422 |
| `AD_003` | Cannot edit ad you do not own | 403 |
| `AD_004` | Invalid state transition for ad | 422 |
| `AD_005` | Auto-moderation rejected the ad — see rejection_reason | 422 |
| `AD_006` | Daily publish limit reached (platform setting `ad_daily_publish_limit`, rolling 24 h) | 429 |
| `AD_007` | Ad expired | 410 |
| `AD_008` | Cannot perform offers on your own ad | 422 |
| `AD_009` | Ad images required (`qbazaar.ads.min_images`, default 1) | 422 |
| `AD_010` | Custom fields for category did not validate | 422 |
| `AD_011` | Ad cannot be published in its current state | 422 |
| `AD_012` | Image not found for this ad | 404 |

## Search (Sprint 6)

| Code | Meaning | HTTP |
|------|---------|------|
| `SEARCH_001` | Search index temporarily unavailable | 503 |
| `SEARCH_002` | Saved search not found | 404 |
| `SEARCH_003` | Invalid search parameters | 422 |
| `SEARCH_004` | Saved-search limit per user reached | 422 |

## Favorites

| Code | Meaning | HTTP |
|------|---------|------|
| `FAV_001` | Favourites limit per user reached (`qbazaar.favorites.max_per_user`) | 422 |
| `FAV_002` | Favourite-categories limit per user reached (`qbazaar.favorites.max_categories_per_user`) | 422 |

An unknown or hidden category on `PUT /account/favorite-categories/{category}` answers `CAT_001` (404).

## Messaging (Sprint 8)

| Code | Meaning | HTTP |
|------|---------|------|
| `MSG_001` | Recipient has blocked you (or vice versa) | 403 |
| `MSG_002` | Message rate limit exceeded (30/min) | 429 |
| `MSG_003` | Message contains flagged content — review required | 422 |
| `MSG_004` | Conversation not found | 404 |
| `MSG_005` | You are not a participant of this conversation | 403 |
| `MSG_006` | Cannot start a conversation about your own ad | 422 |
| `MSG_007` | Message not found (e.g. invalid `before` cursor) | 404 |
| `MSG_008` | The seller does not accept chat messages or offers | 403 |

## Offers (Sprint 9)

| Code | Meaning | HTTP |
|------|---------|------|
| `OFFER_001` | Offer not found | 404 |
| `OFFER_002` | Offer expired | 410 |
| `OFFER_003` | Offer already actioned (accepted / rejected) | 422 |
| `OFFER_004` | Only the seller can accept / reject | 403 |
| `OFFER_005` | Buyer already has a pending offer on this ad | 422 |
| `OFFER_006` | Cannot make an offer on your own ad | 422 |
| `OFFER_007` | Ad must be active to receive an offer | 422 |
| `OFFER_008` | Offer is not in a pending state | 422 |
| `OFFER_009` | Not authorised to act on this offer | 403 |
| `OFFER_010` | Another offer on this ad has already been accepted | 422 |
| `OFFER_011` | No counter-offer rounds left for this side | 422 |

## Reports (Sprint 10)

| Code | Meaning | HTTP |
|------|---------|------|
| `REPORT_001` | Cannot report yourself | 422 |
| `REPORT_002` | Already reported this target within the duplicate-window (7 days default) | 429 |
| `REPORT_003` | The target_type/target_id pair does not resolve to an existing record, or a reported conversation/message the reporter is not a participant of | 422 |
| `REPORT_004` | The report does not exist or is not the caller's own | 404 |

## Notifications (Sprint 10)

| Code | Meaning | HTTP |
|------|---------|------|
| `NOTIF_001` | Notification not found | 404 |
| `NOTIF_002` | Device token invalid | 422 |
| `NOTIF_003` | Notification exists but belongs to another user | 403 |

## CMS & Support (Sprint 12)

| Code | Meaning | HTTP |
|------|---------|------|
| `CMS_001` | Page not found | 404 |
| `HELP_001` | Article not found | 404 |
| `HELP_002` | Help category not found | 404 |
| `TICKET_001` | Support ticket not found | 404 |
| `TICKET_002` | Not allowed to act on this ticket | 403 |
| `TICKET_003` | Invalid ticket status change | 422 |

## Reviews

| Code | Meaning | HTTP |
|------|---------|------|
| `REVIEW_001` | Not eligible: the order is not a completed order of yours (or its ad was permanently deleted) | 403 |
| `REVIEW_002` | This order has already been reviewed | 422 |
| `REVIEW_003` | You cannot review yourself: the caller is the seller of the order | 422 |

## Saved addresses

| Code | Meaning | HTTP |
|------|---------|------|
| `ADDRESS_001` | Address not found (or owned by someone else) | 404 |
| `ADDRESS_002` | The saved-address limit (`qbazaar.account.max_addresses`, 10) is reached | 422 |

## Data export

| Code | Meaning | HTTP |
|------|---------|------|
| `EXPORT_001` | The export download link was already used, has expired, or the export is not ready | 410 |

## Account changes (email / phone, password, deletion)

| Code | Meaning | HTTP |
|------|---------|------|
| `ACCOUNT_001` | The step-up code from `POST /account/reauth-code` is wrong, expired or already used (email and phone changes, and `reauth_code` on the password change, the account deletion and adding or removing a payout bank account) | 422 |
| `ACCOUNT_002` | The email-change link was already used or the account email changed since it was sent | 410 |
| `ACCOUNT_003` | Account deletion refused: the user still owes commission to the platform. `details.amount` (decimal string) / `details.currency` carry the debt; settle it first. While the payments switch is off this never blocks (the debt cannot be paid; the ledger rows stay) | 422 |
| `ACCOUNT_004` | Account deletion refused: the user has an order in progress (created, awaiting handover or disputed) as buyer or seller. `details.order_id` names one | 422 |
| `ACCOUNT_005` | Account deletion refused: the user still has money in their wallet. `details.amount` / `details.currency` carry the balance; withdraw it first. While the payments switch is off the message says to contact support and `details` carries no amount | 422 |
| `ACCOUNT_006` | Account deletion refused: the user has a withdrawal or a commission settlement waiting for review. `details.withdrawal_id` or `details.settlement_id` names it; it clears once finance staff pay, approve or reject it. While the payments switch is off the message says to contact support | 422 |
| `ACCOUNT_007` | The account is a shared demo account (`users.is_demo`): its password, email, phone, sessions, two-factor and deletion cannot be changed. Staff demo accounts cannot change their own profile either | 403 |

## Payments switch

| Code | Meaning | HTTP |
|------|---------|------|
| `PAYMENTS_001` | The platform's payments switch is off (`DELETE /account/bank-accounts/{id}` stays open on purpose, so people can delete their own data), so buying a promotion, paying a commission settlement, requesting a withdrawal and adding a payout bank account are refused. Reading wallet, settlement, withdrawal and bank-account history keeps working. `GET /settings/public` tells clients (`data.features.payments`). | 403 |

## Orders (M1b)

| Code | Meaning | HTTP |
|------|---------|------|
| `ORDER_001` | Order not found, or the caller is neither its buyer nor its seller | 404 |
| `ORDER_002` | The order's status does not allow this move (e.g. confirming the handover before checkout, cancelling a completed order). `details.from` / `details.to` carry the statuses | 422 |
| `ORDER_003` | The ad already has an open order (created, awaiting handover or disputed) | 422 |
| `ORDER_004` | The seller's unpaid commission has reached the debt ceiling (admin setting); they take no new orders until they settle | 422 |
| `ORDER_005` | The caller takes part in the order but may not do this (e.g. the buyer confirming the handover) | 403 |

## Wallet (M1b)

| Code | Meaning | HTTP |
|------|---------|------|
| `WALLET_001` | The wallet balance is not enough for this payment or withdrawal | 422 |
| `WALLET_002` | The settlement is larger than the commission the seller owes | 422 |
| `WALLET_003` | The withdrawal or the wallet-paid promotion is larger than the withdrawable amount (wallet balance minus the commission owed, never below zero); `details.withdrawable` holds the amount that can be withdrawn | 422 |

## Settlements, withdrawals and bank accounts (M1b, BE-14.39)

| Code | Meaning | HTTP |
|------|---------|------|
| `SETTLEMENT_001` | The seller already has a bank-transfer settlement waiting for review | 422 |
| `SETTLEMENT_002` | The settlement was already approved or rejected (admin) | 422 |
| `WITHDRAWAL_001` | The withdrawal was already paid or rejected (admin) | 422 |
| `WITHDRAWAL_002` | The caller has no bank account to pay into; add one first | 422 |
| `WITHDRAWAL_003` | The bank account was added too recently to receive withdrawals; `details.available_at` says when it opens, `details.bank_account_id` which account | 422 |
| `BANK_001` | Bank account not found, or it belongs to someone else | 404 |
| `BANK_002` | The caller already has the maximum number of bank accounts | 422 |
| `BANK_003` | This IBAN is already saved on the caller's account | 422 |

## Order disputes (M1b, BE-14.39)

| Code | Meaning | HTTP |
|------|---------|------|
| `DISPUTE_001` | The buyer can no longer report a problem: the order was not handed over yet, the window (admin setting) has passed, or a problem was already reported | 422 |

## Purchase requests and checkout (M1b)

| Code | Meaning | HTTP |
|------|---------|------|
| `PURCHASE_001` | Purchase request not found, or the caller is neither its buyer nor its seller | 404 |
| `PURCHASE_002` | The buyer already has a pending purchase request on this ad | 422 |
| `PURCHASE_003` | The purchase request is no longer pending (accepted, rejected or cancelled) | 422 |
| `PURCHASE_004` | The caller takes part in the request but may not do this (e.g. the buyer accepting it) | 403 |
| `PURCHASE_005` | The seller cannot send a purchase request on their own ad | 422 |
| `PURCHASE_006` | The ad cannot be bought now: not publicly listed, a "wanted" ad, or without a fixed price | 422 |
| `PURCHASE_007` | More units than the ad offers (`ads.quantity`) | 422 |
| `CHECKOUT_001` | Delivery was chosen but the ad is pickup only | 422 |

## Paid promotion (M1b)

| Code | Meaning | HTTP |
|------|---------|------|
| `PROMOTION_001` | The ad already has an open promotion of this type (active, or waiting for the bank transfer to be confirmed) | 422 |
| `PROMOTION_002` | The promotion's status does not allow this move (e.g. confirming a transfer that was already confirmed or rejected) | 422 |
| `PROMOTION_003` | A bank-transfer promotion cannot be confirmed because its ad is no longer publicly listed; finance rejects the transfer with a reason instead | 422 |
| `PROMOTION_004` | An admin cancels an active promotion with a refund amount that no longer matches the pro rata amount they reviewed; the amount is shown again to confirm | 422 |

---

## Guidelines

- **Stability:** Once a code ships, it MUST NOT change meaning. If the meaning changes, introduce a new code.
- **Frontend behavior:** clients should switch on `code`, not on `message`. The message is for fallback display only.
- **i18n:** `message_key` maps 1:1 to a key in `lang/{ar,en}/errors.php` on the backend, and to a key in `i18n/{ar,en}.json` on the frontend.
- **Adding a new code:** add to this file in the relevant sprint section, increment the number, and reference the spec PR.
