<?php

declare(strict_types=1);

use App\Actions\Admin\ImpersonateUserAction;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\Admin\AdminAuditLogger;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->admin = User::factory()->create(['status' => UserStatus::ACTIVE])->assignRole('super_admin');
    $this->member = User::factory()->create(['status' => UserStatus::ACTIVE]);
});

function impersonationCode(): string
{
    return app(ImpersonateUserAction::class)->execute(test()->admin, test()->member, 'Reproducing a bug from ticket 42', '127.0.0.1');
}

function borrowedToken(): string
{
    return (string) postJson('/api/v1/auth/impersonation/exchange', ['code' => impersonationCode()])
        ->assertOk()
        ->json('data.access_token');
}

/**
 * @return array<string, string>
 */
function bearer(string $token): array
{
    return ['Authorization' => 'Bearer ' . $token];
}

it('trades a code for a read-only token once', function (): void {
    $code = impersonationCode();

    $first = postJson('/api/v1/auth/impersonation/exchange', ['code' => $code])->assertOk();
    postJson('/api/v1/auth/impersonation/exchange', ['code' => $code])->assertUnauthorized();

    $token = PersonalAccessToken::findToken((string) $first->json('data.access_token'));

    expect($token?->tokenable_id)->toBe($this->member->id)
        ->and($token?->abilities)->not->toContain('*')
        ->and($token?->expires_at?->isFuture())->toBeTrue();
});

it('refuses a code nobody issued', function (): void {
    postJson('/api/v1/auth/impersonation/exchange', ['code' => str_repeat('a', 64)])->assertUnauthorized();

    expect(PersonalAccessToken::query()->count())->toBe(0);
});

it('refuses the code once the staff member lost the permission', function (): void {
    $code = impersonationCode();
    $this->admin->syncRoles([]);

    postJson('/api/v1/auth/impersonation/exchange', ['code' => $code])->assertUnauthorized();
});

it('lets a borrowed session read but not change anything', function (): void {
    $headers = bearer(borrowedToken());

    getJson('/api/v1/account/profile', $headers)->assertOk();
    putJson('/api/v1/account/profile', ['full_name' => 'Someone Else'], $headers)->assertForbidden();
    deleteJson('/api/v1/account/sessions/1', [], $headers)->assertForbidden();

    expect($this->member->fresh()?->full_name)->toBe($this->member->full_name);
});

it('keeps private conversations closed to a borrowed session', function (): void {
    getJson('/api/v1/conversations', bearer(borrowedToken()))->assertForbidden();
});

it('lets a borrowed session sign out', function (): void {
    postJson('/api/v1/auth/logout', [], bearer(borrowedToken()))->assertNoContent();
});

it('writes every request of a borrowed session under the staff member', function (): void {
    $headers = bearer(borrowedToken());

    getJson('/api/v1/account/profile', $headers)->assertOk();
    putJson('/api/v1/account/profile', ['full_name' => 'Someone Else'], $headers)->assertForbidden();

    $entries = Activity::query()
        ->where('log_name', AdminAuditLogger::LOG_NAME)
        ->where('event', 'admin.impersonation.request')
        ->orderBy('id')
        ->get();

    expect($entries)->toHaveCount(2)
        ->and($entries->pluck('causer_id')->unique()->all())->toBe([$this->admin->id])
        ->and($entries->pluck('subject_id')->unique()->all())->toBe([$this->member->id])
        ->and($entries->pluck('properties.status')->all())->toBe([200, 403]);
});

it('does not touch ordinary sessions', function (): void {
    $token = $this->member->createToken('web', ['*'])->plainTextToken;

    getJson('/api/v1/account/profile', bearer($token))->assertOk();

    expect(Activity::query()->where('event', 'admin.impersonation.request')->count())->toBe(0);
});

it('keeps the live channels closed to a borrowed session and records the attempt', function (): void {
    postJson('/api/v1/broadcasting/auth', [
        'channel_name' => 'private-user.' . $this->member->id,
        'socket_id' => '1234.5678',
    ], bearer(borrowedToken()))->assertForbidden();

    expect(Activity::query()->where('event', 'admin.impersonation.request')->where('causer_id', $this->admin->id)->count())->toBe(1);
});

it('keeps financial and message-preview pages closed to a borrowed session', function (string $path): void {
    getJson($path, bearer(borrowedToken()))->assertForbidden();
})->with([
    '/api/v1/account/notifications',
    '/api/v1/account/bank-accounts',
    '/api/v1/account/wallet',
    '/api/v1/account/data-export/anything',
]);

it('refuses writes from a borrowed session', function (string $path): void {
    postJson($path, [], bearer(borrowedToken()))->assertForbidden();
})->with([
    '/api/v1/ads',
    '/api/v1/conversations/some-id/messages',
]);

it('refuses a code after its short life', function (): void {
    $code = impersonationCode();

    Carbon::setTestNow(now()->addSeconds(61));
    postJson('/api/v1/auth/impersonation/exchange', ['code' => $code])->assertUnauthorized();
    Carbon::setTestNow();
});

it('ends the borrowed session when its token expires', function (): void {
    $headers = bearer(borrowedToken());

    Carbon::setTestNow(now()->addMinutes(16));
    getJson('/api/v1/account/profile', $headers)->assertUnauthorized();
    Carbon::setTestNow();
});

it('refuses staff and inactive members as targets', function (): void {
    $moderator = User::factory()->create(['status' => UserStatus::ACTIVE])->assignRole('moderator');
    $suspended = User::factory()->create(['status' => UserStatus::SUSPENDED]);
    $action = app(ImpersonateUserAction::class);

    foreach ([$moderator, $suspended] as $target) {
        $code = $action->execute($this->admin, $target, 'Reproducing a bug from ticket 42', '127.0.0.1');
        postJson('/api/v1/auth/impersonation/exchange', ['code' => $code])->assertUnauthorized();
    }

    expect(PersonalAccessToken::query()->count())->toBe(0);
});

it('records the start of a borrowed session under the staff member', function (): void {
    borrowedToken();

    $entry = Activity::query()->where('event', 'admin.users.impersonation_started')->sole();

    expect($entry->causer_id)->toBe($this->admin->id)
        ->and($entry->subject_id)->toBe($this->member->id);
});

it('throttles the exchange', function (): void {
    $status = 0;

    for ($i = 0; $i < 200 && $status !== 429; $i++) {
        $status = postJson('/api/v1/auth/impersonation/exchange', ['code' => str_repeat('b', 64)])->status();
    }

    expect($status)->toBe(429);
});
