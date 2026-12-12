<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Contracts\Badgeable;

/**
 * Lifecycle of a moderation report.
 *
 *  - PENDING   → fresh, awaiting admin review (default).
 *  - REVIEWED  → an admin has looked but taken no action yet (kept for audit).
 *  - DISMISSED → admin decided the report does not warrant action.
 *  - ACTIONED  → admin acted (suspended user / hid ad / deleted message …).
 *
 * Only PENDING is mutable from the user's side (they can't transition, but
 * the duplicate-report guard relies on PENDING vs terminal). Admin
 * transitions happen in the admin panel's reports queue (/admin/reports).
 */
enum ReportStatus: string implements Badgeable
{
    case PENDING = 'pending';
    case REVIEWED = 'reviewed';
    case DISMISSED = 'dismissed';
    case ACTIONED = 'actioned';

    /** An outcome the reporter is told about: the staff decided to act or not to act. */
    public function isOutcome(): bool
    {
        return $this === self::ACTIONED || $this === self::DISMISSED;
    }

    /**
     * @return array{ar: string, en: string}
     */
    public function label(): array
    {
        return match ($this) {
            self::PENDING => ['ar' => 'بانتظار المراجعة', 'en' => 'Pending review'],
            self::REVIEWED => ['ar' => 'تمت المراجعة', 'en' => 'Reviewed'],
            self::DISMISSED => ['ar' => 'مرفوض', 'en' => 'Dismissed'],
            self::ACTIONED => ['ar' => 'تم اتخاذ إجراء', 'en' => 'Actioned'],
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::PENDING => 'warning',
            self::REVIEWED => 'info',
            self::DISMISSED => 'neutral',
            self::ACTIONED => 'success',
        };
    }
}
