<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Account;

use App\Data\Account\StepUpProof;
use App\Http\Requests\Api\V1\Account\Concerns\ConfirmsWithPasswordOrCode;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Removing a payout account can hand the default to another one, so it is
 * confirmed like adding one: exactly one of `password` or `reauth_code`.
 *
 * @bodyParam password string Current account password; omit when sending reauth_code. Example: Str0ng!Pass
 * @bodyParam reauth_code string Code from POST /account/reauth-code; required for accounts without a password. Example: 123456
 */
class DeleteBankAccountRequest extends FormRequest
{
    use ConfirmsWithPasswordOrCode;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->stepUpRules('password');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->stepUpMessages('password');
    }

    public function stepUpProof(): StepUpProof
    {
        return $this->stepUpProofFrom('password');
    }
}
