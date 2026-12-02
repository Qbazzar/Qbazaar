<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Reviews;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Body for `POST /api/v1/orders/{id}/reviews`. Eligibility (a completed
 * order of the buyer, not their own sale, not reviewed yet) is decided by
 * ReviewEligibilityService, not here.
 *
 * @bodyParam rating int required 1..5 stars. Example: 5
 * @bodyParam comment string Optional free text, at most `qbazaar.reviews.comment_max_length` (1000) characters. Example: Smooth handover.
 */
class CreateReviewRequest extends FormRequest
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
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:' . (int) config('qbazaar.reviews.comment_max_length')],
        ];
    }

    public function rating(): int
    {
        return (int) $this->validated('rating');
    }

    /**
     * Trimmed; blank means no comment.
     */
    public function comment(): ?string
    {
        $comment = $this->validated('comment');
        $comment = is_string($comment) ? trim($comment) : '';

        return $comment === '' ? null : $comment;
    }
}
