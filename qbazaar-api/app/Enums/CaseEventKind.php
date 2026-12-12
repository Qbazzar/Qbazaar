<?php

declare(strict_types=1);

namespace App\Enums;

/** What a history row of a report or a support ticket records. */
enum CaseEventKind: string
{
    case FILED = 'filed';
    case STATUS_CHANGED = 'status_changed';
    case ASSIGNED = 'assigned';
    case UNASSIGNED = 'unassigned';
    case ESCALATED = 'escalated';

    /** @return array{ar: string, en: string} */
    public function label(): array
    {
        return match ($this) {
            self::FILED => ['ar' => 'تم تقديم البلاغ', 'en' => 'Filed'],
            self::STATUS_CHANGED => ['ar' => 'تغيّرت الحالة', 'en' => 'Status changed'],
            self::ASSIGNED => ['ar' => 'تم التعيين', 'en' => 'Assigned'],
            self::UNASSIGNED => ['ar' => 'أُلغي التعيين', 'en' => 'Unassigned'],
            self::ESCALATED => ['ar' => 'تم التصعيد', 'en' => 'Escalated'],
        };
    }
}
