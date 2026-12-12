<?php

declare(strict_types=1);

use Illuminate\Support\Arr;

/**
 * @return list<string>
 */
function langFiles(string $locale): array
{
    return collect(glob(lang_path($locale . '/*.php')))->map(fn (string $path): string => basename($path))->sort()->values()->all();
}

it('ships the same translation files in English and Arabic', function (): void {
    expect(langFiles('ar'))->toBe(langFiles('en'));
});

it('has the same translation keys in English and Arabic', function (string $file): void {
    $en = array_keys(Arr::dot(require lang_path('en/' . $file)));
    $ar = array_keys(Arr::dot(require lang_path('ar/' . $file)));

    expect(array_values(array_diff($en, $ar)))->toBe([], "keys missing in ar/{$file}")
        ->and(array_values(array_diff($ar, $en)))->toBe([], "keys missing in en/{$file}");
})->with(fn (): array => array_map(fn (string $file): array => [$file], langFiles('en')));
