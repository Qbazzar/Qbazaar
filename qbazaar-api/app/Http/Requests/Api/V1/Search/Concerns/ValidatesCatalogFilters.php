<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Search\Concerns;

use App\Enums\AccountType;
use App\Enums\AdShipping;
use App\Enums\AdType;
use App\Enums\Condition;
use App\Enums\PriceType;
use App\Rules\CatalogCustomFilters;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

/**
 * The catalog filters `GET /search` and `GET /ads` have in common, so both
 * endpoints validate and mean the same thing.
 */
trait ValidatesCatalogFilters
{
    /**
     * @return array<string, list<mixed>>
     */
    protected function catalogFilterRules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:200'],
            'condition' => ['nullable', Rule::enum(Condition::class)],
            'price_type' => ['nullable', Rule::enum(PriceType::class)],
            'ad_type' => ['nullable', Rule::enum(AdType::class)],
            'shipping' => ['nullable', Rule::enum(AdShipping::class)],
            'seller_type' => ['nullable', Rule::enum(AccountType::class)],
            'buy_now' => ['nullable', 'boolean'],
            'custom_fields' => ['nullable', 'array', new CatalogCustomFilters],
        ];
    }

    /**
     * A reversed budget (max under min) is an error. The check runs only when
     * both bounds are present: a max-only ("under 1000") or min-only filter
     * stays valid, which a plain `gte:price_min` rule would refuse.
     */
    protected function validatePriceRange(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $min = $this->input('price_min');
            $max = $this->input('price_max');

            if (is_numeric($min) && is_numeric($max) && (float) $max < (float) $min) {
                $v->errors()->add('price_max', (string) __('validation.gte.numeric', [
                    'attribute' => 'price_max',
                    'value' => 'price_min',
                ]));
            }
        });
    }

    /**
     * Query strings carry `buy_now=true`, which the boolean rule does not accept.
     */
    protected function normaliseBuyNow(): void
    {
        $buyNow = $this->query('buy_now');

        if (is_string($buyNow) && in_array(strtolower($buyNow), ['true', 'false'], true)) {
            $this->merge(['buy_now' => strtolower($buyNow) === 'true']);
        }
    }
}
