<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Seo;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Query string for `GET /api/v1/sitemap/{ads|companies}`.
 *
 * @queryParam page int The chunk, from 1. Default 1.
 */
class SitemapPageRequest extends FormRequest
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
            'page' => ['nullable', 'integer', 'min:1', 'max:' . (int) config('qbazaar.sitemap.max_page')],
        ];
    }

    public function page(): int
    {
        return (int) ($this->validated('page') ?? 1);
    }
}
