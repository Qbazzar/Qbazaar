<?php

declare(strict_types=1);

it('ships an .htaccess that keeps the public disk static', function (): void {
    $htaccess = file_get_contents(storage_path('app/public/.htaccess'));

    expect($htaccess)
        ->toContain('SetHandler None')
        ->toContain('RewriteRule \.(php[0-9]*|phtml|phar|phps|html?|shtml|svgz?)$ - [NC,F,L]')
        // Its rewrite rules replace the docroot's for /storage, so it repeats the ini deny.
        ->toContain('RewriteRule (^|/)(\.user\.ini|php\.ini|error_log)$ - [NC,F,L]')
        // The vhost's Cloudflare-only <Location "/"> replaces any Require written here.
        ->not->toContain('Require all denied');
});

it('denies the cPanel ini files and error_log in the API docroot', function (): void {
    $htaccess = file_get_contents(public_path('.htaccess'));

    expect($htaccess)
        ->toContain('RewriteRule (^|/)(\.user\.ini|php\.ini|error_log)$ - [NC,F,L]')
        ->not->toContain('Require all denied');
});
