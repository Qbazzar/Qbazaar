<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Enums\SmsProvider;
use Throwable;
use Twilio\Rest\Client as TwilioClient;

class TwilioSmsDriver implements SmsDriver
{
    public function provider(): SmsProvider
    {
        return SmsProvider::TWILIO;
    }

    public function isConfigured(): bool
    {
        return $this->sid() !== '' && $this->token() !== '' && ($this->from() !== '' || $this->serviceSid() !== '');
    }

    public function send(string $to, OutboundSms $sms, string $reference): SmsDriverResult
    {
        try {
            // @phpstan-ignore method.notFound (the SDK resource is reached through a seam typed as object)
            $message = $this->messages()->create($to, [
                ...($this->serviceSid() !== '' ? ['messagingServiceSid' => $this->serviceSid()] : ['from' => $this->from()]),
                'body' => $sms->body,
            ]);
        } catch (Throwable $e) {
            // Same as before: a Twilio failure is logged, never retried or shown to the user.
            throw new SmsSendException('twilio_error', 'Twilio rejected the message (' . class_basename($e) . ').');
        }

        return new SmsDriverResult(is_string($message->sid ?? null) ? $message->sid : null);
    }

    /** The SDK's message resource; a seam so tests never build a real client. */
    protected function messages(): object
    {
        return (new TwilioClient($this->sid(), $this->token()))->messages;
    }

    private function sid(): string
    {
        return (string) config('services.twilio.sid', '');
    }

    private function token(): string
    {
        return (string) config('services.twilio.token', '');
    }

    private function from(): string
    {
        return (string) config('services.twilio.from', '');
    }

    private function serviceSid(): string
    {
        return (string) config('services.twilio.messaging_service_sid', '');
    }
}
