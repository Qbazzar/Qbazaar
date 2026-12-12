<?php

declare(strict_types=1);

use Illuminate\Support\Arr;

/**
 * @return list<string>
 */
function langFiles(string $locale): array
{
    $paths = glob(dirname(__DIR__, 3) . '/lang/' . $locale . '/*.php') ?: [];
    $names = array_map('basename', $paths);
    sort($names);

    return array_values($names);
}

it('ships the same translation files in English and Arabic', function (): void {
    expect(langFiles('ar'))->toBe(langFiles('en'));
});

it('has the same translation keys in English and Arabic', function (string $file): void {
    $en = array_keys(Arr::dot(require dirname(__DIR__, 3) . '/lang/en/' . $file));
    $ar = array_keys(Arr::dot(require dirname(__DIR__, 3) . '/lang/ar/' . $file));

    expect(array_values(array_diff($en, $ar)))->toBe([], "keys missing in ar/{$file}")
        ->and(array_values(array_diff($ar, $en)))->toBe([], "keys missing in en/{$file}");
})->with(fn (): array => array_map(fn (string $file): array => [$file], langFiles('en')));
