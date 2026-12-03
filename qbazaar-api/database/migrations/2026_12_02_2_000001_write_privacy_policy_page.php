<?php

declare(strict_types=1);

use Database\Seeders\Content\PrivacyPolicy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Replaces the one-line placeholder at /p/privacy with the real policy, which the App Store and
 * Google Play listings link to. A policy the owner already edited in /admin/pages is left alone;
 * a missing page is created. The body is trusted static content, so it goes in through DB::table
 * like the footer pages (2026_10_11_090000).
 */
return new class extends Migration
{
    private const SLUG = 'privacy';

    private const TITLE = ['ar' => 'سياسة الخصوصية', 'en' => 'Privacy Policy'];

    public function up(): void
    {
        $page = DB::table('pages')->where('slug', self::SLUG)->first(['id', 'body']);

        if ($page === null) {
            DB::table('pages')->insert($this->newPage());
        } elseif ($this->bodyOf($page) == PrivacyPolicy::PLACEHOLDER_BODY) {
            $this->writeBody($page->id, PrivacyPolicy::BODY, PrivacyPolicy::META_DESCRIPTION);
        }

        $this->forgetCache();
    }

    public function down(): void
    {
        $page = DB::table('pages')->where('slug', self::SLUG)->first(['id', 'body']);

        // Only the text this migration wrote goes back; later edits stay.
        if ($page !== null && $this->bodyOf($page) == PrivacyPolicy::BODY) {
            $this->writeBody($page->id, PrivacyPolicy::PLACEHOLDER_BODY, null);
            $this->forgetCache();
        }
    }

    /** @return array<string, string>|null */
    private function bodyOf(object $page): ?array
    {
        $body = json_decode((string) $page->body, true);

        return is_array($body) ? $body : null;
    }

    /**
     * @param array<string, string> $body
     * @param array<string, string>|null $metaDescription
     */
    private function writeBody(string $id, array $body, ?array $metaDescription): void
    {
        DB::table('pages')->where('id', $id)->update([
            'body' => $this->json($body),
            'meta_description' => $metaDescription === null ? null : $this->json($metaDescription),
            // The page shows this as its "last updated" date.
            'published_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @return array<string, mixed> */
    private function newPage(): array
    {
        $now = now();

        return [
            'id' => (string) Str::ulid(),
            'slug' => self::SLUG,
            'title' => $this->json(self::TITLE),
            'body' => $this->json(PrivacyPolicy::BODY),
            'meta_description' => $this->json(PrivacyPolicy::META_DESCRIPTION),
            'is_published' => true,
            'published_at' => $now,
            'display_order' => 3,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /** @param array<string, string> $value */
    private function json(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function forgetCache(): void
    {
        Cache::forget('pages.list');
        Cache::forget('pages.show.' . self::SLUG);
    }
};
