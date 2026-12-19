<?php

declare(strict_types=1);

use App\Models\Category;
use App\Services\Catalog\CatalogCache;
use Database\Seeders\Content\CategoryCopy;
use Database\Seeders\Content\HelpCopy;
use Database\Seeders\Content\SitePages;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Writes the December 2026 website copy into the database: the CMS pages, the Help Centre
 * articles (plus the new FAQ article) and the names and descriptions of the ten root categories.
 *
 * Nobody has edited these records in /admin yet, so the existing ones are overwritten by slug;
 * running it twice leaves the same rows. Pages and articles go in as one upsert each. Category rows are
 * saved quietly and the catalogue cache is flushed once at the end.
 */
return new class extends Migration
{
    /** The car field labels the copy renames (English only, the Arabic labels already match). */
    private const array CAR_LABELS = ['year' => ['Year', 'Model year'], 'fuel_type' => ['Fuel', 'Fuel type']];

    /** The one page this migration creates; every other page is already there. */
    private const string NEW_PAGE = 'posting-rules';

    public function up(): void
    {
        DB::transaction(function (): void {
            $this->writePages();
            $this->writeHelpArticles();
            $this->writeCategories();
        });

        $this->forgetCaches();
    }

    public function down(): void
    {
        // The earlier text was placeholders and seed copy; there is nothing worth restoring.
    }

    private function writePages(): void
    {
        $now = now();
        $rows = [];
        $existing = DB::table('pages')->whereIn('slug', array_keys(SitePages::PAGES))->pluck('slug')->all();

        foreach (SitePages::PAGES as $slug => $page) {
            // about and terms on a fresh database come from PageSeeder, like contact.
            if ($slug !== self::NEW_PAGE && ! in_array($slug, $existing, true)) {
                continue;
            }

            $rows[] = [
                'id' => (string) Str::ulid(),
                'slug' => $slug,
                'title' => $this->json($page['title']),
                'body' => $this->json($page['body']),
                'is_published' => true,
                'published_at' => $now,
                'display_order' => $page['display_order'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        // Existing rows keep their id, order and creation date.
        DB::table('pages')->upsert($rows, ['slug'], ['title', 'body', 'is_published', 'published_at', 'updated_at']);
    }

    private function writeHelpArticles(): void
    {
        $categories = DB::table('help_categories')->pluck('id', 'slug');
        $now = now();
        $rows = [];

        foreach ($this->helpArticles() as $slug => $article) {
            $categoryId = $categories[$article['category']] ?? null;

            // A fresh database has no help categories yet: HelpSeeder writes the same text.
            if ($categoryId === null) {
                continue;
            }

            $rows[] = [
                'id' => (string) Str::ulid(),
                'category_id' => $categoryId,
                'slug' => $slug,
                'title' => $this->json($article['title']),
                'body' => $this->json($article['body']),
                'excerpt' => $this->json($article['excerpt']),
                'is_published' => true,
                'display_order' => $article['order'],
                'views_count' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            DB::table('help_articles')->upsert($rows, ['slug'], ['title', 'body', 'excerpt', 'is_published', 'updated_at']);
        }
    }

    /**
     * @return array<string, array{category: string, order: int, title: array<string, string>, body: array<string, string>, excerpt: array<string, string>}>
     */
    private function helpArticles(): array
    {
        $articles = [HelpCopy::FAQ_SLUG => ['category' => HelpCopy::FAQ_CATEGORY, 'order' => HelpCopy::FAQ_ORDER, ...HelpCopy::FAQ]];

        // The existing articles keep the category and position they already have.
        $placed = DB::table('help_articles')
            ->whereIn('help_articles.slug', array_keys(HelpCopy::ARTICLES))
            ->join('help_categories', 'help_categories.id', '=', 'help_articles.category_id')
            ->get(['help_articles.slug as slug', 'help_categories.slug as category', 'help_articles.display_order as display_order']);

        foreach ($placed as $row) {
            $articles[$row->slug] = ['category' => $row->category, 'order' => (int) $row->display_order, ...HelpCopy::ARTICLES[$row->slug]];
        }

        return $articles;
    }

    private function writeCategories(): void
    {
        $categories = Category::query()
            ->whereNull('parent_id')
            ->whereIn('slug', array_keys(CategoryCopy::ROOTS))
            ->get()
            ->keyBy('slug');

        foreach ($categories as $slug => $category) {
            $category->forceFill(CategoryCopy::ROOTS[$slug])->saveQuietly();
        }

        $this->relabelCarFields();
    }

    private function relabelCarFields(): void
    {
        $cars = Category::query()->where('slug', 'cars')->first();

        if ($cars === null || $cars->custom_fields === null) {
            return;
        }

        $fields = array_map(fn (array $field): array => $this->relabel($field), $cars->custom_fields);

        $cars->forceFill(['custom_fields' => $fields])->saveQuietly();
    }

    /**
     * @param array<string, mixed> $field
     * @return array<string, mixed>
     */
    private function relabel(array $field): array
    {
        [$before, $after] = self::CAR_LABELS[$field['key'] ?? ''] ?? [null, null];

        if ($before !== null && ($field['label']['en'] ?? null) === $before) {
            $field['label']['en'] = $after;
        }

        return $field;
    }

    /** @param array<string, string> $value */
    private function json(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function forgetCaches(): void
    {
        Cache::forget('pages.list');

        foreach (array_keys(SitePages::PAGES) as $slug) {
            Cache::forget("pages.show.{$slug}");
        }

        Cache::forget('help.categories');
        app(CatalogCache::class)->taxonomyChanged();
    }
};
