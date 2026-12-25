<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\Admin\StaffDirectory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    // The seeder ships a super admin who would hold every permission.
    User::query()->delete();

    $this->moderator = User::factory()->create()->assignRole('moderator');
    $this->direct = User::factory()->create()->givePermissionTo('ads.approve');
    $this->suspended = User::factory()->suspended()->create()->assignRole('moderator');
    $this->support = User::factory()->create()->assignRole('support');
    $this->customer = User::factory()->create();
});

it('returns only the active staff who hold the permission', function (): void {
    $staff = app(StaffDirectory::class)->activeWithPermission('ads.approve');

    expect($staff->modelKeys())->toEqualCanonicalizing([$this->moderator->id, $this->direct->id]);
});

it('leaves out the excepted user', function (): void {
    $staff = app(StaffDirectory::class)->activeWithPermission('ads.approve', exceptUserId: (string) $this->moderator->id);

    expect($staff->modelKeys())->toBe([$this->direct->id]);
});

it('keeps suspended staff when any status is asked for', function (): void {
    $staff = app(StaffDirectory::class)->withPermissionInAnyStatus('ads.approve');

    expect($staff->modelKeys())->toEqualCanonicalizing([$this->moderator->id, $this->direct->id, $this->suspended->id]);
});

it('hands over the active holders in chunks', function (): void {
    $chunks = [];

    app(StaffDirectory::class)->chunkActiveWithPermission('ads.approve', 1, function ($staff) use (&$chunks): void {
        $chunks[] = $staff->modelKeys();
    });

    expect($chunks)->toHaveCount(2)
        ->and(array_merge(...$chunks))->toEqualCanonicalizing([$this->moderator->id, $this->direct->id]);
});

it('finds nobody for an unknown permission', function (): void {
    $directory = app(StaffDirectory::class);
    $directory->chunkActiveWithPermission('nothing.here', 1, fn () => $this->fail('No chunk was expected.'));

    expect($directory->activeWithPermission('nothing.here'))->toBeEmpty()
        ->and($directory->withPermissionInAnyStatus('nothing.here'))->toBeEmpty();
});
