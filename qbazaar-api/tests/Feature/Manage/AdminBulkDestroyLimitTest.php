<?php

declare(strict_types=1);

use App\Models\Page;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
    actingAs(User::factory()->create()->assignRole('super_admin'));
});

it('refuses a bulk delete with more ids than the cap, for every content list', function (string $route): void {
    $ids = array_map(fn (): string => (string) Str::ulid(), range(1, (int) config('qbazaar.admin.bulk_action_max') + 1));

    $this->post(route($route), ['ids' => $ids])->assertSessionHasErrors('ids');
})->with(['admin.pages.bulk-destroy', 'admin.help-articles.bulk-destroy', 'admin.help-categories.bulk-destroy', 'admin.moderation-rules.bulk-destroy']);

it('refuses ids that are not ULIDs or repeat', function (): void {
    $id = (string) Str::ulid();

    $this->post(route('admin.pages.bulk-destroy'), ['ids' => ['1 OR 1=1']])->assertSessionHasErrors('ids.0');
    $this->post(route('admin.pages.bulk-destroy'), ['ids' => [$id, $id]])->assertSessionHasErrors('ids.0');
});

it('still deletes a valid selection', function (): void {
    $page = Page::query()->create([
        'slug' => 'about',
        'title' => ['ar' => 'من نحن', 'en' => 'About us'],
        'body' => ['ar' => 'المحتوى', 'en' => 'The body'],
        'is_published' => true,
        'published_at' => now(),
        'display_order' => 1,
    ]);

    $this->post(route('admin.pages.bulk-destroy'), ['ids' => [$page->id]])->assertSessionHasNoErrors();

    expect(Page::query()->whereKey($page->id)->exists())->toBeFalse();
});
