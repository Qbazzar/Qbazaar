<?php

declare(strict_types=1);

namespace App\Http\Requests\Manage;

use App\Enums\IntegrationGroup;
use App\Enums\IntegrationSetting;
use App\Enums\PlatformSetting;
use App\Services\Settings\IntegrationSettings;
use App\Support\Iban;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdatePlatformSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.manage') ?? false;
    }

    /**
     * Fragment of the tab the admin was on, so a save lands back on it.
     */
    public function activeTabFragment(): string
    {
        $tab = $this->input('_tab');

        return is_string($tab) && preg_match('/^[a-z0-9_-]{1,32}$/', $tab) === 1 ? '#' . $tab : '';
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $rules = [];

        foreach (PlatformSetting::cases() as $setting) {
            // Input for a setting the actor may not edit is never validated, so never saved.
            if ($setting->editableBy($this->user())) {
                $rules[$setting->value] = $setting->definition()->rules();
            }
        }

        return [...$rules, ...$this->integrationRules()];
    }

    /**
     * Spaces in a pasted IBAN or SWIFT are not mistakes; store them in one form.
     */
    protected function prepareForValidation(): void
    {
        $integrations = $this->input('integrations');

        if (! is_array($integrations)) {
            return;
        }

        foreach (['bank_iban', 'bank_swift'] as $key) {
            if (isset($integrations[$key]) && is_string($integrations[$key])) {
                $integrations[$key] = Iban::normalize($integrations[$key]);
            }
        }

        $this->merge(['integrations' => $integrations]);
    }

    /**
     * Groups the actor may edit; input for any other group is never validated or saved.
     *
     * @return list<IntegrationGroup>
     */
    public function editableGroups(): array
    {
        return IntegrationGroup::visibleTo($this->user());
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function integrationRules(): array
    {
        $rules = ['integrations_clear' => ['sometimes', 'array'], 'integrations_clear.*' => ['boolean']];

        foreach ($this->editableGroups() as $group) {
            foreach (IntegrationSetting::forGroup($group) as $setting) {
                $rules["integrations.{$setting->value}"] = $setting->definition()->rules();
            }
        }

        return $rules;
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isEmpty()) {
                    $this->requireSmtpHost($validator);
                }
            },
        ];
    }

    /**
     * Picking the SMTP provider without a host would silently fall back to
     * whatever host the server's .env names, so it is refused here.
     */
    private function requireSmtpHost(Validator $validator): void
    {
        if (! in_array(IntegrationGroup::EMAIL, $this->editableGroups(), true)) {
            return;
        }

        $provider = $this->effectiveIntegration(IntegrationSetting::EMAIL_PROVIDER);
        $host = $this->effectiveIntegration(IntegrationSetting::EMAIL_SMTP_HOST);

        if ($provider === 'smtp' && $host === '') {
            $validator->errors()->add('integrations.' . IntegrationSetting::EMAIL_SMTP_HOST->value, (string) __('admin.integrations.smtp_host_required'));
        }
    }

    /** The submitted value when the form carries it, otherwise the stored one. */
    private function effectiveIntegration(IntegrationSetting $setting): string
    {
        $submitted = (array) $this->input('integrations', []);

        return array_key_exists($setting->value, $submitted)
            ? trim((string) $submitted[$setting->value])
            : (string) app(IntegrationSettings::class)->get($setting);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [];

        foreach (PlatformSetting::cases() as $setting) {
            $attributes[$setting->value] = (string) __("admin.settings.fields.{$setting->value}.label");
        }

        foreach (IntegrationSetting::cases() as $setting) {
            $attributes["integrations.{$setting->value}"] = (string) __("admin.integrations.fields.{$setting->value}.label");
        }

        return $attributes;
    }
}
