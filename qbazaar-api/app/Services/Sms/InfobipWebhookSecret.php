<?php

declare(strict_types=1);

namespace App\Services\Sms;

/**
 * The delivery-report webhook is authenticated by a secret in its path, since
 * Infobip cannot send custom headers. It is derived from APP_KEY, so every
 * install has its own and nothing extra is stored; rotating APP_KEY rotates it.
 */
class InfobipWebhookSecret
{
    public function value(): string
    {
        return substr(hash_hmac('sha256', 'sms-webhook:infobip', (string) config('app.key')), 0, 40);
    }

    public function matches(string $candidate): bool
    {
        return hash_equals($this->value(), $candidate);
    }

    /** Null when the app is not served over https: Infobip would not call it. */
    public function url(): ?string
    {
        $url = route('api.v1.webhooks.sms.infobip', ['secret' => $this->value()]);

        return str_starts_with($url, 'https://') ? $url : null;
    }
}
