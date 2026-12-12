<?php

declare(strict_types=1);

namespace App\Http\Requests\Manage\Finance;

use App\Enums\PromotionRefundMode;
use App\Rules\NoMarkup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'refund_mode' => ['sometimes', Rule::enum(PromotionRefundMode::class)],
            'quoted_pro_rata' => ['nullable', 'decimal:0,2', 'min:0'],
            'quoted_full' => ['nullable', 'decimal:0,2', 'min:0'],
        ];
    }

    public function refundMode(): PromotionRefundMode
    {
        return PromotionRefundMode::tryFrom((string) $this->validated('refund_mode')) ?? PromotionRefundMode::PRO_RATA;
    }

    public function quotedAmount(): ?string
    {
        $amount = $this->validated('quoted_' . $this->refundMode()->value);

        return $amount === null || $amount === '' ? null : (string) $amount;
    }

    public function reason(): string
    {
        return trim((string) $this->validated('reason'));
    }
}
