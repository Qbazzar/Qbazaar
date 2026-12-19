<?php

declare(strict_types=1);

namespace App\Services\Demo;

use App\Models\IntegrationSettingRow;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * The list the retired sign-in box used to show, kept only so it can be read
 * and emptied. One encrypted row of the integration settings table; the cache
 * keeps the ciphertext, so a cache dump holds no passwords. Nothing exposes it.
 *
 * @phpstan-type Entry array{role: string, identifier: string, password: string, sign_in: 'site'|'admin', admin_url: string|null}
 */
class DemoAccountList
{
    private const string ROW_KEY = 'demo_accounts';

    private const string CACHE_KEY = 'demo_accounts_list';

    /**
     * @param list<Entry> $entries
     */
    public function replace(array $entries): void
    {
        IntegrationSettingRow::query()->updateOrCreate(
            ['key' => self::ROW_KEY],
            ['value' => Crypt::encryptString((string) json_encode($entries)), 'is_secret' => true],
        );

        $this->forgetAfterCommit();
    }

    public function clear(): void
    {
        IntegrationSettingRow::query()->whereKey(self::ROW_KEY)->delete();

        $this->forgetAfterCommit();
    }

    /**
     * @return list<Entry>
     */
    public function entries(): array
    {
        $ciphertext = Cache::rememberForever(
            self::CACHE_KEY,
            fn (): string => (string) IntegrationSettingRow::query()->whereKey(self::ROW_KEY)->value('value'),
        );

        return $ciphertext === '' ? [] : $this->decode($ciphertext);
    }

    /**
     * @return list<Entry>
     */
    private function decode(string $ciphertext): array
    {
        try {
            $decoded = json_decode(Crypt::decryptString($ciphertext), true);
        } catch (DecryptException) {
            // APP_KEY rotated: the list is gone until the command writes it again.
            return [];
        }

        return is_array($decoded) ? array_values($decoded) : [];
    }

    private function forgetAfterCommit(): void
    {
        Cache::forget(self::CACHE_KEY);

        DB::afterCommit(fn () => Cache::forget(self::CACHE_KEY));
    }
}
