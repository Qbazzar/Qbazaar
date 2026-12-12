<?php

declare(strict_types=1);

namespace App\Services\Content;

use Database\Seeders\Content\PrivacyPolicy;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Rewrites the seeded texts that promised online payment, a wallet,
 * commission or paid promotion, for the stage where payments are off.
 *
 * A stored text is replaced only when it is still exactly the text this
 * project seeded, per language, so anything the staff edited in /admin is
 * left alone. Running it again finds nothing left to replace.
 */
class PaymentsOffContentRewriter
{
    /** The help category the seeder first named after payments. */
    private const array HELP_CATEGORY_BEFORE = ['ar' => 'الدفع والأمان', 'en' => 'Payments & Safety'];

    private const array HELP_CATEGORY_AFTER = ['ar' => 'السلامة', 'en' => 'Safety'];

    /**
     * @return array{pages: int, help_categories: int} how many records changed
     */
    public function run(): array
    {
        return $this->apply(false);
    }

    /**
     * Puts the old wording back, again only where the text is still exactly
     * the one this class wrote.
     *
     * @return array{pages: int, help_categories: int}
     */
    public function revert(): array
    {
        return $this->apply(true);
    }

    /**
     * @return array{pages: int, help_categories: int}
     */
    private function apply(bool $reverse): array
    {
        $changed = [
            'pages' => $this->rewritePrivacyPolicy($reverse),
            'help_categories' => $this->rewriteHelpCategory($reverse),
        ];

        $this->forgetCaches();

        return $changed;
    }

    private function rewritePrivacyPolicy(bool $reverse): int
    {
        $page = DB::table('pages')->where('slug', 'privacy')->first(['id', 'body']);

        if ($page === null) {
            return 0;
        }

        $body = $this->replaceUntouched(
            $this->decode($page->body),
            $reverse ? PrivacyPolicy::BODY : PrivacyPolicy::BODY_WITH_PAYMENTS,
            $reverse ? PrivacyPolicy::BODY_WITH_PAYMENTS : PrivacyPolicy::BODY,
        );

        if ($body === null) {
            return 0;
        }

        DB::table('pages')->where('id', $page->id)->update([
            'body' => $this->encode($body),
            // The page shows this as its "last updated" date.
            'published_at' => now(),
            'updated_at' => now(),
        ]);

        return 1;
    }

    private function rewriteHelpCategory(bool $reverse): int
    {
        $category = DB::table('help_categories')->where('slug', 'payments-safety')->first(['id', 'name']);

        if ($category === null) {
            return 0;
        }

        $name = $this->replaceUntouched(
            $this->decode($category->name),
            $reverse ? self::HELP_CATEGORY_AFTER : self::HELP_CATEGORY_BEFORE,
            $reverse ? self::HELP_CATEGORY_BEFORE : self::HELP_CATEGORY_AFTER,
        );

        if ($name === null) {
            return 0;
        }

        DB::table('help_categories')->where('id', $category->id)->update([
            'name' => $this->encode($name),
            'updated_at' => now(),
        ]);

        return 1;
    }

    /**
     * The stored translations with each untouched language swapped for its
     * new text, or null when nothing was replaced.
     *
     * @param array<string, string> $stored
     * @param array<string, string> $before
     * @param array<string, string> $after
     * @return array<string, string>|null
     */
    private function replaceUntouched(array $stored, array $before, array $after): ?array
    {
        $replaced = false;

        foreach ($before as $locale => $text) {
            if (($stored[$locale] ?? null) === $text) {
                $stored[$locale] = $after[$locale];
                $replaced = true;
            }
        }

        return $replaced ? $stored : null;
    }

    /**
     * @return array<string, string>
     */
    private function decode(mixed $json): array
    {
        $decoded = json_decode((string) $json, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array<string, string> $value
     */
    private function encode(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function forgetCaches(): void
    {
        Cache::forget('pages.list');
        Cache::forget('pages.show.privacy');
        Cache::forget('help.categories');
    }
}
