<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Auth;

use App\Enums\SocialProvider;
use App\Http\Requests\Api\V1\Auth\Concerns\AcceptsRegistrationDetails;
use App\Services\Auth\Social\SocialCredential;
use Illuminate\Foundation\Http\FormRequest;

/**
 * One credential per call, by provider: Google `code` (web popup) or
 * `id_token` (apps), Apple `id_token` (+ `nonce`, first-time `name`),
 * Facebook `access_token`. A new person completes sign-up with the `ticket`
 * from the AUTH_011 answer plus their details instead.
 *
 * @bodyParam code string Google web only. The one-time code of the Google Identity Services popup.
 * @bodyParam id_token string The OpenID Connect id_token from Google / Apple sign-in.
 * @bodyParam access_token string Facebook only. The user access token from the Facebook SDK.
 * @bodyParam nonce string Optional. The nonce given to the Apple SDK; the token must carry it.
 * @bodyParam client string Optional. `web` from the browser; Apple then requires the nonce.
 * @bodyParam name string Optional. Apple only shares the name on the first sign-in.
 * @bodyParam ticket string Sign-up completion. The `details.ticket` of the AUTH_011 answer, sent instead of the code or token.
 * @bodyParam full_name string Sign-up only. Example: Ahmed Al-Ali
 * @bodyParam phone string Sign-up only, +974XXXXXXXX. Example: +97455123456
 * @bodyParam account_type string Sign-up only, `private` or `business`. Example: private
 * @bodyParam language string Sign-up only, `ar` or `en`. Example: ar
 * @bodyParam accepted_terms boolean Sign-up only, must be `true`. Example: true
 */
class SocialSignInRequest extends FormRequest
{
    use AcceptsRegistrationDetails;

    private const array CREDENTIAL_FIELDS = ['id_token', 'code', 'access_token'];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $allowed = $this->credentialFields();
        $rules = [
            'ticket' => ['sometimes', 'string', 'max:2048'],
            'nonce' => ['sometimes', 'nullable', 'string', 'max:255'],
            'name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'client' => ['sometimes', 'nullable', 'string', 'in:web'],
            ...$this->registrationRules(),
            ...($this->filled('ticket') && ! $this->hasAny(['full_name', 'phone', 'account_type', 'accepted_terms']) ? ['full_name' => ['required']] : []),
        ];

        foreach (self::CREDENTIAL_FIELDS as $field) {
            $others = array_values(array_diff(self::CREDENTIAL_FIELDS, [$field]));
            $rules[$field] = in_array($field, $allowed, true)
                ? ['required_without_all:ticket,' . implode(',', $others), 'nullable', 'string', 'max:8192']
                : ['prohibited'];
        }

        return $rules;
    }

    public function credential(): SocialCredential
    {
        $string = fn (string $key): ?string => is_string($this->validated($key)) ? $this->validated($key) : null;

        return new SocialCredential(
            idToken: $string('id_token'),
            code: $string('code'),
            accessToken: $string('access_token'),
            ticket: $string('ticket'),
            nonce: $string('nonce'),
            name: $string('name'),
            client: $string('client'),
        );
    }

    /**
     * @return list<string>
     */
    private function credentialFields(): array
    {
        $provider = $this->route('provider');
        $provider = $provider instanceof SocialProvider ? $provider : SocialProvider::tryFrom((string) $provider);

        return match ($provider) {
            SocialProvider::GOOGLE => ['code', 'id_token'],
            SocialProvider::FACEBOOK => ['access_token'],
            default => ['id_token'],
        };
    }
}
