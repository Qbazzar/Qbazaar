<?php

declare(strict_types=1);

use App\Services\Sms\OutboundSms;
use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;

const TEST_NUMBER = '+97455123456';
const TEST_CODE = '482913';
const TEST_API_KEY = 'key-secret-xyz-0001';

/**
 * @param array<string, mixed> $overrides
 */
function useInfobip(array $overrides = []): void
{
    URL::forceRootUrl('https://api.qbazaar.qa');
    URL::forceScheme('https');
    config([
        'services.sms.driver' => 'infobip',
        'services.infobip' => array_merge([
            'base_url' => 'https://abc123.api.infobip.com',
            'auth_mode' => 'api_key',
            'api_key' => TEST_API_KEY,
            'username' => null,
            'password' => null,
            'sender' => 'QBazaar',
        ], $overrides),
    ]);
}

function otpSms(): OutboundSms
{
    return new OutboundSms('QBazaar code: ' . TEST_CODE . '. Valid for 5 min.');
}

/** Infobip accepts the message and echoes the client messageId back. */
function fakeInfobipAccepts(): void
{
    Http::fake(fn (Request $request) => Http::response([
        'bulkId' => 'bulk-1',
        'messages' => [[
            'messageId' => $request['messages'][0]['destinations'][0]['messageId'],
            'status' => ['groupId' => 1, 'groupName' => 'PENDING', 'id' => 26, 'name' => 'PENDING_ACCEPTED'],
        ]],
    ]));
}

/**
 * Everything the app logs while the callback runs, as one string.
 */
function capturedLogs(Closure $run): string
{
    $lines = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$lines): void {
        $lines[] = $event->message . ' ' . json_encode($event->context);
    });

    $run();

    return implode("\n", $lines);
}
