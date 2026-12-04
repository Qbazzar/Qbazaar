<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Account;

use App\Data\Account\StepUpProof;
use App\Http\Requests\Api\V1\Account\Concerns\ConfirmsWithPasswordOrCode;
use App\Rules\NoMarkup;
use App\Rules\ValidIban;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Confirmed with exactly one of `password` or `reauth_code` (accounts without
 * a password must use the code), as the other sensitive account changes.
 *
 * @bodyParam holder_name string The name on the account. Example: Ahmed Al-Ali
 * @bodyParam iban string The IBAN; spaces are ignored. Example: QA58 DOHB 0000 1234 5678 90AB CDEF G
 * @bodyParam bank_name string Optional bank name. Example: Doha Bank
 * @bodyParam is_default boolean Make this the payout account. Example: true
 * @bodyParam password string Current account password; omit when sending reauth_code. Example: Str0ng!Pass
 * @bodyParam reauth_code string Code from POST /account/reauth-code; required for accounts without a password. Example: 123456
 */
class StoreBankAccountRequest extends FormRequest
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
        return [
            'holder_name' => ['required', 'string', 'min:2', 'max:120', new NoMarkup],
            'iban' => ['required', 'string', 'max:42', new ValidIban],
            'bank_name' => ['sometimes', 'nullable', 'string', 'max:120', new NoMarkup],
            'is_default' => ['sometimes', 'boolean'],
            ...$this->stepUpRules('password'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->stepUpMessages('password');
    }

    public function holderName(): string
    {
        return trim((string) $this->validated('holder_name'));
    }

    public function iban(): string
    {
        return (string) $this->validated('iban');
    }

    public function bankName(): ?string
    {
        $name = $this->validated('bank_name');

        return is_string($name) && trim($name) !== '' ? trim($name) : null;
    }

    public function wantsDefault(): bool
    {
        return $this->boolean('is_default');
    }

    public function stepUpProof(): StepUpProof
    {
        return $this->stepUpProofFrom('password');
    }
}
