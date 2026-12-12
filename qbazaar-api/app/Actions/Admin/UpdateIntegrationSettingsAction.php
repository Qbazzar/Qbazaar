<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\IntegrationGroup;
use App\Enums\IntegrationSetting;
use App\Models\User;
use App\Services\Admin\AdminAuditLogger;
use App\Services\Settings\BankAccountChangeAlert;
use App\Services\Settings\IntegrationSettings;
use App\Services\Settings\WorkerRestarter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class UpdateIntegrationSettingsAction
{
    /** Changes that redirect seller payments and so alert the other super admins. */
    private const array ALERTING = [IntegrationSetting::BANK_IBAN, IntegrationSetting::BANK_BENEFICIARY];

    public function __construct(
        private readonly IntegrationSettings $settings,
        private readonly WorkerRestarter $workers,
        private readonly BankAccountChangeAlert $alert,
    ) {}

    /**
     * Secrets are write-only: an empty submit keeps the stored value and only
     * an explicit clear flag removes it. Credential audit entries carry the key,
     * never a value. The bank account group is the exception: it is shown to
     * every seller, so its audit entries hold the full old and new values.
     *
     * @param array<string, mixed> $values submitted integrations[...] input
     * @param array<string, mixed> $clear integrations_clear[...] flags
     * @param list<IntegrationGroup> $groups groups the actor may edit
     */
    public function execute(array $values, array $clear, array $groups, User $actor): void
    {
        $changed = [];
        $alerts = [];

        DB::transaction(function () use ($values, $clear, $groups, $actor, &$changed, &$alerts): void {
            foreach ($groups as $group) {
                foreach (IntegrationSetting::forGroup($group) as $setting) {
                    $old = $this->settings->get($setting);
                    $outcome = $this->apply($setting, $values, $clear, $actor);

                    if ($outcome !== null) {
                        $changed[] = $setting;
                        // apply() answers 'set' only for a key present in $values, so the lookup is safe.
                        $new = $outcome === 'set' ? trim((string) $values[$setting->value]) : null;
                        $this->audit($setting, $outcome, $old, $new, $actor);

                        if (in_array($setting, self::ALERTING, true)) {
                            $alerts[$setting->value] = ['old' => $old, 'new' => $new];
                        }
                    }
                }
            }
        });

        if ($alerts !== []) {
            $this->alertOtherAdmins($alerts, $actor);
        }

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
     * @param array<string, array{old: ?string, new: ?string}> $alerts
     */
    private function alertOtherAdmins(array $alerts, User $actor): void
    {
        // An unchanged half of the pair is shown as itself, so the mail reads from/to for both.
        $pair = fn (IntegrationSetting $setting): array => $alerts[$setting->value]
            ?? ['old' => $this->settings->get($setting), 'new' => $this->settings->get($setting)];

        DB::afterCommit(function () use ($actor, $pair): void {
            // The change is already saved; a queue outage must not turn it into a 500 or skip the worker restart.
            try {
                $this->alert->send($actor, $pair(IntegrationSetting::BANK_IBAN), $pair(IntegrationSetting::BANK_BENEFICIARY));
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    /**
     * $new is null when the value was cleared. It comes from the input because
     * the cached rows are not refreshed until the transaction commits.
     */
    private function audit(IntegrationSetting $setting, string $action, ?string $old, ?string $new, User $actor): void
    {
        if ($setting->definition()->group === IntegrationGroup::BANK) {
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
                'old' => $this->auditValue($setting, $old),
                'new' => $this->auditValue($setting, $new),
            ])
            ->log('admin.settings.bank_account');
    }

    // Only the free-text notes are cut; the IBAN, SWIFT, bank and beneficiary stay whole so a look-alike swap shows.
    private function auditValue(IntegrationSetting $setting, ?string $value): ?string
    {
        $isNote = in_array($setting, [IntegrationSetting::BANK_NOTE_AR, IntegrationSetting::BANK_NOTE_EN], true);

        return $value !== null && $isNote ? Str::limit($value, 60) : $value;
    }
}
