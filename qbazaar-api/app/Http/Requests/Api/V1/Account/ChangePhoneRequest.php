<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Account;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * @bodyParam phone string required The new Qatari number; must not belong to an account that verified it. Example: +97455123456
 * @bodyParam reauth_code string required Code from POST /account/reauth-code. Example: 123456
 */
class ChangePhoneRequest extends FormRequest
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
            'phone' => ['required', 'string', 'regex:' . config('qbazaar.phone_regex'), Rule::unique('users', 'phone')->where('phone_verified', true)],
            'reauth_code' => ['required', 'string', 'regex:/^[0-9]{6}$/'],
        ];
    }
}
