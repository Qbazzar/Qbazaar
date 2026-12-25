<?php

declare(strict_types=1);

use App\Enums\IntegrationSetting;
use App\Models\User;
use App\Notifications\Admin\NewMailboxMessageNotification;
use App\Services\Mailbox\HtmlMailRenderer;
use App\Services\Mailbox\MailboxException;
use App\Services\Mailbox\MailboxService;
use App\Services\Mailbox\MailboxUnavailableException;
use App\Services\Mailbox\ResendClient;
use App\Services\Settings\IntegrationSettings;
use App\Services\Settings\WorkerRestarter;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

const FAKE_INBOX = 'inbox_fake_1';
const FAKE_THREAD = 'thread-aaaa-1111';
const FAKE_SECRET = 'whsec_ZmFrZS1zZWNyZXQtZm9yLXRlc3Rz';

beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create()->assignRole('super_admin');
    $this->mock(WorkerRestarter::class)->shouldIgnoreMissing();
    Cache::flush();
});

function configureMailbox(User $actor, bool $secret = false): void
{
    config(['services.resend.key' => 're_test_fake']);
    $settings = app(IntegrationSettings::class);
    $settings->put(IntegrationSetting::RESEND_INBOX_ID, FAKE_INBOX, $actor);
    if ($secret) {
        $settings->put(IntegrationSetting::RESEND_WEBHOOK_SECRET, FAKE_SECRET, $actor);
    }
}

function fakeThreadList(bool $read = false): array
{
    return ['object' => 'list', 'has_more' => true, 'data' => [[
        'id' => FAKE_THREAD, 'subject' => 'Where is my order', 'from' => 'Buyer <buyer@example.test>',
        'email_count' => 2, 'has_attachment' => true, 'read' => $read, 'folder' => 'inbox', 'received_at' => '2026-12-19T10:00:00Z',
    ]]];
}

function fakeEmails(string $html = '<p>Hello</p>'): array
{
    return ['object' => 'list', 'has_more' => false, 'data' => [
        ['id' => 'em-1', 'direction' => 'inbound', 'from' => 'buyer@example.test', 'to' => ['support@example.test'], 'subject' => 'Where is my order',
            'html' => $html, 'text' => 'Hello', 'read' => false, 'received_at' => '2026-12-19T09:00:00Z',
            'attachments' => [['id' => 'att-1', 'filename' => 'receipt.pdf', 'size' => 2048]]],
        ['id' => 'em-2', 'direction' => 'outbound', 'from' => 'support@example.test', 'to' => ['buyer@example.test'], 'subject' => 'Re: Where is my order',
            'html' => null, 'text' => 'We are checking.', 'read' => true, 'received_at' => '2026-12-19T09:30:00Z', 'attachments' => []],
    ]];
}

function fakeResend(array $extra = []): void
{
    Http::fake($extra + [
        'api.resend.com/inboxes/*/threads/*/emails/*/reply' => Http::response(['id' => 'sent-1']),
        'api.resend.com/inboxes/*/threads/*/emails*' => Http::response(fakeEmails()),
        'api.resend.com/inboxes/*/threads/*' => Http::response(['id' => FAKE_THREAD]),
        'api.resend.com/inboxes/*/threads*' => Http::response(fakeThreadList()),
        'api.resend.com/emails/receiving/*/attachments/*' => Http::response(['download_url' => 'https://files.example.test/receipt.pdf', 'expires_at' => '2026-12-19T12:00:00Z']),
    ]);
}

function signedWebhook(string $id, ?int $timestamp = null, ?string $secret = null, array $event = []): array
{
    $timestamp ??= time();
    $body = json_encode($event ?: ['type' => 'inbox.thread.created', 'data' => ['email' => ['direction' => 'inbound']]]);
    $key = base64_decode(substr($secret ?? FAKE_SECRET, 6));
    $signature = 'v1,' . base64_encode(hash_hmac('sha256', "{$id}.{$timestamp}.{$body}", $key, true));

    return [$body, ['svix-id' => $id, 'svix-timestamp' => (string) $timestamp, 'svix-signature' => $signature, 'Content-Type' => 'application/json']];
}

it('shows the not-configured state and hides the sidebar item', function (): void {
    actingAs($this->admin)->get('/admin/mail')->assertOk()->assertSee(__('admin.mailbox.not_configured'));
    actingAs($this->admin)->get('/admin')->assertOk()->assertDontSee(route('admin.mail.index'));
    actingAs($this->admin)->get('/admin/mail/' . FAKE_THREAD)->assertNotFound();
});

it('lists threads with the unread badge in the sidebar', function (): void {
    configureMailbox($this->admin);
    fakeResend();

    actingAs($this->admin)->get('/admin/mail')
        ->assertOk()->assertSee('Where is my order')->assertSee('buyer@example.test')->assertSee(route('admin.mail.show', FAKE_THREAD));
    // The first page view schedules the refresh for after its response; the next one reads the number.
    actingAs($this->admin)->get('/admin')->assertOk();
    actingAs($this->admin)->get('/admin')->assertSee(route('admin.mail.index'))->assertSee(__('admin.mailbox.unread_badge'));
});

it('asks Resend only for unread threads when filtered', function (): void {
    configureMailbox($this->admin);
    fakeResend();

    actingAs($this->admin)->get('/admin/mail?filter=unread&folder=archive')->assertOk();

    Http::assertSent(fn ($r) => str_contains($r->url(), '/threads?') && str_contains($r->url(), 'read=false') && str_contains($r->url(), 'folders=archive'));
});

it('serves the second page view from cache', function (): void {
    configureMailbox($this->admin);
    fakeResend();

    actingAs($this->admin)->get('/admin/mail')->assertOk();
    actingAs($this->admin)->get('/admin/mail')->assertOk();

    // One list call and one unread-count call for the sidebar badge, then both come from cache.
    Http::assertSentCount(2);
});

it('shows a friendly error and hides the badge when Resend is down', function (): void {
    configureMailbox($this->admin);
    Http::fake(['api.resend.com/*' => Http::response('boom', 503)]);

    actingAs($this->admin)->get('/admin/mail')->assertOk()->assertSee(__('admin.mailbox.load_failed'));
    actingAs($this->admin)->get('/admin')->assertOk()->assertSee(route('admin.mail.index'))->assertDontSee(__('admin.mailbox.unread_badge'));
});

it('never waits on Resend while rendering the layout on a cold cache', function (): void {
    configureMailbox($this->admin);
    fakeResend();

    expect(app(MailboxService::class)->unreadCount())->toBeNull();
    Http::assertNothingSent();

    app()->terminate();

    Http::assertSent(fn ($r) => str_contains($r->url(), 'read=false'));
    expect(app(MailboxService::class)->unreadCount())->toBe(1);
});

it('keeps showing the last known badge while the cache is busted, and fetches once with the quick profile', function (): void {
    configureMailbox($this->admin);
    Http::fake(['api.resend.com/*' => Http::sequence()->push(fakeThreadList())->whenEmpty(Http::response('boom', 503))]);
    $service = app(MailboxService::class);
    $service->refreshUnread();
    $service->bust();

    expect($service->unreadCount())->toBe(1);
    app()->terminate();
    expect($service->unreadCount())->toBe(1);
    $service->unreadCount();
    app()->terminate();

    // The first refresh worked, the second failed once, and that failure is remembered.
    Http::assertSentCount(2);
});

it('uses a short timeout and no retry for the badge fetch', function (): void {
    configureMailbox($this->admin);
    Http::fake(['api.resend.com/*' => Http::sequence()->push('x', 500)->push(['data' => []])]);
    config(['qbazaar.mailbox.quick_timeout_seconds' => 2]);

    expect(fn () => app(ResendClient::class)->get('/inboxes/x/threads', [], quick: true))->toThrow(MailboxUnavailableException::class);
    Http::assertSentCount(1);
});

it('remembers a beta 403 or 404 through index and show instead of asking again', function (): void {
    configureMailbox($this->admin);
    Http::fake(['api.resend.com/*' => Http::response('no', 403)]);

    foreach ([1, 2] as $_) {
        actingAs($this->admin)->get('/admin/mail')->assertOk()->assertSee(__('admin.mailbox.load_failed'));
        actingAs($this->admin)->get('/admin/mail/' . FAKE_THREAD)->assertOk()->assertSee(__('admin.mailbox.load_failed'));
    }

    // One list call and one thread call; the badge refresh fails fast on its own marker.
    Http::assertSentCount(3);
});

it('does not show the old inbox after the inbox id changes', function (): void {
    configureMailbox($this->admin);
    fakeResend();
    actingAs($this->admin)->get('/admin/mail')->assertOk();

    app(IntegrationSettings::class)->put(IntegrationSetting::RESEND_INBOX_ID, 'inbox_fake_2', $this->admin);
    actingAs($this->admin)->get('/admin/mail')->assertOk();

    Http::assertSent(fn ($r) => str_contains($r->url(), '/inboxes/inbox_fake_2/threads'));
});

it('retries a server error once and a client error not at all', function (): void {
    configureMailbox($this->admin);
    Http::fake(['api.resend.com/*' => Http::sequence()->push('x', 500)->push(['data' => []])->push('no', 401)]);

    expect(app(ResendClient::class)->get('/inboxes/x/threads'))->toBe(['data' => []]);
    Http::assertSentCount(2);

    expect(fn () => app(ResendClient::class)->get('/inboxes/x/threads'))->toThrow(MailboxException::class);
    Http::assertSentCount(3);
});

it('opens a thread oldest first and offers attachments without changing its read state', function (): void {
    configureMailbox($this->admin);
    fakeResend();

    $html = actingAs($this->admin)->get('/admin/mail/' . FAKE_THREAD)->assertOk()->getContent();

    expect(strpos($html, 'buyer@example.test'))->toBeLessThan(strpos($html, 'We are checking.'))
        ->and($html)->toContain('receipt.pdf')->toContain('/attachments/em-1/att-1')
        ->and($html)->toContain('sandbox="allow-popups allow-popups-to-escape-sandbox"')
        ->and($html)->not->toContain('allow-scripts')->not->toContain('allow-same-origin')
        ->and($html)->toContain(route('admin.mail.read', FAKE_THREAD));
    Http::assertNotSent(fn ($r) => $r->method() === 'PATCH');
});

it('marks a thread read on an explicit POST and keeps it out of the audit log', function (): void {
    configureMailbox($this->admin);
    fakeResend();

    actingAs($this->admin)->post('/admin/mail/' . FAKE_THREAD . '/read')->assertNoContent();

    Http::assertSent(fn ($r) => $r->method() === 'PATCH' && $r['read'] === true);
    expect(Activity::query()->where('event', 'admin.mail.read')->count())->toBe(0);
});

it('never lets a script or a remote image reach the page', function (): void {
    configureMailbox($this->admin);
    fakeResend(['api.resend.com/inboxes/*/threads/*/emails*' => Http::response(fakeEmails(
        '<p onclick="steal()">Hi</p><script>alert(1)</script><a href="javascript:alert(2)">x</a><img src="https://tracker.example.test/p.gif"><iframe src="https://evil.example.test"></iframe>',
    ))]);

    $html = actingAs($this->admin)->get('/admin/mail/' . FAKE_THREAD)->getContent();

    expect($html)->not->toContain('<script>alert')->not->toContain('onclick')->not->toContain('javascript:')
        ->not->toContain('tracker.example.test')->not->toContain('evil.example.test')
        ->toContain(__('admin.mailbox.show_images'))
        ->toContain('img-src data:;');

    $shown = actingAs($this->admin)->get('/admin/mail/' . FAKE_THREAD . '?images=em-1')->getContent();
    expect($shown)->toContain('tracker.example.test')->toContain('img-src data: https:')->not->toContain('<script>alert');
});

it('renders html through the sanitizer without scripts or event handlers', function (): void {
    $out = app(HtmlMailRenderer::class)->render('<svg onload="x()"></svg><form action="/x"><input></form><b style="background:url(https://t.example.test/a)">ok</b>', false);

    expect($out)->not->toContain('<svg')->not->toContain('<form')->not->toContain('t.example.test')->toContain('ok')
        ->toContain("default-src 'none'");
});

it('replies through the reply endpoint, audits who and which thread but not the text', function (): void {
    configureMailbox($this->admin);
    fakeResend();
    $key = '3f2a7c1e-9b1d-4c1e-8a55-0c7d1b0b9a11';

    actingAs($this->admin)->post('/admin/mail/' . FAKE_THREAD . '/reply', ['body' => "Line one\nLine two secret-body", 'message_id' => 'em-1', 'idempotency' => $key])
        ->assertRedirect()->assertSessionHas('status', __('admin.mailbox.flash.replied'));

    Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/threads/' . FAKE_THREAD . '/emails/em-1/reply')
        && $r['text'] === "Line one\nLine two secret-body" && $r->header('Idempotency-Key') === [$key]);

    $entry = Activity::query()->where('event', 'admin.mail.reply')->sole();
    expect($entry->causer_id)->toBe($this->admin->id)
        ->and($entry->properties['thread_id'])->toBe(FAKE_THREAD)
        ->and(json_encode($entry->properties))->not->toContain('secret-body');
});

it('blocks a double submit locally, without relying on the provider header', function (): void {
    configureMailbox($this->admin);
    fakeResend();
    $body = ['body' => 'Hi', 'message_id' => 'em-1', 'idempotency' => '3f2a7c1e-9b1d-4c1e-8a55-0c7d1b0b9a11'];

    actingAs($this->admin)->post('/admin/mail/' . FAKE_THREAD . '/reply', $body)->assertSessionHas('status', __('admin.mailbox.flash.replied'));
    actingAs($this->admin)->post('/admin/mail/' . FAKE_THREAD . '/reply', $body)->assertSessionHas('error', __('admin.mailbox.flash.reply_duplicate'));

    // Thread read, one POST, and a re-read of the thread because the first send busted the cache; never a second POST.
    Http::assertSentCount(3);
    expect(Http::recorded(fn ($r): bool => $r->method() === 'POST'))->toHaveCount(1);
    expect(Activity::query()->where('event', 'admin.mail.reply')->count())->toBe(1);
});

it('says the reply may have been sent after a 5xx, never retries it, and keeps the guard', function (): void {
    configureMailbox($this->admin);
    fakeResend(['api.resend.com/inboxes/*/threads/*/emails/*/reply' => Http::response('boom', 502)]);
    $body = ['body' => 'Hi', 'message_id' => 'em-1', 'idempotency' => '3f2a7c1e-9b1d-4c1e-8a55-0c7d1b0b9a11'];

    actingAs($this->admin)->post('/admin/mail/' . FAKE_THREAD . '/reply', $body)->assertSessionHas('error', __('admin.mailbox.flash.reply_unknown'));

    Http::assertSentCount(2); // the thread read, then exactly one POST
    expect(Cache::has('mailbox:reply:' . $body['idempotency']))->toBeTrue();
});

it('releases the reply guard after a definite failure', function (): void {
    configureMailbox($this->admin);
    fakeResend(['api.resend.com/inboxes/*/threads/*/emails/*/reply' => Http::response('no', 422)]);
    $key = '3f2a7c1e-9b1d-4c1e-8a55-0c7d1b0b9a11';

    actingAs($this->admin)->post('/admin/mail/' . FAKE_THREAD . '/reply', ['body' => 'Hi', 'message_id' => 'em-1', 'idempotency' => $key]);

    expect(Cache::has('mailbox:reply:' . $key))->toBeFalse();
});

it('refuses a reply to a message that is not in the thread', function (): void {
    configureMailbox($this->admin);
    fakeResend();

    actingAs($this->admin)->post('/admin/mail/' . FAKE_THREAD . '/reply', ['body' => 'Hi', 'message_id' => 'em-foreign', 'idempotency' => '3f2a7c1e-9b1d-4c1e-8a55-0c7d1b0b9a11'])
        ->assertSessionHas('error', __('admin.mailbox.flash.reply_failed'));
    Http::assertNotSent(fn ($r) => $r->method() === 'POST');
});

it('never logs the inbox id when a provider call fails', function (): void {
    configureMailbox($this->admin);
    Http::fake(['api.resend.com/*' => Http::response('boom', 503)]);
    $reported = [];
    app(ExceptionHandler::class)->reportable(function (MailboxException $e) use (&$reported): void {
        $reported[] = $e;
    })->stop();

    actingAs($this->admin)->get('/admin/mail')->assertOk();

    expect($reported)->not->toBeEmpty();
    foreach ($reported as $e) {
        expect($e->getPrevious())->toBeNull()->and($e->getMessage())->not->toContain(FAKE_INBOX);
    }
});

it('flashes an error when the reply fails', function (): void {
    configureMailbox($this->admin);
    fakeResend(['api.resend.com/inboxes/*/threads/*/emails/*/reply' => Http::response('no', 422)]);

    actingAs($this->admin)->post('/admin/mail/' . FAKE_THREAD . '/reply', ['body' => 'Hi', 'message_id' => 'em-1', 'idempotency' => '3f2a7c1e-9b1d-4c1e-8a55-0c7d1b0b9a11'])
        ->assertRedirect()->assertSessionHas('error', __('admin.mailbox.flash.reply_failed'));
    expect(Activity::query()->where('event', 'admin.mail.reply')->exists())->toBeFalse();
});

it('rate limits replies', function (): void {
    configureMailbox($this->admin);
    fakeResend();
    $limit = (int) config('qbazaar.mailbox.reply_per_minute');

    foreach (range(1, $limit) as $i) {
        actingAs($this->admin)->post('/admin/mail/' . FAKE_THREAD . '/reply', ['body' => 'Hi', 'message_id' => 'em-1', 'idempotency' => Str::uuid()->toString()])->assertRedirect();
    }

    actingAs($this->admin)->post('/admin/mail/' . FAKE_THREAD . '/reply', ['body' => 'Hi', 'message_id' => 'em-1', 'idempotency' => Str::uuid()->toString()])->assertStatus(429);
});

it('redirects an attachment to its temporary link and refuses foreign ones', function (): void {
    configureMailbox($this->admin);
    fakeResend();

    actingAs($this->admin)->get('/admin/mail/' . FAKE_THREAD . '/attachments/em-1/att-1')->assertRedirect('https://files.example.test/receipt.pdf');
    actingAs($this->admin)->get('/admin/mail/' . FAKE_THREAD . '/attachments/em-1/att-other')->assertRedirect()->assertSessionHas('error');
    actingAs($this->admin)->get('/admin/mail/' . FAKE_THREAD . '/attachments/em-9/att-1')->assertRedirect()->assertSessionHas('error');
});

it('never sends the API key to the browser', function (): void {
    configureMailbox($this->admin);
    fakeResend();

    expect(actingAs($this->admin)->get('/admin/mail/' . FAKE_THREAD)->getContent())->not->toContain('re_test_fake');
});

it('enforces inbox permissions: support replies, moderators and others are refused', function (): void {
    configureMailbox($this->admin);
    fakeResend();
    $body = ['body' => 'Hi', 'message_id' => 'em-1', 'idempotency' => '3f2a7c1e-9b1d-4c1e-8a55-0c7d1b0b9a11'];

    $support = User::factory()->create()->assignRole('support');
    $moderator = User::factory()->create()->assignRole('moderator');

    actingAs($support)->get('/admin/mail')->assertOk();
    actingAs($support)->post('/admin/mail/' . FAKE_THREAD . '/reply', $body)->assertRedirect();
    actingAs($moderator)->get('/admin/mail')->assertForbidden();
    actingAs($moderator)->get('/admin/mail/' . FAKE_THREAD)->assertForbidden();
    actingAs($moderator)->post('/admin/mail/' . FAKE_THREAD . '/reply', $body)->assertForbidden();

    Role::findByName('support')->revokePermissionTo('inbox.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $fresh = User::query()->find($support->id);
    actingAs($fresh)->get('/admin/mail')->assertForbidden();
    actingAs($fresh)->get('/admin')->assertDontSee(route('admin.mail.index'));
});

it('accepts a correctly signed webhook, busts the cache and notifies staff once per burst', function (): void {
    configureMailbox($this->admin, secret: true);
    fakeResend();
    Notification::fake();
    $support = User::factory()->create()->assignRole('support');
    $suspendedSupport = User::factory()->suspended()->create()->assignRole('support');
    $moderator = User::factory()->create()->assignRole('moderator');

    actingAs($this->admin)->get('/admin/mail')->assertOk();
    actingAs($this->admin)->get('/admin/mail')->assertOk();
    Http::assertSentCount(2);

    [$body, $headers] = signedWebhook('msg_1');
    $this->call('POST', '/webhooks/resend/inbox', [], [], [], $this->transformHeadersToServerVars($headers), $body)->assertOk();
    [$body, $headers] = signedWebhook('msg_2');
    $this->call('POST', '/webhooks/resend/inbox', [], [], [], $this->transformHeadersToServerVars($headers), $body)->assertOk();

    actingAs($this->admin)->get('/admin/mail')->assertOk();
    // The test app is reused across requests, so its terminating callbacks re-run and refresh the badge after each bust.
    Http::assertSentCount(5);
    Notification::assertSentToTimes($support, NewMailboxMessageNotification::class, 1);
    Notification::assertSentToTimes($this->admin, NewMailboxMessageNotification::class, 1);
    Notification::assertNotSentTo([$suspendedSupport, $moderator], NewMailboxMessageNotification::class);
});

it('does not notify twice for a redelivered event', function (): void {
    configureMailbox($this->admin, secret: true);
    Notification::fake();
    [$body, $headers] = signedWebhook('msg_dup');

    foreach ([1, 2] as $_) {
        $this->call('POST', '/webhooks/resend/inbox', [], [], [], $this->transformHeadersToServerVars($headers), $body)->assertOk();
        Cache::forget('mailbox:notify-lock');
    }

    Notification::assertSentToTimes($this->admin, NewMailboxMessageNotification::class, 1);
});

it('processes a webhook again after a failed attempt', function (): void {
    configureMailbox($this->admin, secret: true);
    Notification::fake();
    $calls = 0;
    $this->mock(MailboxService::class, function ($mock) use (&$calls): void {
        $mock->shouldReceive('bust')->twice()->andReturnUsing(function () use (&$calls): void {
            if (++$calls === 1) {
                throw new MailboxException('cache down');
            }
        });
    });
    [$body, $headers] = signedWebhook('msg_retry');
    $server = $this->transformHeadersToServerVars($headers);

    $this->call('POST', '/webhooks/resend/inbox', [], [], [], $server, $body)->assertStatus(500);
    $this->call('POST', '/webhooks/resend/inbox', [], [], [], $server, $body)->assertOk();

    expect($calls)->toBe(2);
});

it('rejects a bad, stale or unsigned webhook', function (): void {
    configureMailbox($this->admin, secret: true);
    Notification::fake();

    [$body, $headers] = signedWebhook('msg_bad', secret: 'whsec_b3RoZXItc2VjcmV0');
    $this->call('POST', '/webhooks/resend/inbox', [], [], [], $this->transformHeadersToServerVars($headers), $body)->assertUnauthorized();

    [$body, $headers] = signedWebhook('msg_old', time() - 3600);
    $this->call('POST', '/webhooks/resend/inbox', [], [], [], $this->transformHeadersToServerVars($headers), $body)->assertUnauthorized();

    $this->call('POST', '/webhooks/resend/inbox', [], [], [], [], '{}')->assertUnauthorized();
    Notification::assertNothingSent();
});

it('keeps the webhook closed until a signing secret is saved', function (): void {
    configureMailbox($this->admin);
    [$body, $headers] = signedWebhook('msg_x');

    $this->call('POST', '/webhooks/resend/inbox', [], [], [], $this->transformHeadersToServerVars($headers), $body)->assertNotFound();
});

it('stores the inbox id plainly and the webhook secret encrypted', function (): void {
    configureMailbox($this->admin, secret: true);

    expect(DB::table('integration_settings')->where('key', 'resend_inbox_id')->value('value'))->toBe(FAKE_INBOX)
        ->and(DB::table('integration_settings')->where('key', 'resend_webhook_secret')->value('value'))->not->toContain('whsec_');
    actingAs($this->admin)->get('/admin/settings')->assertOk()->assertSee(__('admin.integrations.fields.resend_inbox_id.label'));
});
