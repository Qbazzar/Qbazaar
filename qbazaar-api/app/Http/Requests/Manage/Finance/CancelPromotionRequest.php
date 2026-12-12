<?php

declare(strict_types=1);

namespace App\Http\Requests\Manage\Finance;

use App\Rules\NoMarkup;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Cancelling a promotion needs a written reason: the seller is shown it and
 * it stays in the finance log next to the refund.
 */
class CancelPromotionRequest extends FormRequest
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
            'reason' => ['required', 'string', 'min:3', 'max:500', new NoMarkup],
        ];
    }

    public function reason(): string
    {
        return trim((string) $this->validated('reason'));
    }
}
