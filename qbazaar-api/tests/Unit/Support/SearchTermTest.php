<?php

declare(strict_types=1);

use App\Support\Admin\SearchTerm;

beforeEach(function (): void {
    config(['qbazaar.business.admin_search_min_length' => 2]);
});

it('ignores an empty or too short term', function (?string $raw): void {
    expect(SearchTerm::from($raw))->toBeNull();
})->with([null, '', '   ', 'a', ' b ']);

it('measures the minimum in characters, not bytes', function (): void {
    expect(SearchTerm::from('س'))->toBeNull()
        ->and(SearchTerm::from('سا'))->not->toBeNull();
});

it('escapes wildcards so they match literally', function (): void {
    $term = SearchTerm::from('50%_off\\');

    expect($term->contains())->toBe('%50\\%\\_off\\\\%')
        ->and($term->prefix())->toBe('50\\%\\_off\\\\%');
});

it('tells emails and phone numbers apart', function (): void {
    expect(SearchTerm::from('a@b')->isEmail())->toBeTrue()
        ->and(SearchTerm::from('+974 5512')->isPhone())->toBeTrue()
        ->and(SearchTerm::from('+974 5512')->digits())->toBe('9745512')
        ->and(SearchTerm::from('ahmed')->isPhone())->toBeFalse();
});
