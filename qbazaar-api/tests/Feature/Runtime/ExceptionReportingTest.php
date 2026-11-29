<?php

declare(strict_types=1);

use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;

use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

/**
 * An expected domain answer (a 4xx error code) must not land in the error log
 * with a stack trace; faults still do.
 */
it('does not report a domain error that renders as 4xx', function (ErrorCode $code): void {
    expect(app(ExceptionHandler::class)->shouldReport(new DomainException($code)))->toBeFalse();
})->with([
    'not found' => [ErrorCode::AD_NOT_FOUND],
    'validation' => [ErrorCode::VALIDATION_FAILED],
    'wrong code' => [ErrorCode::ACCOUNT_REAUTH_INVALID],
]);

it('still reports 5xx domain errors and unexpected exceptions', function (): void {
    $handler = app(ExceptionHandler::class);

    expect($handler->shouldReport(new DomainException(ErrorCode::SERVER_ERROR)))->toBeTrue()
        ->and($handler->shouldReport(new DomainException(ErrorCode::AUTH_SOCIAL_PROVIDER_UNAVAILABLE)))->toBeTrue()
        ->and($handler->shouldReport(new RuntimeException('boom')))->toBeTrue();
});

it('answers a missing ad with its 404 code without logging an error', function (): void {
    $log = Log::spy();

    getJson('/api/v1/ads/01JZZZZZZZZZZZZZZZZZZZZZZZ')
        ->assertNotFound()
        ->assertJsonPath('error.code', 'AD_001');

    $log->shouldNotHaveReceived('error');
});
