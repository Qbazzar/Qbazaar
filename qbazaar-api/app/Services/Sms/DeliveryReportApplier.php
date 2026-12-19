<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Enums\SmsProvider;
use App\Enums\SmsStatus;
use App\Models\SmsMessage;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Applies Infobip delivery reports (webhook body or poll result) to the
 * stored rows. Idempotent: a final status is never overwritten, so repeated
 * or out-of-order reports change nothing.
 */
class DeliveryReportApplier
{
    private const array FAILED_GROUPS = ['UNDELIVERABLE', 'EXPIRED', 'REJECTED', 'CANCELED'];

    /**
     * @param array<mixed> $reports
     * @return int rows changed
     */
    public function apply(array $reports): int
    {
        $byId = [];
        foreach ($reports as $report) {
            if (is_array($report) && is_string($report['messageId'] ?? null) && $report['messageId'] !== '') {
                $byId[$report['messageId']] = $report;
            }
        }

        if ($byId === []) {
            return 0;
        }

        $changed = 0;
        $rows = SmsMessage::query()
            ->where('provider', SmsProvider::INFOBIP->value)
            ->where(fn ($query) => $query
                ->whereIn('provider_message_id', array_keys($byId))
                // A report can beat the sender's own update; the reference we passed is the row id.
                ->orWhereIn('id', array_keys($byId)))
            ->get();

        foreach ($rows as $row) {
            $changed += $this->applyTo($row, $byId[(string) $row->provider_message_id] ?? $byId[$row->id]) ? 1 : 0;
        }

        return $changed;
    }

    /**
     * @param array<string, mixed> $report
     */
    private function applyTo(SmsMessage $row, array $report): bool
    {
        if ($row->status->isFinal()) {
            return false;
        }

        $group = strtoupper((string) data_get($report, 'status.groupName', ''));

        if ($group === 'DELIVERED') {
            $row->forceFill(['status' => SmsStatus::DELIVERED, 'delivered_at' => $this->doneAt($report)])->save();

            return true;
        }

        if (in_array($group, self::FAILED_GROUPS, true)) {
            $row->forceFill([
                'status' => SmsStatus::FAILED,
                'error_code' => mb_substr($this->errorCode($report), 0, 100),
                'error_description' => mb_substr((string) preg_replace('/\+?\d{7,}/', '[number]', $this->errorText($report)), 0, 255),
            ])->save();

            return true;
        }

        return false;
    }

    /**
     * @param array<string, mixed> $report
     */
    private function errorCode(array $report): string
    {
        $error = (string) data_get($report, 'error.name', '');

        return $error !== '' && $error !== 'NO_ERROR' ? $error : (string) data_get($report, 'status.name', 'UNKNOWN');
    }

    /**
     * @param array<string, mixed> $report
     */
    private function errorText(array $report): string
    {
        $error = (string) data_get($report, 'error.description', '');

        return $error !== '' && $error !== 'No Error' ? $error : (string) data_get($report, 'status.description', '');
    }

    /**
     * @param array<string, mixed> $report
     */
    private function doneAt(array $report): Carbon
    {
        // Infobip sends an offset; Eloquent stores the wall clock as-is, so convert to the app timezone first.
        try {
            $done = data_get($report, 'doneAt');

            return is_string($done) && $done !== '' ? Carbon::parse($done)->setTimezone(config('app.timezone')) : now();
        } catch (Throwable) {
            return now();
        }
    }
}
