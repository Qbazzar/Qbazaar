<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Error Messages — English
|--------------------------------------------------------------------------
|
| Keys mirror ErrorCode::messageKey(), which uses the lower-snake form of
| each enum case: 'errors.<lowercased.dotted.case>'. Keep this file in sync
| with App\Exceptions\ErrorCode whenever new codes are added.
|
*/

return [
    'validation' => [
        'failed' => 'The given data was invalid.',
        'no_markup' => 'The :attribute may not contain < or > characters.',
        'unknown_icon' => 'Choose an icon name from the list.',
        'category_not_selectable' => 'Choose an active sub-category that has no further sub-categories.',
        'location_not_selectable' => 'This location is not available right now. Choose another one.',
        'iban' => 'This IBAN is not valid. Check the full number as it appears on your bank statement.',
    ],

    'rate' => [
        'limit' => [
            'exceeded' => 'Too many requests. Please slow down and try again later.',
        ],
    ],

    'server' => [
        'error' => 'An unexpected error occurred. Please try again later.',
    ],

    'request' => [
        'in' => [
            'progress' => 'The same request is still being processed. Please try again in a moment.',
        ],
    ],

    'auth' => [
        'invalid' => [
            'credentials' => 'Invalid credentials.',
        ],
        'account' => [
            'suspended' => 'This account has been suspended.',
        ],
        'phone' => [
            'not' => [
                'verified' => 'Phone number is not verified.',
            ],
            'exists' => 'A user with this phone number already exists.',
        ],
        'otp' => [
            'expired' => 'OTP has expired.',
            'invalid' => 'Invalid OTP code.',
        ],
        'rate' => [
            'limited' => 'Too many auth requests. Please try again later.',
        ],
        'email' => [
            'exists' => 'A user with this email already exists.',
        ],
        'token' => [
            'expired' => 'The token has expired.',
            'invalid' => 'The token is invalid.',
        ],
        'registration' => [
            'required' => 'No account uses this email yet. Send your name, phone and account type to create one.',
        ],
        'device' => [
            'challenge' => [
                'invalid' => 'The device verification has expired. Please sign in again.',
            ],
            'sms' => [
                'unavailable' => 'We could not send the verification code. Please try again in a moment.',
            ],
            'no' => [
                'channel' => 'We cannot verify this device because your account has no verified phone or email. Please contact support.',
            ],
        ],
        'social' => [
            'token' => [
                'invalid' => 'The sign-in token could not be verified.',
            ],
            'provider' => [
                'unavailable' => 'This sign-in method is not available right now.',
            ],
            'email' => [
                'missing' => 'Your Facebook account did not share an email address, so we cannot sign you in with it. Add a confirmed email to Facebook or use another sign-in method.',
            ],
        ],
        'password' => [
            'login' => [
                'disabled' => 'Password sign-in is turned off. Sign in with an email code instead.',
            ],
        ],
    ],

    'turnstile' => [
        'failed' => 'The security check failed. Please try again.',
    ],

    'not' => [
        'found' => 'The requested resource was not found.',
    ],

    'forbidden' => 'You are not authorised to perform this action.',

    'category' => [
        'not' => [
            'found' => 'Category not found.',
        ],
    ],

    'location' => [
        'not' => [
            'found' => 'Location not found.',
        ],
    ],

    'ad' => [
        'not' => [
            'found' => 'Ad not found.',
            'active' => 'This ad is not currently active.',
            'publishable' => 'This ad cannot be published in its current state.',
        ],
        'edit' => [
            'forbidden' => 'You cannot edit this ad.',
        ],
        'invalid' => [
            'transition' => 'That status change is not allowed.',
            'status_transition' => 'That status change is not allowed.',
        ],
        'auto' => [
            'moderation' => [
                'rejected' => 'The ad was rejected by automated moderation.',
            ],
        ],
        'daily' => [
            'publish' => [
                'limit' => 'You have reached the daily publishing limit.',
            ],
        ],
        'expired' => 'This ad has expired.',
        'own' => [
            'offer' => [
                'forbidden' => 'You cannot place an offer on your own ad.',
            ],
        ],
        'images' => [
            'required' => 'At least one image is required.',
            'too_many' => 'You can attach at most :max images to an ad.',
        ],
        'image' => [
            'not' => [
                'found' => 'Image not found for this ad.',
            ],
        ],
        'custom' => [
            'fields' => [
                'invalid' => 'The custom fields for this category are invalid.',
            ],
        ],
    ],

    'upload' => [
        'too' => [
            'large' => 'The uploaded file is too large.',
        ],
        'invalid' => [
            'mime' => 'The uploaded file type is not allowed.',
        ],
        'max' => [
            'images' => [
                'reached' => 'You have reached the maximum number of images.',
            ],
        ],
        'magic' => [
            'bytes' => [
                'mismatch' => 'The uploaded file failed integrity verification.',
            ],
        ],
    ],

    'search' => [
        'index' => [
            'unavailable' => 'Search is temporarily unavailable. Please try again shortly.',
        ],
        'invalid' => [
            'params' => 'Some of your search filters are invalid.',
        ],
        'saved' => [
            'limit' => 'You have reached the maximum of 10 saved searches.',
            'not' => [
                'found' => 'Saved search not found.',
            ],
        ],
    ],

    'fav' => [
        'limit' => [
            'reached' => 'You have reached the maximum number of favourites. Remove some to add new ones.',
        ],
        'category' => [
            'limit' => [
                'reached' => 'You have reached the maximum number of favourite categories. Remove some to add new ones.',
            ],
        ],
    ],

    'offer' => [
        'not' => [
            'found' => 'Offer not found.',
            'seller' => 'Only the seller can perform this action.',
            'pending' => 'This offer is no longer pending.',
        ],
        'expired' => 'This offer has expired.',
        'already' => [
            'actioned' => 'This offer has already been actioned.',
        ],
        'active' => [
            'exists' => 'You already have a pending offer on this ad.',
        ],
        'own' => [
            'ad' => 'You cannot make an offer on your own ad.',
        ],
        'ad' => [
            'not' => [
                'active' => 'You can only offer on active ads.',
            ],
        ],
        'forbidden' => 'You are not authorised to act on this offer.',
    ],

    'msg' => [
        'blocked' => 'You cannot message this user.',
        'rate' => [
            'limited' => 'You are sending messages too quickly. Please slow down.',
        ],
        'flagged' => 'Your message was blocked by automated moderation.',
        'conversation' => [
            'not' => [
                'found' => 'Conversation not found.',
            ],
            'own' => [
                'ad' => 'You cannot start a conversation about your own ad.',
            ],
        ],
        'not' => [
            'found' => 'Message not found.',
            'participant' => 'You are not a participant of this conversation.',
        ],
        'chat' => [
            'disabled' => 'This seller does not accept messages.',
        ],
    ],

    'report' => [
        'self' => [
            'forbidden' => 'You cannot report yourself.',
        ],
        'duplicate' => 'You have already reported this recently. Please wait before reporting it again.',
        'invalid' => [
            'target' => 'The reported item could not be found.',
        ],
        'not' => [
            'found' => 'Report not found.',
        ],
    ],

    'review' => [
        'not' => [
            'eligible' => 'Not eligible: the order is not a completed order of yours.',
        ],
        'already' => [
            'exists' => 'This order has already been reviewed.',
        ],
        'own' => [
            'ad' => 'You cannot review yourself.',
        ],
    ],

    'notif' => [
        'not' => [
            'found' => 'Notification not found.',
        ],
        'forbidden' => 'You are not authorised to access this notification.',
        'device' => [
            'token' => [
                'invalid' => 'The device token is invalid.',
            ],
        ],
    ],

    'cms' => [
        'page' => [
            'not' => [
                'found' => 'Page not found.',
            ],
        ],
    ],

    'help' => [
        'article' => [
            'not' => [
                'found' => 'Help article not found.',
            ],
        ],
        'category' => [
            'not' => [
                'found' => 'Help category not found.',
            ],
        ],
    ],

    'ticket' => [
        'not' => [
            'found' => 'Support ticket not found.',
        ],
        'forbidden' => 'You are not authorised to access this ticket.',
        'invalid' => [
            'transition' => 'This ticket cannot be updated in its current state.',
        ],
    ],

    'user' => [
        'not' => [
            'found' => 'User not found.',
        ],
        'blocked' => 'You cannot do this because one of you has blocked the other.',
        'block' => [
            'admin' => [
                'forbidden' => 'You cannot block an administrator.',
            ],
            'self' => [
                'forbidden' => 'You cannot block yourself.',
            ],
        ],
        'password' => [
            'current' => [
                'required' => 'The current password is incorrect.',
            ],
        ],
        'deactivation' => [
            'password' => [
                'required' => 'Please provide your password to deactivate the account.',
            ],
        ],
    ],

    'data' => [
        'export' => [
            'link' => [
                'expired' => 'This download link has already been used or has expired. Request a new export from your account.',
            ],
        ],
    ],

    'account' => [
        'recorded_amount' => 'There is still an amount recorded on your account. Contact support and we will sort it out with you, then you can delete your account.',
        'reauth' => [
            'invalid' => 'The confirmation code is wrong or has expired. Request a new code.',
        ],
        'email' => [
            'change' => [
                'link' => [
                    'invalid' => 'This confirmation link has already been used or is no longer valid.',
                ],
            ],
        ],
        'debt' => [
            'outstanding' => 'You still owe :amount QAR in commission. Settle it before deleting your account.',
        ],
        'has' => [
            'open' => [
                'order' => 'You have an order in progress. Complete or cancel it before deleting your account.',
            ],
        ],
        'wallet' => [
            'not' => [
                'empty' => 'You still have :amount QAR in your wallet. Withdraw it before deleting your account.',
            ],
        ],
        'payout' => [
            'pending' => 'You have a withdrawal or a settlement waiting for review. Wait until it is reviewed before deleting your account.',
        ],
        'demo' => [
            'protected' => 'This is a shared demo account, so its password, email, phone, sessions and security settings cannot be changed, and it cannot be deleted.',
        ],
    ],

    'address' => [
        'not' => [
            'found' => 'Address not found.',
        ],
        'limit' => [
            'reached' => 'You have reached the maximum number of saved addresses.',
        ],
    ],

    'follow' => [
        'self' => [
            'forbidden' => 'You cannot follow yourself.',
        ],
        'blocked' => 'You cannot follow this user.',
    ],

    'business' => [
        'account' => [
            'required' => 'This is only available to business accounts.',
        ],
        'application' => [
            'open' => 'You already have a business application under review.',
            'not' => [
                'open' => 'This application has already been reviewed.',
            ],
        ],
        'already' => [
            'verified' => 'This account is already verified.',
            'featured' => 'This company is already featured.',
        ],
        'not' => [
            'verified' => 'This account is not verified.',
            'featured' => 'This company is not featured.',
        ],
        'featured' => [
            'limit' => 'The featured companies list is full. Remove a company first.',
        ],
    ],

    'home' => [
        'section' => [
            'full' => 'This section is full. Remove an ad first.',
            'duplicate' => 'This ad is already in the section.',
        ],
    ],

    'order' => [
        'not' => [
            'found' => 'Order not found.',
        ],
        'invalid' => [
            'transition' => 'This order cannot move to that status.',
        ],
        'ad' => [
            'has' => [
                'active' => [
                    'order' => 'This item already has an order in progress.',
                ],
            ],
        ],
        'seller' => [
            'debt' => [
                'ceiling' => 'The seller has unpaid commission above the allowed limit and cannot take new orders until it is settled.',
            ],
        ],
        'forbidden' => 'You are not allowed to do this on this order.',
    ],

    'wallet' => [
        'insufficient' => [
            'balance' => 'Your wallet balance is not enough for this.',
        ],
        'exceeds' => [
            'commission' => [
                'debt' => 'The amount is more than the commission you owe.',
            ],
            'withdrawable' => 'You can withdraw only what is left of your balance after the commission you owe.',
        ],
    ],

    'settlement' => [
        'pending' => [
            'exists' => 'You already have a settlement waiting for review.',
        ],
        'not' => [
            'pending' => 'This settlement has already been reviewed.',
        ],
    ],

    'withdrawal' => [
        'not' => [
            'pending' => 'This withdrawal has already been reviewed.',
        ],
        'bank' => [
            'account' => [
                'required' => 'Add a bank account before requesting a withdrawal.',
                'on' => [
                    'hold' => 'For your security, a new bank account can receive withdrawals :hours hours after it was added.',
                ],
            ],
        ],
    ],

    'bank' => [
        'account' => [
            'not' => [
                'found' => 'Bank account not found.',
            ],
            'limit' => [
                'reached' => 'You have reached the maximum number of bank accounts.',
            ],
            'duplicate' => 'This IBAN is already saved.',
        ],
    ],

    'dispute' => [
        'window' => [
            'closed' => 'The time to report a problem with this order has passed.',
        ],
    ],

    'purchase' => [
        'request' => [
            'not' => [
                'found' => 'Purchase request not found.',
                'pending' => 'This purchase request is no longer pending.',
            ],
            'open' => [
                'exists' => 'You already have a pending purchase request on this ad.',
            ],
            'forbidden' => 'You are not allowed to do this on this purchase request.',
            'own' => [
                'ad' => 'You cannot buy your own ad.',
            ],
            'ad' => [
                'not' => [
                    'available' => 'This ad cannot be bought right now.',
                ],
            ],
        ],
        'quantity' => [
            'unavailable' => 'The seller does not have that many units.',
        ],
    ],

    'checkout' => [
        'delivery' => [
            'unavailable' => 'The seller does not deliver this item; choose pickup.',
        ],
    ],

    'payments' => [
        'disabled' => 'Online payments, the wallet and paid promotion are not available yet.',
    ],

    'promotion' => [
        'already' => [
            'open' => 'This ad already has this promotion running or waiting for payment.',
        ],
        'invalid' => [
            'transition' => 'This promotion cannot move to that status.',
        ],
        'ad' => [
            'not' => [
                'listed' => 'This ad is no longer listed, so its promotion cannot start. Reject the transfer with a reason instead.',
            ],
        ],
        'refund' => [
            'changed' => 'The refund amount changed since you reviewed it. Open the promotion again and confirm the new amount.',
        ],
    ],

    'pages' => [
        'brand' => 'QBazaar',
        'code_label' => 'Error code',
        'retry_after' => 'You can try again in :seconds seconds.',
        'actions' => [
            'dashboard' => 'Back to the dashboard',
            'login' => 'Sign in',
            'reload' => 'Reload the page',
            'retry' => 'Try again',
        ],
        '401' => [
            'title' => 'Sign-in required',
            'message' => 'Sign in to continue to this page.',
        ],
        '403' => [
            'title' => 'Access denied',
            'message' => 'Your account is not allowed to open this page. Contact a system administrator if you need access.',
        ],
        '404' => [
            'title' => 'Page not found',
            'message' => 'The link is incorrect, or the page was moved or removed.',
        ],
        '405' => [
            'title' => 'Method not allowed',
            'message' => 'This action cannot be done this way. Go back to the previous page and try again.',
        ],
        '419' => [
            'title' => 'Page expired',
            'message' => 'This page was open for too long. Reload it and repeat the action.',
        ],
        '429' => [
            'title' => 'Too many requests',
            'message' => 'You sent more requests than allowed in a short time. Wait a moment, then try again.',
        ],
        '500' => [
            'title' => 'Something went wrong',
            'message' => 'We hit a problem on our side. Nothing was lost, and we are working on it. Please try again shortly.',
        ],
        '503' => [
            'title' => 'Down for maintenance',
            'message' => 'We are updating the system and will be back soon. Thank you for your patience.',
        ],
    ],
];
