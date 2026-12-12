<?php

declare(strict_types=1);

namespace App\Jobs\Sms;

use App\Enums\QueueName;
use App\Enums\SmsProvider;
use App\Enums\SmsStatus;
use App\Models\SmsMessage;
use App\Services\Sms\DeliveryReportApplier;
use App\Services\Sms\InfobipSmsDriver;
use App\Services\Sms\SmsSendException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Fallback for when Infobip cannot reach the delivery webhook (for example
 * behind Cloudflare rules): fetches the unconsumed v3 reports and applies
 * them. Does nothing, and makes no HTTP call, unless some Infobip message
 * from the last two days is still waiting for a report.
 */
class PollInfobipDeliveryReportsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    /** @var list<int> */
    public array $backoff = [60];

    public int $timeout = 30;

    public int $uniqueFor = 300;

    public function __construct()
    {
        $this->onQueue(QueueName::NOTIFICATIONS);
    }

    public function handle(InfobipSmsDriver $driver, DeliveryReportApplier $applier): void
    {
        $waiting = SmsMessage::query()
            ->where('provider', SmsProvider::INFOBIP->value)
            ->where('status', SmsStatus::SENT->value)
            ->where('sent_at', '>=', now()->subDays(2))
            ->exists();

        if (! $waiting) {
            return;
        }

        try {
            $applier->apply($driver->fetchReports());
        } catch (SmsSendException $e) {
            Log::warning('sms.poll_failed', ['error_code' => $e->errorCode, 'retryable' => $e->retryable]);
        }
    }
}
