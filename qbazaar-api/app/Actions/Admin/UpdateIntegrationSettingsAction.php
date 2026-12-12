<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\IntegrationGroup;
use App\Enums\IntegrationSetting;
use App\Models\User;
use App\Services\Admin\AdminAuditLogger;
use App\Services\Settings\IntegrationSettings;
use App\Services\Settings\WorkerRestarter;
use App\Support\Iban;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UpdateIntegrationSettingsAction
{
    public function __construct(
        private readonly IntegrationSettings $settings,
        private readonly WorkerRestarter $workers,
    ) {}

    /**
     * Secrets are write-only: an empty submit keeps the stored value and only
     * an explicit clear flag removes it. Audit entries carry the key, never a value.
     *
     * @param array<string, mixed> $values submitted integrations[...] input
     * @param array<string, mixed> $clear integrations_clear[...] flags
     * @param list<IntegrationGroup> $groups groups the actor may edit
     */
    public function execute(array $values, array $clear, array $groups, User $actor): void
    {
        $changed = [];

        DB::transaction(function () use ($values, $clear, $groups, $actor, &$changed): void {
            foreach ($groups as $group) {
                foreach (IntegrationSetting::forGroup($group) as $setting) {
                    $old = $this->settings->get($setting);
                    $outcome = $this->apply($setting, $values, $clear, $actor);

                    if ($outcome !== null) {
                        $changed[] = $setting;
                        $this->audit($setting, $outcome, $old, $values, $actor);
                    }
                }
            }
        });

        if (array_filter($changed, fn (IntegrationSetting $s): bool => ! in_array($s->definition()->group, [IntegrationGroup::CONTACT, IntegrationGroup::BANK], true)) !== []) {
            $this->workers->restart();
        }
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, mixed> $clear
     */
    private function apply(IntegrationSetting $setting, array $values, array $clear, User $actor): ?string
    {
        $definition = $setting->definition();
        $current = $this->settings->get($setting);

        if (! empty($clear[$setting->value])) {
            return $current !== null ? $this->remove($setting) : null;
        }

        if (! array_key_exists($setting->value, $values)) {
            return null;
        }

        $new = trim((string) $values[$setting->value]);

        if ($new === '') {
            return ! $definition->secret && $current !== null ? $this->remove($setting) : null;
        }

        if ($new === $current) {
            return null;
        }

        $this->settings->put($setting, $new, $actor);

        return 'set';
    }

    private function remove(IntegrationSetting $setting): string
    {
        $this->settings->forget($setting);

        return 'cleared';
    }

    /**
     * Credential audits carry the key only. The bank account sellers pay into
     * also records old and new values (masked), since a swap reroutes money.
     */
    /**
     * @param array<string, mixed> $values
     */
    private function audit(IntegrationSetting $setting, string $action, ?string $old, array $values, User $actor): void
    {
        if ($setting->definition()->group === IntegrationGroup::BANK) {
            // The cached rows are not refreshed until commit, so the new value comes from the input.
            $new = $action === 'set' ? trim((string) $values[$setting->value]) : null;
            $this->auditBankChange($setting, $old, $new, $actor);

            return;
        }

        activity('settings')
            ->causedBy($actor)
            ->event('updated')
            ->withProperties(['key' => $setting->value, 'action' => $action])
            ->log('Integration setting updated');
    }

    private function auditBankChange(IntegrationSetting $setting, ?string $old, ?string $new, User $actor): void
    {
        activity(AdminAuditLogger::LOG_NAME)
            ->causedBy($actor)
            ->event('admin.settings.bank_account')
            ->withProperties([
                'key' => $setting->value,
                'old' => $this->maskBankValue($setting, $old),
                'new' => $this->maskBankValue($setting, $new),
            ])
            ->log('admin.settings.bank_account');
    }

    private function maskBankValue(IntegrationSetting $setting, ?string $value): ?string
    {
        return match (true) {
            $value === null => null,
            $setting === IntegrationSetting::BANK_IBAN => Iban::mask(substr($value, 0, 2), Iban::lastFour($value)),
            $setting === IntegrationSetting::BANK_SWIFT => substr($value, 0, 4) . '••••',
            default => Str::limit($value, 60),
        };
    }
}
