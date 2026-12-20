<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\get;

uses(RefreshDatabase::class);

it('sends the API host root to the admin panel instead of a default page', function (): void {
    get('/')->assertRedirect('/admin');
});

it('still asks a guest to sign in once redirected', function (): void {
    get('/admin')->assertRedirect(route('admin.login'));
});
