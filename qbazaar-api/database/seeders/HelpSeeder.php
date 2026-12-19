<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\HelpArticle;
use App\Models\HelpCategory;
use Database\Seeders\Content\HelpCopy;
use Illuminate\Database\Seeder;

class HelpSeeder extends Seeder
{
    /** Article slugs per help category, in display order; the text lives in {@see HelpCopy}. */
    private const array ARTICLE_SLUGS = [
        'getting-started' => ['creating-your-account', 'verifying-your-phone', 'tour-the-app'],
        'buying' => ['searching-for-items', 'contacting-sellers', 'making-an-offer'],
        'selling' => ['posting-your-first-ad', 'taking-great-photos', 'managing-your-ads'],
        'payments-safety' => ['safe-meetups', 'avoiding-scams', 'reporting-issues'],
        'account-security' => ['changing-your-password', 'managing-sessions', 'deleting-your-account'],
    ];

    public function run(): void
    {
        $categories = [
            ['slug' => 'getting-started', 'name' => ['ar' => 'البداية', 'en' => 'Getting Started'], 'icon' => 'Sparkles', 'order' => 1],
            ['slug' => 'buying', 'name' => ['ar' => 'الشراء', 'en' => 'Buying'], 'icon' => 'ShoppingBag', 'order' => 2],
            ['slug' => 'selling', 'name' => ['ar' => 'البيع', 'en' => 'Selling'], 'icon' => 'Tag', 'order' => 3],
            ['slug' => 'payments-safety', 'name' => ['ar' => 'السلامة', 'en' => 'Safety'], 'icon' => 'Shield', 'order' => 4],
            ['slug' => 'account-security', 'name' => ['ar' => 'الحساب والأمان', 'en' => 'Account & Security'], 'icon' => 'Lock', 'order' => 5],
        ];

        foreach ($categories as $cat) {
            $category = HelpCategory::query()->updateOrCreate(
                ['slug' => $cat['slug']],
                [
                    'name' => $cat['name'],
                    'icon' => $cat['icon'],
                    'display_order' => $cat['order'],
                ],
            );

            foreach ($this->articlesOf($cat['slug']) as $article) {
                HelpArticle::query()->updateOrCreate(
                    ['slug' => $article['slug']],
                    [
                        'category_id' => $category->id,
                        'title' => $article['title'],
                        'body' => $article['body'],
                        'excerpt' => $article['excerpt'],
                        'is_published' => true,
                        'display_order' => $article['order'],
                    ],
                );
            }
        }
    }

    /**
     * @return list<array{slug: string, title: array<string, string>, body: array<string, string>, excerpt: array<string, string>, order: int}>
     */
    private function articlesOf(string $categorySlug): array
    {
        $rows = [];

        if ($categorySlug === HelpCopy::FAQ_CATEGORY) {
            $rows[] = ['slug' => HelpCopy::FAQ_SLUG, 'order' => HelpCopy::FAQ_ORDER, ...HelpCopy::FAQ];
        }

        foreach (self::ARTICLE_SLUGS[$categorySlug] as $position => $slug) {
            $rows[] = ['slug' => $slug, 'order' => $position + 1, ...HelpCopy::ARTICLES[$slug]];
        }

        return $rows;
    }
}
