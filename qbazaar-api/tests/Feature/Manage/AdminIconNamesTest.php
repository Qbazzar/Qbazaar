<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\HelpCategory;
use App\Models\User;
use App\Rules\KnownIconName;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
    config(['scout.driver' => null]);
    $this->seed(RolesAndPermissionsSeeder::class);

    actingAs(User::factory()->create()->assignRole('super_admin'));
});

function iconCategory(?string $icon): Category
{
    return Category::query()->create([
        'slug' => 'cars-' . strtolower(Str::random(6)),
        'name' => ['ar' => 'سيارات', 'en' => 'Cars'],
        'icon' => $icon,
        'order' => 1,
        'is_active' => true,
    ]);
}

function iconHelpCategory(?string $icon): HelpCategory
{
    return HelpCategory::query()->create([
        'slug' => 'safety-' . strtolower(Str::random(6)),
        'name' => ['ar' => 'الأمان', 'en' => 'Safety'],
        'description' => ['ar' => 'نصائح', 'en' => 'Tips'],
        'icon' => $icon,
        'display_order' => 1,
    ]);
}

/** @return array<string, mixed> */
function categoryInput(Category $category, string $icon): array
{
    return ['name' => ['ar' => 'سيارات', 'en' => 'Cars'], 'slug' => $category->slug, 'icon' => $icon, 'order' => 1, 'is_active' => 1];
}

/** @return array<string, mixed> */
function helpCategoryInput(HelpCategory $category, string $icon): array
{
    return ['slug' => $category->slug, 'icon' => $icon, 'display_order' => 1, 'name_ar' => 'الأمان'];
}

it('knows every icon the seeders use', function (string $name): void {
    expect(KnownIconName::isKnown($name))->toBeTrue();
})->with([
    'Car', 'Home', 'Smartphone', 'Sofa', 'Shirt', 'Briefcase', 'Wrench', 'PawPrint', 'Bike', 'Factory',
    'Sparkles', 'ShoppingBag', 'Tag', 'Shield', 'Lock',
]);

it('matches names the way the web does', function (string $name, bool $known): void {
    expect(KnownIconName::isKnown($name))->toBe($known);
})->with([
    'kebab case' => ['shield-alert', true],
    'lower case' => ['car', true],
    'pascal case' => ['ShieldAlert', true],
    'no word break' => ['shieldalert', false],
    'unknown' => ['business', false],
]);

describe('categories', function (): void {
    it('accepts a listed icon and offers the list', function (): void {
        $category = iconCategory(null);

        $this->put(route('admin.categories.update', $category), categoryInput($category, 'Bike'))->assertSessionHasNoErrors();
        expect($category->fresh()->icon)->toBe('Bike');

        $this->get(route('admin.categories.edit', $category))
            ->assertOk()
            ->assertSee('list="icon-names"', false)
            ->assertSee('<option value="Car">', false);
    });

    it('refuses an unlisted icon', function (): void {
        $category = iconCategory('Car');

        $this->put(route('admin.categories.update', $category), categoryInput($category, 'rocket'))->assertSessionHasErrors('icon');
        expect($category->fresh()->icon)->toBe('Car');
    });

    it('refuses a different unknown icon than the stored one', function (): void {
        $category = iconCategory('legacy-icon');

        $this->put(route('admin.categories.update', $category), categoryInput($category, 'other-legacy'))->assertSessionHasErrors('icon');
        expect($category->fresh()->icon)->toBe('legacy-icon');
    });

    it('lets a row with a legacy icon save its other fields', function (): void {
        $category = iconCategory('legacy-icon');

        $this->put(route('admin.categories.update', $category), categoryInput($category, 'legacy-icon') + ['name' => ['ar' => 'مركبات', 'en' => 'Vehicles']])
            ->assertSessionHasNoErrors();
        expect($category->fresh()->icon)->toBe('legacy-icon');
    });
});

describe('help categories', function (): void {
    it('accepts a listed icon and refuses an unlisted one', function (): void {
        $category = iconHelpCategory(null);

        $this->put(route('admin.help-categories.update', $category), helpCategoryInput($category, 'rocket'))->assertSessionHasErrors('icon');
        $this->put(route('admin.help-categories.update', $category), helpCategoryInput($category, 'Lock'))->assertSessionHasNoErrors();

        expect($category->fresh()->icon)->toBe('Lock');
    });

    it('lets a row with a legacy icon save its other fields', function (): void {
        $category = iconHelpCategory('book');

        $this->put(route('admin.help-categories.update', $category), helpCategoryInput($category, 'book'))->assertSessionHasNoErrors();
        expect($category->fresh()->icon)->toBe('book');
    });

    it('offers the list on the form', function (): void {
        $this->get(route('admin.help-categories.create'))
            ->assertOk()
            ->assertSee('list="icon-names"', false)
            ->assertSee('<option value="Sparkles">', false);
    });
});
