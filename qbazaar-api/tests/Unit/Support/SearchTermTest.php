<?php

declare(strict_types=1);

use App\Support\Admin\SearchTerm;

function usableTerm(string $raw): SearchTerm
{
    return SearchTerm::from($raw) ?? throw new LogicException('Expected a usable term.');
}

beforeEach(function (): void {
    config(['qbazaar.business.admin_search_min_length' => 2]);
});

it('ignores an empty or too short term', function (?string $raw): void {
    expect(SearchTerm::from($raw))->toBeNull();
})->with(['null' => [null], 'empty' => [''], 'blank' => ['   '], 'one letter' => ['a'], 'padded letter' => [' b ']]);

it('measures the minimum in characters, not bytes', function (): void {
    expect(SearchTerm::from('س'))->toBeNull()
        ->and(SearchTerm::from('سا'))->not->toBeNull();
});

it('escapes wildcards so they match literally', function (): void {
    $term = usableTerm('50%_off\\');

    expect($term->contains())->toBe('%50\\%\\_off\\\\%')
        ->and($term->prefix())->toBe('50\\%\\_off\\\\%');
});

it('tells emails and phone numbers apart', function (): void {
    expect(usableTerm('a@b')->isEmail())->toBeTrue()
        ->and(usableTerm('+974 5512')->isPhone())->toBeTrue()
        ->and(usableTerm('+974 5512')->digits())->toBe('9745512')
        ->and(usableTerm('ahmed')->isPhone())->toBeFalse();
});
