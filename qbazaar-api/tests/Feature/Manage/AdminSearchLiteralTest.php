<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
    config(['scout.driver' => null]);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('super_admin');
});

function literalCategory(string $slug, string $name): Category
{
    return Category::query()->create([
        'slug' => $slug,
        'name' => ['ar' => $name, 'en' => $name],
        'order' => 1,
        'is_active' => true,
    ]);
}

function searchedCategoryIds(string $term): array
{
    return actingAs(test()->admin)->get(route('admin.categories.index', ['q' => $term]))
        ->assertOk()->viewData('rows')->pluck('id')->all();
}

it('matches a percent sign and an underscore in a category search literally', function (): void {
    $percent = literalCategory('half-off', '50% off');
    $underscore = literalCategory('snake_case', 'snake_case');
    $plain = literalCategory('fifty-off', '50 plain off');
    $letters = literalCategory('snakexcase', 'snakexcase');

    $byPercent = searchedCategoryIds('50%');
    expect($byPercent)->toContain($percent->id)->not->toContain($plain->id);

    $byUnderscore = searchedCategoryIds('ke_ca');
    expect($byUnderscore)->toContain($underscore->id)->not->toContain($letters->id);

    expect(searchedCategoryIds('%%'))->not->toContain($plain->id)->not->toContain($letters->id);
});

it('finds a member by a local number typed with a zero, 00974 or +974', function (string $typed): void {
    $wanted = User::factory()->create(['phone' => '+97455123456']);
    $other = User::factory()->create(['phone' => '+97466000111']);

    $ids = actingAs($this->admin)->get(route('admin.users.index', ['q' => $typed]))
        ->assertOk()->viewData('users')->pluck('id')->all();

    expect($ids)->toContain($wanted->id)->not->toContain($other->id);
})->with(['local' => ['055123'], 'international 00' => ['00974 55123'], 'plus' => ['+97455123'], 'bare' => ['55123']]);
