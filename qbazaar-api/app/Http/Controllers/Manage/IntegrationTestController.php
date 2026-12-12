<?php

declare(strict_types=1);

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Http\Requests\Manage\SendIntegrationTestRequest;
use App\Http\Requests\Manage\SendTestEmailRequest;
use App\Http\Requests\Manage\SendTestSmsRequest;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\Settings\IntegrationTester;
use App\Services\Sms\DemoRecipientGuard;
use App\Services\Sms\PhoneMask;
use App\Services\Sms\SmsSendException;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

class IntegrationTestController extends Controller
{
    public function email(SendTestEmailRequest $request, IntegrationTester $tester, DemoRecipientGuard $demo): RedirectResponse
    {
        $to = $request->testEmail();

        // The mail layer would silently drop it; say so instead of reporting success.
        if ($demo->isDemoEmail($to)) {
            return $this->failure('email', 'test_email', __('admin.integrations.test_email_demo'));
        }

        activity('settings')
            ->causedBy($request->user())
            ->event('test_email')
            ->withProperties(['recipient_domain' => substr((string) strrchr($to, '@'), 1)])
            ->log('Integration test email sent');

        return $this->attempt(
            fn () => $tester->sendEmail($to),
            'email',
            'test_email',
            __('admin.integrations.test_email_sent', ['to' => $to]),
        );
    }

    public function sms(SendTestSmsRequest $request, IntegrationTester $tester): RedirectResponse
    {
        $to = $request->testPhone();
        /** @var SmsMessage|null $sent */
        $sent = null;

        return $this->attempt(
            function () use ($tester, $to, &$sent): void {
                $sent = $tester->sendSms($to);
            },
            'sms',
            'test_phone',
            function () use (&$sent, $to): string {
                return __('admin.integrations.test_sms_sent', [
                    'to' => PhoneMask::mask($to),
                    'status' => $sent instanceof SmsMessage ? __('admin.sms_log.status.' . $sent->status->value) : '',
                ]);
            },
        );
    }

    public function push(SendIntegrationTestRequest $request, IntegrationTester $tester): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();

        if (! $admin->deviceTokens()->withLiveSession()->exists()) {
            return $this->failure('push', 'test_push', __('admin.integrations.test_push_no_devices'));
        }

        $delivered = 0;

        return $this->attempt(
            function () use ($tester, $admin, &$delivered): void {
                $delivered = $tester->sendPush($admin);
            },
            'push',
            'test_push',
            // By reference: an arrow function would capture the count before the send.
            function () use (&$delivered): string {
                return __('admin.integrations.test_push_sent', ['count' => $delivered]);
            },
        );
    }

    /**
     * Failures log the exception class only: provider messages can echo credentials.
     *
     * @param string|(Closure(): string) $success a closure when the message depends on the send
     */
    private function attempt(callable $send, string $tab, string $errorKey, string|Closure $success): RedirectResponse
    {
        try {
            $send();
        } catch (Throwable $e) {
            Log::warning('integration_settings.test_failed', ['tab' => $tab, 'exception' => $e::class]);

            return $this->failure($tab, $errorKey, $this->failureMessage($e));
        }

        return redirect()->to($this->settingsUrl($tab))->with('status', $success instanceof Closure ? $success() : $success);
    }

    /** SMS provider errors carry a stored-safe code worth showing; others stay generic. */
    private function failureMessage(Throwable $e): string
    {
        if ($e instanceof SmsSendException) {
            return __('admin.integrations.test_sms_failed', ['code' => $e->errorCode, 'description' => $e->description]);
        }

        if ($e instanceof TransportExceptionInterface) {
            return __('admin.integrations.test_email_failed', ['reason' => $this->scrub($e->getMessage())]);
        }

        return __('admin.integrations.test_failed');
    }

    /** The SMTP server's reason, minus any configured credential. */
    private function scrub(string $message): string
    {
        $secrets = array_filter([
            config('mail.mailers.smtp.username'),
            config('mail.mailers.smtp.password'),
            config('services.resend.key'),
        ], fn (mixed $value): bool => is_string($value) && $value !== '');

        return mb_substr(str_replace($secrets, '***', $message), 0, 300);
    }

    private function failure(string $tab, string $errorKey, string $message): RedirectResponse
    {
        return redirect()->to($this->settingsUrl($tab))->withErrors([$errorKey => $message]);
    }

    private function settingsUrl(string $tab): string
    {
        return route('admin.settings.edit') . '#' . $tab;
    }
}
