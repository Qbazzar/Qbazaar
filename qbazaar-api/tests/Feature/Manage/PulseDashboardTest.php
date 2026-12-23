<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

it('denies a guest the Pulse dashboard', function (): void {
    get('/pulse')->assertForbidden();
});

it('denies a signed-in user without the viewPulse gate', function (): void {
    actingAs(User::factory()->create());

    get('/pulse')->assertForbidden();
});

it('renders the Livewire powered dashboard for an authorised super admin', function (): void {
    $admin = User::factory()->create()->assignRole('super_admin');
    Gate::define('viewPulse', fn (?User $user): bool => $user?->hasRole('super_admin') === true);

    actingAs($admin);

    get('/pulse')->assertOk()->assertSee('livewire', false);
});
