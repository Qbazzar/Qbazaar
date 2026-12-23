<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Application Messages — English
|--------------------------------------------------------------------------
|
| Used by success responses that surface a `message_key` for the client to
| look up in its own translations bundle. We still send a translated
| `message` alongside, but the contract guarantees `message_key` is stable
| so SDKs can pin against it instead of fragile English copy.
|
*/

return [
    'auth' => [
        'reset_link_sent' => 'If an account exists for that email, a password-reset link has been sent.',
        'password_reset_success' => 'Your password has been reset successfully.',
        'email_verification_sent' => 'A verification link has been sent to your email address.',
        'email_already_verified' => 'Your email address is already verified.',
        'email_verified' => 'Your email address has been verified.',
    ],

    'account_change' => [
        'reauth' => [
            'subject' => 'Your Q Bazaar confirmation code',
            'line_code' => 'Use this code to confirm the change to your account: :code',
            'line_expires' => 'The code expires in :minutes minutes.',
            'line_ignore' => 'If you did not ask for this, someone may be using your account. Sign out of other devices and contact support.',
        ],
        'confirm_email' => [
            'subject' => 'Confirm your new email address',
            'line_intro' => 'Open the link below to use this address for your Q Bazaar account.',
            'action' => 'Confirm email',
            'line_expires' => 'The link expires in :minutes minutes and works once.',
            'line_ignore' => 'If you did not ask for this, ignore this email; nothing will change.',
        ],
        'email_changed' => [
            'subject' => 'Your Q Bazaar email was changed',
            'line_intro' => 'The email address on your Q Bazaar account was changed to :email.',
            'line_not_you' => 'If you did not make this change, contact our support team right away.',
        ],
        'staff_email_changed' => [
            'subject' => 'Your Q Bazaar staff email was changed',
            'line_intro' => 'The email on your Q Bazaar staff account was changed on :when (Qatar time).',
            'line_not_you' => 'If this was not you, contact the administrator immediately.',
        ],
    ],

    'data_export' => [
        'queued' => 'Your data export has been queued. You will receive an email with a download link shortly.',
        'mail' => [
            'subject' => 'Your Q Bazaar data export is ready',
            'greeting' => 'Hello,',
            'line_intro' => 'Your personal data export is ready for download.',
            'action' => 'Download my data',
            'line_expires' => 'This link works once and expires in :hours hours.',
            'line_ignore' => 'If you did not request this export, please contact our support team immediately.',
        ],
    ],

    'support_notifications' => [
        'reply' => [
            'subject' => 'New reply to your support ticket',
            'greeting' => 'Hello,',
            'line_intro' => 'Our support team replied to your ticket ":subject":',
            'action' => 'View ticket',
        ],
    ],

    'ad_notifications' => [
        'approved' => [
            'subject' => 'Your ad is now live',
            'greeting' => 'Hello,',
            'line_intro' => 'Your ad ":title" has been approved and is now active on Q Bazaar.',
            'action' => 'View ad',
            'line_outro' => 'Buyers can now find and message you about this listing.',
        ],
        'rejected' => [
            'subject' => 'We need to review your ad',
            'greeting' => 'Hello,',
            'line_intro' => 'Your ad ":title" needs a few changes before it can go live.',
            'line_reasons' => 'Reasons: :reasons',
            'reasons' => [
                'banned_words' => 'It contains words our policy does not allow.',
                'phone' => 'It contains a phone number — please keep contact details in chat.',
                'external_link' => 'It contains an external link.',
            ],
            'action' => 'Edit my ad',
            'line_outro' => 'Once you update the listing, resubmit it for review.',
        ],
        'expiring_soon' => [
            'subject' => 'Your ad expires soon',
            'greeting' => 'Hello,',
            'line_intro' => 'Your ad ":title" will expire on :expires_at.',
            'action' => 'Renew now',
            'line_outro' => 'Renewing keeps your listing visible for another :days days.',
        ],
        'expired' => [
            'subject' => 'Your ad has expired',
            'greeting' => 'Hello,',
            'line_intro' => 'Your ad ":title" expired and is no longer visible in search.',
            'action' => 'Renew ad',
            'line_outro' => 'You can bring it back live in one click.',
        ],
    ],

    /*
    |------------------------------------------------------------------
    | In-app notification copy
    |------------------------------------------------------------------
    |
    | Used by every Notification's `toArray()` to build the DB-channel
    | payload (title + body). Short, declarative — these render inside the
    | notification bell's compact list, so we keep them under 80 chars where
    | possible and never include HTML.
    */
    'notifications' => [
        'report_actioned' => [
            'title' => 'Thanks for your report',
            'body' => 'We reviewed your report and took action.',
        ],
        'report_dismissed' => [
            'title' => 'Thanks for your report',
            'body' => 'We reviewed your report and found no breach of our rules.',
        ],
        'ad_approved' => [
            'title' => 'Your ad is live',
            'body' => 'Your listing is live. Open its page and respond to enquiries from interested people.',
        ],
        'ad_rejected' => [
            'title' => 'Your ad needs changes',
            'body' => 'Your listing needs changes. Review the details and resubmit.',
        ],
        'ad_expiring_soon' => [
            'title' => 'Your ad expires soon',
            'body' => 'Your ad ":title" will expire on :expires_at. Renew to stay visible.',
        ],
        'ad_expired' => [
            'title' => 'Your ad has expired',
            'body' => 'Your ad ":title" has expired. Renew it in one tap to bring it back.',
        ],
        'ad_renewed' => [
            'title' => 'Your ad was renewed',
            'body' => 'Your ad ":title" is live until :expires_at.',
        ],
        'saved_search_match' => [
            'title' => 'New ad matches your search',
            'body' => 'A new ad ":title" matches your saved search ":search".',
        ],
        'saved_search_digest' => [
            'title' => 'More ads match your searches',
            'body' => '{1} One more new ad matches your saved searches.|[2,*] :count more new ads match your saved searches.',
        ],
        'data_export_ready' => [
            'title' => 'Your data export is ready',
            'body' => 'Tap to download your personal data export.',
        ],
        'account_deletion_on_hold' => [
            'title' => 'Your account deletion is on hold',
            'body_debt' => 'We could not delete your account yet because you still owe :amount QAR in commission. Your request stays pending and goes ahead once the amount is settled.',
            'body_wallet' => 'We could not delete your account yet because you still have :amount QAR in your wallet. Your request stays pending and goes ahead once you withdraw it.',
            'body_open_order' => 'We could not delete your account yet because you have an order in progress. Your request stays pending and goes ahead once the order is completed or cancelled.',
            'body_payout' => 'We could not delete your account yet because a withdrawal or a settlement of yours is waiting for review. Your request stays pending and goes ahead once it is reviewed.',
        ],
        'support_reply' => [
            'title' => 'Support replied to your ticket',
            'body' => 'Our support team replied to ":subject".',
        ],
        'security_alert' => [
            'title' => 'New sign-in detected',
            'body' => 'A new sign-in from :device. If this wasn\'t you, secure your account now.',
        ],
        'step_up_locked' => [
            'title' => 'Account changes paused',
            'body' => 'Several attempts to confirm a change to your account failed, so confirming account changes is paused for :duration. Nothing was changed. If this was not you, sign out of the devices you do not recognise.',
            'duration' => '{1} one minute|[2,*] :count minutes',
            'action' => 'Review active sessions',
        ],
        'message_new' => [
            'title' => 'New message from :name',
        ],
        'offer_created' => [
            'title' => 'New offer',
            'body' => 'You received an offer of :amount :currency on ":title".',
        ],
        'offer_countered' => [
            'title' => 'Counter-offer received',
            'body' => 'You received a counter-offer of :amount :currency on ":title".',
        ],
        'offer_accepted' => [
            'title' => 'Offer accepted',
            'body' => 'Your offer of :amount :currency on ":title" was accepted.',
        ],
        'offer_rejected' => [
            'title' => 'Offer declined',
            'body' => 'Your offer of :amount :currency on ":title" was declined.',
        ],
        'offer_withdrawn' => [
            'title' => 'Offer withdrawn',
            'body' => 'The offer of :amount :currency on ":title" was withdrawn.',
        ],
        'offer_expired' => [
            'title' => 'Offer expired',
            'body' => 'The offer of :amount :currency on ":title" has expired.',
        ],
        'purchase_request_created' => [
            'title' => 'New buy request',
            'body' => 'A buyer wants :quantity of ":title" for :amount :currency.',
        ],
        'purchase_request_updated' => [
            'title' => 'Buy request updated',
            'body' => 'The buy request for ":title" is now :quantity for :amount :currency.',
        ],
        'purchase_request_accepted' => [
            'title' => 'Buy request accepted',
            'body' => 'Your request to buy ":title" was accepted. Complete the checkout.',
        ],
        'purchase_request_rejected' => [
            'title' => 'Buy request declined',
            'body' => 'Your request to buy ":title" was declined.',
        ],
        'purchase_request_cancelled' => [
            'title' => 'Buy request cancelled',
            'body' => 'The buy request for ":title" was cancelled.',
        ],
        'purchase_request_expired' => [
            'title' => 'Buy request expired',
            'body' => 'The seller did not answer your request to buy ":title" in time, so it was closed.',
        ],
        'purchase_request_paid' => [
            'title' => 'Purchase completed',
            'body' => 'The purchase of ":title" is complete.',
        ],
        'system_announcement' => [
            'greeting' => 'Hello,',
            'footer' => 'Thanks for being a part of Q Bazaar.',
        ],
        'ad_price_changed' => [
            'title' => 'Price drop on a favourite',
            'body' => '":title" is now :price :currency (was :previous).',
        ],
        'ad_new_from_followed' => [
            'title' => 'New ad from :name',
            'body' => ':name just posted ":title".',
        ],
    ],

    'finance_notifications' => [
        'action' => 'Open my wallet',
        'settlement_submitted' => [
            'title' => 'Settlement received',
            'body' => 'We received your commission payment of :amount QAR and will confirm it once it reaches our bank account.',
        ],
        'settlement_approved' => [
            'title' => 'Settlement approved',
            'body' => 'Your commission payment of :amount QAR was applied to your balance.',
        ],
        'settlement_rejected' => [
            'title' => 'Settlement rejected',
            'body' => 'Your commission payment of :amount QAR could not be confirmed: :reason',
        ],
        'withdrawal_requested' => [
            'title' => 'Withdrawal requested',
            'body' => 'Your withdrawal of :amount QAR is waiting for review.',
        ],
        'withdrawal_paid' => [
            'title' => 'Withdrawal sent',
            'body' => ':amount QAR was transferred to your bank account (reference :reference).',
        ],
        'withdrawal_rejected' => [
            'title' => 'Withdrawal rejected',
            'body' => 'Your withdrawal of :amount QAR was rejected and the amount is back in your wallet: :reason',
        ],
        'payout_account_added' => [
            'title' => 'Bank account added',
            'body' => 'A bank account ending in :last4 was added to your payouts. If this was not you, remove it, change your password and sign out of other devices.',
            'action' => 'Review my bank accounts',
        ],
    ],

    'activity_notifications' => [
        'greeting' => 'Hello :name,',
        'greeting_anonymous' => 'Hello,',
        'action' => 'View Details',
        'not_recognised' => 'If you don\'t recognise this activity, contact support.',
    ],

    'order_notifications' => [
        'created' => [
            'title' => 'Your order is placed',
            'body' => 'An order for ":title" was placed (:total :currency). Open it to see the next step.',
        ],
        'awaiting_handover' => [
            'title' => 'Order ready for handover',
            'body' => 'The buyer completed the checkout for ":title" (:total :currency). Arrange the handover.',
        ],
        'handed_over' => [
            'title' => 'Order completed',
            'body' => 'The seller confirmed the handover of ":title". Something wrong? You can report a problem for a limited time.',
        ],
        'cancelled' => [
            'title' => 'Order cancelled',
            'body' => 'The order for ":title" was cancelled.',
        ],
        'cancelled_expired' => [
            'title' => 'Order expired',
            'body' => 'The order for ":title" was cancelled because it was not completed in time.',
        ],
        'cancelled_ad_sold' => [
            'title' => 'Order cancelled: ad sold',
            'body' => 'The seller marked ":title" as sold, so your order was cancelled.',
        ],
        'receipt_confirmed' => [
            'title' => 'Buyer confirmed receipt',
            'body' => 'The buyer confirmed they received ":title".',
        ],
        'commission_due' => [
            'title' => 'Commission due',
            'body' => 'A commission of :commission :currency for ":title" was added to your balance due.',
        ],
        'dispute_opened' => [
            'title' => 'Problem reported on an order',
            'body' => 'The buyer reported a problem with ":title". Our team will review it.',
        ],
        'dispute_resolved' => [
            'title' => 'Order dispute resolved',
            'body' => 'Our team ruled on the reported problem with ":title". Open the order for the outcome.',
        ],
        'review_received' => [
            'title' => 'New review on your sale',
            'body' => 'The buyer rated you :rating/5 for ":title".',
        ],
    ],

    'promotion_types' => [
        'highlight' => 'Highlight',
        'push_up' => 'Push up',
        'gallery' => 'Gallery',
        'premium' => 'Premium',
    ],

    // Status only, never a call to buy or promote again: these also reach the
    // app, whose store builds hide paid promotion (Apple and Google billing rules).
    'promotion_notifications' => [
        'activated' => [
            'title' => 'Your promotion is live',
            'body' => 'We received your transfer: ":title" is promoted (:type) for :days days.',
        ],
        'expired' => [
            'title' => 'Your promotion ended',
            'body' => 'The :type promotion of ":title" has ended.',
        ],
        'cancelled' => [
            'title' => 'Your promotion was cancelled',
            'body' => 'Our team cancelled the :type promotion of ":title". Reason: :reason',
        ],
        'cancelled_refunded' => [
            'title' => 'Your promotion was cancelled and refunded',
            'body' => 'Our team cancelled the :type promotion of ":title" and returned :refunded :currency to your wallet. Reason: :reason',
        ],
        'rejected' => [
            'title' => 'Promotion payment not confirmed',
            'body' => 'We could not confirm your transfer of :price :currency for ":title". :reason',
        ],
    ],

    // Staff sanctions, told to the affected user (preset reason only, never the staff note).
    'moderation' => [
        'greeting' => 'Hello,',
        'line_reason' => 'Reason: :reason',
        'action_help' => 'Contact support',
        'line_appeal' => 'If you think this decision is wrong, contact us and we will review it.',
        'reasons' => [
            'spam' => 'Spam or deliberately repeated content.',
            'prohibited_item' => 'An item or service Q Bazaar does not allow.',
            'fraud' => 'Suspected fraud or a scam attempt.',
            'misleading' => 'Misleading or false information.',
            'offensive' => 'Offensive or inappropriate content.',
            'harassment' => 'Abuse or harassment of other users.',
            'duplicate' => 'A duplicate of another listing.',
            'wrong_category' => 'The listing is in the wrong category.',
            'other' => 'A breach of the Q Bazaar terms of use.',
        ],
        'ad_suspended' => [
            'subject' => 'Your ad was suspended',
            'title' => 'Your ad was suspended',
            'line_intro' => 'The Q Bazaar team suspended your ad ":title", and it is no longer shown on the site.',
            'body' => 'We suspended your ad ":title". Reason: :reason',
        ],
        'ad_removed' => [
            'subject' => 'Your ad was removed',
            'title' => 'Your ad was removed',
            'line_intro' => 'The Q Bazaar team removed your ad ":title" from the site.',
            'body' => 'We removed your ad ":title". Reason: :reason',
        ],
        'user_suspended' => [
            'subject' => 'Your account was suspended',
            'title' => 'Your account was suspended',
            'line_intro' => 'The Q Bazaar team suspended your account, and you were signed out of every device.',
            'body' => 'We suspended your account. Reason: :reason',
        ],
    ],
];
