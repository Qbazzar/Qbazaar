# Acceptance map: accounts (axis 1) and permissions (axis 7)

One line per client requirement. Paths are relative to the repository root; the quoted text is the test name.
Tests marked NEW were added for the acceptance review.

## Axis 1: account and verification

| Requirement | Proof |
|---|---|
| A new user can register with email, phone and password | `qbazaar-api/tests/Feature/Auth/RegisterEndpointTest.php`; web `qbazaar-web/components/auth/RegisterForm.test.tsx` "creates the account, signs the visitor in and sends them to confirm their phone" (NEW) |
| Registration form refuses bad input and shows server refusals (email or phone taken) | `RegisterForm.test.tsx` "refuses an empty form...", "refuses a weak password...", "says so under the email field when the email is already registered", "says so under the phone field when the phone is already registered" (NEW) |
| A new user can also sign up with an emailed code | `qbazaar-api/tests/Feature/Auth/EmailCodeSignInTest.php` "asks for sign-up details without spending the code, then creates a passwordless account" |
| Login works and a wrong password is refused | `qbazaar-api/tests/Feature/Auth/LoginEndpointTest.php`; `qbazaar-web/components/auth/LoginForm.test.tsx` |
| Repeated wrong passwords lock the account across addresses | `qbazaar-api/tests/Feature/Auth/AbuseRateLimitsTest.php` "locks the identifier after repeated failures from different IPs" |
| A new device must confirm by SMS before it gets a session | `qbazaar-api/tests/Feature/Auth/NewDeviceCheckTest.php` "holds a new device at an SMS challenge without issuing tokens" |
| Access recovery by email link; an unknown address reveals nothing | `qbazaar-api/tests/Feature/Auth/ForgotPasswordEndpointTest.php` "returns 202 for an unknown email and dispatches no notification" |
| A reset link works once only | `qbazaar-api/tests/Feature/Auth/ResetPasswordEndpointTest.php` "refuses a reset link that was already used once" (NEW) |
| A reset link expires | `ResetPasswordEndpointTest.php` "refuses a reset link after its lifetime has passed" (NEW) |
| The reset page tells the user when their link is used or expired, and handles a weak or mismatched password | `qbazaar-web/components/auth/ResetPasswordForm.test.tsx` "tells the user when the link was already used or has expired", "refuses a weak new password...", "refuses two passwords that do not match", "changes the password with the link's token, signs the user in and opens the account" (NEW) |
| Wrong phone code: refused, then the code is burnt after the attempt budget | `OtpVerifyEndpointTest.php` "returns AUTH_005 (422) for a wrong code", "burns the row after max attempts and refuses further tries with AUTH_005" |
| Wrong emailed code: burnt after five tries | `EmailCodeSignInTest.php` "burns the code after five wrong attempts" |
| Wrong new-device SMS code: refused, then burnt so even the right code fails | `NewDeviceCheckTest.php` "rejects a wrong SMS code"; "burns the SMS code after too many wrong tries, so even the right code is then refused" (NEW) |
| Code checks are rate limited | `AbuseRateLimitsTest.php` "limits verification attempts per IP and phone"; `EmailCodeSignInTest.php` "caps code checks from one address whatever email they name" |
| Expired phone code gives 410 | `OtpVerifyEndpointTest.php` "returns AUTH_004 (410) when the OTP has expired" |
| Expired emailed code gives 410 | `EmailCodeSignInTest.php` "rejects a code older than ten minutes" |
| Expired new-device SMS code gives 410 | `NewDeviceCheckTest.php` "refuses an SMS code that has expired, with the expired-code answer" (NEW) |
| A phone code cannot be used a second time | `OtpVerifyEndpointTest.php` "refuses a phone code that already worked once" (NEW) |
| An emailed code cannot be used a second time | `EmailCodeSignInTest.php` "signs an existing user in, marks the email verified and spends the code" |
| A new-device challenge cannot be used a second time | `NewDeviceCheckTest.php` "cannot reuse a challenge once it is completed" |
| Asking for a new phone code cancels the previous one | `OtpResendEndpointTest.php` "replaces the previous active OTP row when called outside the cooldown"; `OtpVerifyEndpointTest.php` "only matches the latest active OTP when send-otp was called twice" |
| Asking for a new emailed code cancels the previous one | `EmailCodeSignInTest.php` "makes the earlier email code useless once a new one is requested" (NEW) |
| Asking for a new new-device SMS code cancels the previous one | `NewDeviceCheckTest.php` "replaces the earlier SMS code when the user signs in again after the wait" (NEW) |
| Codes cannot be requested again too fast or too often | `OtpResendEndpointTest.php` "refuses a second resend inside the 60-second cooldown window", "refuses resend after the per-phone hourly ceiling is reached"; `NewDeviceCheckTest.php` "does not send a second SMS inside the cooldown" |
| Some actions need a verified phone | `qbazaar-api/tests/Feature/Auth/PhoneVerifiedRoutesTest.php` "blocks publishing an ad until the phone is verified" |
| After login the user returns to the page they started from | `qbazaar-web/components/auth/LoginForm.test.tsx` "signs in for this browser session and returns to the page the user came from"; `qbazaar-web/lib/auth/phone-gate.test.ts` "sends guests to login with the return path" |
| After a new-device check the user returns to the page they started from | `qbazaar-web/components/auth/DeviceVerificationStep.test.tsx` "finishes the sign-in with the code and keeps the remember choice" |
| After sign-up and phone confirmation the user returns to the page they started from | `RegisterForm.test.tsx` "keeps the page the visitor started from, so confirming the phone lands them back there"; `LoginForm.test.tsx` "keeps the page the visitor came from on the link to create an account"; `phone-gate.test.ts` "registerHref" cases (NEW) |
| An outside address in the return link is never followed | `RegisterForm.test.tsx` "never carries an outside address ... into the sign-up journey"; `LoginForm.test.tsx` "ignores an outside address ... after sign-in and opens the home page"; `qbazaar-web/lib/navigation/safe-return-to.test.ts` (NEW and existing) |

Mobile return-to-task is tracked separately in the mobile repository.

## Axis 7: permissions, enforced on the server

| Requirement | Proof |
|---|---|
| A stranger cannot add, delete or re-order photos on someone else's ad | `qbazaar-api/tests/Feature/Security/StrangerAccessTest.php` "stops a stranger from uploading photos...", "...deleting a photo...", "...re-ordering the photos..." (NEW); the owner still can: "lets the owner manage the same photos the stranger was refused" |
| A stranger cannot publish someone else's draft | `qbazaar-api/tests/Feature/Ads/AdPublishEndpointTest.php` "refuses to publish someone else's draft" |
| Anyone who can see an ad may ask to buy it; an ad the buyer cannot see answers 404 like the ad page; sellers cannot buy their own ad; guests are refused | `StrangerAccessTest.php` "lets any verified signed-in user ask to buy a live ad, but not the ad's own seller", "hides an ad the buyer cannot see, answering as if it did not exist" (draft, expired, pending review, suspended seller: 404 AD_001), "tells the buyer a sold ad can no longer be bought" (422), "refuses a guest who tries to ask to buy" (NEW; the rule is now a policy: `qbazaar-api/app/Policies/PurchaseRequestPolicy.php`) |
| A stranger cannot edit, accept, reject or cancel someone else's purchase request | `StrangerAccessTest.php` "stops a stranger from editing or rejecting someone else's purchase request" (NEW); `PurchaseRequestEndpointTest.php` "hides a request from everyone but its buyer and seller", "lets only the seller accept or reject" |
| A stranger cannot accept, counter, reject or withdraw someone else's offer; each side keeps to its own action | `AcceptOfferEndpointTest.php` "returns 404 for non-participants"; `CounterOfferEndpointTest.php` "returns 404 to non-participants"; `StrangerAccessTest.php` "stops a stranger from rejecting or withdrawing someone else's offer", "keeps each side of an offer to its own action" (NEW) |
| A stranger cannot see or act on someone else's order; each side keeps to its own action | `OrderEndpointTest.php` "hides an order from everyone but its two participants"; `OrderReviewEndpointTest.php` "hides the order from a stranger"; `StrangerAccessTest.php` "stops a stranger from reporting a problem with, or confirming receipt of, someone else's order", "keeps each side of an order to its own action" (NEW) |
| A stranger cannot see someone else's wallet lines | `qbazaar-api/tests/Feature/Wallet/WalletEndpointTest.php` "never shows another user's or the platform's lines" |
| A stranger cannot see someone else's withdrawals or settlements, or pay out to someone else's bank account | `WithdrawalEndpointTest.php` "lists only the caller's withdrawals", "pays only into the caller's own bank account"; `SettlementEndpointTest.php` "lists only the caller's settlements, newest first" |
| A stranger cannot see or delete someone else's bank account | `BankAccountEndpointTest.php` "hides other users' accounts" |
| A stranger cannot promote someone else's ad | `PromotionEndpointsTest.php` "hides other people's ads behind AD_001" |
| A stranger cannot read or reply on someone else's support ticket | `SupportTicketsEndpointTest.php` "shows the owner's ticket with its thread oldest first and hides others' tickets"; `StrangerAccessTest.php` "stops a stranger from replying on someone else's support ticket" (NEW) |
| A stranger cannot change or delete someone else's saved search | `SavedSearchesTest.php` "returns SEARCH_SAVED_NOT_FOUND when deleting someone else's saved search"; `StrangerAccessTest.php` "stops a stranger from renaming or switching alerts on someone else's saved search" (NEW) |
| A stranger cannot read, mark or delete someone else's notifications | `MarkReadEndpointTest.php` "returns NOTIF_FORBIDDEN when notification belongs to another user"; `DeleteNotificationTest.php`; `MarkAllReadEndpointTest.php` "marks every unread notification as read for the caller"; `NotificationsIndexEndpointTest.php` "never leaks other users notifications" |
| A stranger cannot read other people's conversations or messages | `qbazaar-api/tests/Feature/Messaging` (non-participants get 404); `qbazaar-api/tests/Feature/Messaging/BroadcastingAuthEndpointTest.php` "denies a conversation channel to a non-participant" |
| Staff roles reach only what their permissions allow, on the real routes | `qbazaar-api/tests/Feature/Manage/AdminPermissionMatrixTest.php` (every admin route needs a permission; 403 per role); `AdminRolePermissionMatrixTest.php`; `StaffHierarchyTest.php` |
| Regular users cannot enter the admin area | `AdminPermissionMatrixTest.php` "refuses non-staff users" |
