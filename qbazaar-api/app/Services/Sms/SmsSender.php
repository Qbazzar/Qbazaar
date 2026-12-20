<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Enums\SmsStatus;
use App\Models\SmsMessage;
use Illuminate\Support\Facades\Log;

/**
 * The one place an SMS is sent: picks the driver, writes the delivery row
 * (masked recipient, never the text), and logs failures without the number,
 * the text or any credential.
 */
class SmsSender
{
    public function __construct(
        private readonly SmsDriverManager $drivers,
        private readonly DemoRecipientGuard $demo,
        private readonly SmsBudget $budget,
    ) {}

    /**
     * @throws SmsSendException after the failure is recorded
     */
    public function send(string $to, OutboundSms $sms): SmsMessage
    {
        $driver = $this->drivers->resolve();

        $row = SmsMessage::query()->create([
            'provider' => $driver->provider(),
            'purpose' => $sms->purpose,
            'recipient_masked' => PhoneMask::mask($to),
            'recipient_hash' => PhoneMask::hash($to),
            'status' => SmsStatus::PENDING,
        ]);

        if ($this->demo->isDemoPhone($to)) {
            $row->forceFill(['status' => SmsStatus::SKIPPED_DEMO, 'error_code' => 'demo_account'])->save();

            return $row;
        }

        try {
            $this->budget->claim($sms->purpose);
            $result = $driver->send($to, $sms, $row->id);
        } catch (SmsSendException $e) {
            $this->recordFailure($row, $e);

            throw $e;
        }

        // Conditional: a delivery report may already have finished this row.
        SmsMessage::query()->whereKey($row->id)->where('status', SmsStatus::PENDING->value)->update([
            'status' => $result->status->value,
            'sent_at' => now(),
        ]);
        SmsMessage::query()->whereKey($row->id)->update(['provider_message_id' => $result->providerMessageId]);

        return $row->refresh();
    }

    private function recordFailure(SmsMessage $row, SmsSendException $e): void
    {
        $row->forceFill([
            'status' => SmsStatus::FAILED,
            'error_code' => mb_substr($e->errorCode, 0, 100),
            'error_description' => mb_substr($e->description, 0, 255),
        ])->save();

        Log::warning('sms.send_failed', [
            'provider' => $row->provider->value,
            'purpose' => $row->purpose->value,
            'recipient' => $row->recipient_masked,
            'error_code' => $e->errorCode,
            'retryable' => $e->retryable,
        ]);
    }
}
