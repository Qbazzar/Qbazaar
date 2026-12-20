<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Auth;

use App\Enums\DeviceCodeChannel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * @bodyParam challenge_token string required The token from the 202 sign-in response.
 * @bodyParam channel string optional Send the code by `sms` or `email`; omitted, the channel in use stays.
 */
class DeviceResendRequest extends FormRequest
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
            'challenge_token' => ['required', 'string', 'size:64'],
            'channel' => ['sometimes', 'string', Rule::enum(DeviceCodeChannel::class)],
        ];
    }
}
