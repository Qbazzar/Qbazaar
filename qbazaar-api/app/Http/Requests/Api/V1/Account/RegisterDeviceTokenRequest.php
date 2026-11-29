<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Account;

use App\Enums\DevicePlatform;
use App\Services\Push\Apns\ApnsPushSender;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Device-token registration payload.
 *
 * `platform` is optional and defaults to `web`. It decides the transport:
 * web and android tokens are FCM registration tokens, ios tokens are raw
 * APNs device tokens (hex) delivered straight to APNs.
 *
 * @bodyParam token string required FCM registration token (web, android) or APNs device token (ios). Example: fcm-registration-token
 * @bodyParam platform string Platform the token belongs to (web|android|ios). Defaults to web. Example: web
 */
class RegisterDeviceTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'token' => [
                'required', 'string', 'max:512',
                // An APNs device token is hex; anything else would only bounce off APNs.
                Rule::when($this->input('platform') === DevicePlatform::IOS->value, ['regex:' . ApnsPushSender::TOKEN_PATTERN]),
            ],
            'platform' => ['sometimes', Rule::in(DevicePlatform::values())],
        ];
    }
}
