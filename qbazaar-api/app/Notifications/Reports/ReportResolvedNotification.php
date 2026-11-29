<?php

declare(strict_types=1);

namespace App\Notifications\Reports;

use App\Enums\Language;
use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\User;
use App\Notifications\Channels\PushChannel;
use App\Notifications\Concerns\DeliversOnNotificationsQueue;
use App\Notifications\Concerns\SendsPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Tells the reporter how their report ended. It says only whether action
 * was taken, never what: the reported person's sanctions are not the
 * reporter's business.
 */
class ReportResolvedNotification extends Notification implements ShouldQueue
{
    use DeliversOnNotificationsQueue, Queueable, SendsPush;

    public function __construct(public readonly Report $report) {}

    /**
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        $channels = ['database'];

        if ($this->pushEnabledFor($notifiable)) {
            $channels[] = PushChannel::class;
        }

        return $channels;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(mixed $notifiable): array
    {
        $locale = $notifiable instanceof User && $notifiable->language instanceof Language
            ? $notifiable->language->value
            : (string) config('qbazaar.default_language', 'ar');

        $outcome = $this->report->status === ReportStatus::ACTIONED ? 'report_actioned' : 'report_dismissed';

        return [
            'category' => 'report.resolved',
            'title' => __("messages.notifications.{$outcome}.title", [], $locale),
            'body' => __("messages.notifications.{$outcome}.body", [], $locale),
            'icon' => 'flag',
            'report_id' => $this->report->id,
            'outcome' => $this->report->status->value,
        ];
    }
}
