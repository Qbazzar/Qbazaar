<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The queues Horizon runs, one supervisor each, so slow work on one queue
 * (image conversions, sweeps) can never hold back another (chat broadcasts).
 */
enum QueueName: string
{
    /** WebSocket broadcasts and chat pushes: seconds matter. */
    case REALTIME = 'realtime';

    /** Mail, push, SMS and inbox notifications, plus their audience fan-out. */
    case NOTIFICATIONS = 'notifications';

    /** Verification codes by SMS: a person is waiting, so nothing else shares it. */
    case OTP = 'otp';

    case DEFAULT = 'default';

    /** Scout index writes, retried while Meilisearch restarts. */
    case SEARCH = 'search';

    /** CPU-bound image work. */
    case MEDIA = 'media';

    /** Short sweeps and batches that run every few minutes: never urgent. */
    case LOW = 'low';

    /** Exports, the deletion sweep and the ledger reconcile: minutes long, so they never hold up {@see self::LOW}. */
    case LONG = 'long';
}
