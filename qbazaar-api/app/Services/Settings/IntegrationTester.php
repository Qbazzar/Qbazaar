<?php

declare(strict_types=1);

namespace App\Services\Settings;

use App\Mail\IntegrationTestMail;
use App\Models\User;
use App\Services\Push\PushDispatcher;
use App\Services\Push\PushMessage;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Twilio\Rest\Client as TwilioClient;

/**
 * Sends one real message through the currently applied email / SMS / push
 * config so an admin can verify credentials. Exceptions carry no credential
 * text.
 */
class IntegrationTester
{
    public function __construct(private readonly PushDispatcher $push) {}

    public function sendEmail(string $to): void
    {
        $mailer = config('mail.default') === 'resend' ? 'resend' : null;

        Mail::mailer($mailer)->to($to)->send(new IntegrationTestMail);
    }

    public function sendSms(string $to): void
    {
        $sid = (string) config('services.twilio.sid');
        $token = (string) config('services.twilio.token');
        $serviceSid = (string) config('services.twilio.messaging_service_sid');
        $from = (string) config('services.twilio.from');

        if ($sid === '' || $token === '' || ($serviceSid === '' && $from === '')) {
            throw new RuntimeException('SMS is not configured.');
        }

        (new TwilioClient($sid, $token))->messages->create($to, [
            ...($serviceSid !== '' ? ['messagingServiceSid' => $serviceSid] : ['from' => $from]),
            'body' => 'QBazaar test SMS.',
        ]);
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
