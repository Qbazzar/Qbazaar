<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Page;
use Database\Seeders\Content\SitePages;
use Illuminate\Database\Seeder;

class PageSeeder extends Seeder
{
    public function run(): void
    {
        $pages = [
            [
                'slug' => 'contact',
                'title' => ['ar' => 'تواصل معنا', 'en' => 'Contact Us'],
                'body' => [
                    'ar' => '<p>هل لديك سؤال؟ راسلنا على <a href="mailto:support@qbazaar.qa">support@qbazaar.qa</a> أو افتح تذكرة دعم من حسابك.</p>',
                    'en' => '<p>Got a question? Email us at <a href="mailto:support@qbazaar.qa">support@qbazaar.qa</a> or open a support ticket from your account.</p>',
                ],
                'display_order' => 4,
            ],
        ];

        foreach (SitePages::PAGES as $slug => $page) {
            $pages[] = ['slug' => $slug, ...$page];
        }

        foreach ($pages as $row) {
            Page::query()->updateOrCreate(
                ['slug' => $row['slug']],
                [
                    'title' => $row['title'],
                    'body' => $row['body'],
                    'is_published' => true,
                    'published_at' => now(),
                    'display_order' => $row['display_order'],
                ],
            );
        }
    }
}
