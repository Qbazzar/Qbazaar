<?php

declare(strict_types=1);

namespace App\Services\Demo;

use App\Enums\PlatformSetting;
use App\Models\IntegrationSettingRow;
use App\Services\Settings\SettingsService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The accounts and passwords shown in the sign-in box. Stored as one
 * encrypted row of the integration settings table (never a plain setting),
 * and handed to the public endpoint only while the admin switch is on.
 * The cache keeps the ciphertext, so a cache dump holds no passwords.
 *
 * @phpstan-type Entry array{role: string, identifier: string, password: string, sign_in: 'site'|'admin', admin_url: string|null}
 */
class DemoAccountList
{
    private const string ROW_KEY = 'demo_accounts';

    private const string CACHE_KEY = 'demo_accounts_list';

    public function __construct(private readonly SettingsService $settings) {}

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
     * What the public settings endpoint may show: nothing while the switch is off.
     *
     * @return list<Entry>
     */
    public function visibleEntries(): array
    {
        try {
            return $this->settings->enabled(PlatformSetting::DEMO_ACCOUNTS_VISIBLE) ? $this->withAdminUrls($this->entries()) : [];
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    /**
     * The panel address follows the host that answers, not the console's APP_URL.
     *
     * @param list<Entry> $entries
     * @return list<Entry>
     */
    private function withAdminUrls(array $entries): array
    {
        return array_map(
            fn (array $entry): array => $entry['sign_in'] === 'admin' ? [...$entry, 'admin_url' => route('admin.login')] : $entry,
            $entries,
        );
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
