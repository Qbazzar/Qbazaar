<?php

declare(strict_types=1);

// The web draws only the icons in its KNOWN_ICONS table. Reading that file here makes the
// API-side list fail CI the moment the two drift, whichever side changed.
it('lists the same icon names as the web registry', function (): void {
    $source = file_get_contents(dirname(__DIR__, 4) . '/qbazaar-web/components/ui/dynamic-icon.tsx');
    expect($source)->not->toBeFalse();

    preg_match('/export const KNOWN_ICONS[^=]*=\s*\{(.*?)\n\};/s', (string) $source, $table);
    $body = $table[1] ?? '';
    expect($body)->not->toBe('');

    preg_match_all('/^\s{2}([A-Za-z0-9]+):/m', $body, $keys);

    $web = $keys[1];
    $api = (array) config('icons.names');
    sort($web);
    sort($api);

    expect($web)->not->toBeEmpty()->and($api)->toBe($web);
});
