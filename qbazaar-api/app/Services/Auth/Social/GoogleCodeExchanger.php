<?php

declare(strict_types=1);

namespace App\Services\Auth\Social;

use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpClient;
use Illuminate\Support\Facades\Log;

/**
 * Trades the one-time code of the Google Identity Services popup for the
 * user's id_token. The popup flow uses the pseudo redirect URI "postmessage".
 * The id_token still goes through the normal verifier afterwards.
 */
class GoogleCodeExchanger
{
    private const string TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public function __construct(
        private readonly HttpClient $http,
    ) {}

    /**
     * @throws DomainException AUTH_013 when Google refuses the code,
     *                         AUTH_015 when Google is not configured or unreachable
     */
    public function exchange(string $code): string
    {
        $clientId = config('services.google.web_client_id');
        $secret = config('services.google.client_secret');

        if (! is_string($clientId) || $clientId === '' || ! is_string($secret) || $secret === '') {
            throw new DomainException(ErrorCode::AUTH_SOCIAL_PROVIDER_UNAVAILABLE);
        }

        try {
            $response = $this->http->asForm()->timeout(5)->post(self::TOKEN_URL, [
                'code' => $code,
                'client_id' => $clientId,
                'client_secret' => $secret,
                'redirect_uri' => 'postmessage',
                'grant_type' => 'authorization_code',
            ]);
        } catch (ConnectionException $exception) {
            Log::warning('Google token endpoint is unreachable.', ['error' => $exception->getMessage()]);

            throw new DomainException(ErrorCode::AUTH_SOCIAL_PROVIDER_UNAVAILABLE);
        }

        if ($response->serverError()) {
            throw new DomainException(ErrorCode::AUTH_SOCIAL_PROVIDER_UNAVAILABLE);
        }

        $idToken = $response->json('id_token');

        if ($response->failed() || ! is_string($idToken) || $idToken === '') {
            throw new DomainException(ErrorCode::AUTH_SOCIAL_TOKEN_INVALID);
        }

        return $idToken;
    }
}
