<?php

declare(strict_types=1);

namespace App\Services\Settings;

use App\Enums\SmsProvider;
use App\Enums\SmsPurpose;
use App\Mail\IntegrationTestMail;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\Push\PushDispatcher;
use App\Services\Push\PushMessage;
use App\Services\Sms\OutboundSms;
use App\Services\Sms\SmsDriverManager;
use App\Services\Sms\SmsSendException;
use App\Services\Sms\SmsSender;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * Sends one real message through the currently applied email / SMS / push
 * config so an admin can verify credentials. Exceptions carry no credential
 * text.
 */
class IntegrationTester
{
    public function __construct(
        private readonly PushDispatcher $push,
        private readonly SmsSender $sms,
        private readonly SmsDriverManager $drivers,
    ) {}

    public function sendEmail(string $to): void
    {
        $mailer = in_array(config('mail.default'), ['resend', 'smtp'], true) ? (string) config('mail.default') : null;

        Mail::mailer($mailer)->to($to)->send(new IntegrationTestMail);
    }

    /**
     * Sends through the selected SMS provider, right away (not queued), so a
     * provider error reaches the admin as a code instead of a retry.
     *
     * @throws SmsSendException
     */
    public function sendSms(string $to): SmsMessage
    {
        // The log driver would "succeed" without sending anything.
        if ($this->drivers->resolve()->provider() === SmsProvider::LOG) {
            throw new SmsSendException('no_provider', 'No SMS provider is active; messages are only logged.');
        }

        return $this->sms->send($to, new OutboundSms('QBazaar test SMS.', SmsPurpose::TEST));
    }

    /**
     * Pushes to the admin's own devices, right away (not queued), and returns
     * how many got it.
     */
    public function sendPush(User $admin): int
    {
        $outcome = $this->push->sendToUser($admin->id, new PushMessage(
            title: 'QBazaar',
            body: 'QBazaar test push.',
            category: 'system.test',
            ctaUrl: rtrim((string) config('qbazaar.web_url', config('app.url')), '/') . '/account/notifications',
        ));

        if ($outcome->delivered() === 0) {
            throw new RuntimeException('No device received the test push.');
        }

        return $outcome->delivered();
    }
}
