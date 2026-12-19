@php($definitions = \App\Enums\IntegrationSetting::forGroup($group))

<x-admin.card :title="__('admin.integrations.groups.' . $group->value)">
    <p class="mb-4 text-xs text-ink-500">{{ __('admin.integrations.note') }}</p>

    <div class="grid gap-x-6 gap-y-5 lg:grid-cols-2 2xl:grid-cols-3">
        @foreach ($definitions as $setting)
            @php($field = $setting->definition())
            @if ($field->visibleWhen === [])
                @include('admin.settings._integration-field', ['setting' => $setting, 'field' => $field])
            @else
                <div data-visible-when="{{ json_encode($field->visibleWhen) }}" @class(['self-end' => $field->kind === \App\Enums\IntegrationFieldKind::TOGGLE])>
                    @include('admin.settings._integration-field', ['setting' => $setting, 'field' => $field])
                </div>
            @endif
        @endforeach
    </div>

    @if ($group === \App\Enums\IntegrationGroup::PAYMENT)
        <div class="mt-6 border-t border-ink-200 pt-5">
            <h3 class="text-sm font-bold text-ink-700">{{ __('admin.integrations.payment_urls_title') }}</h3>
            <p class="mt-1 mb-3 text-xs text-ink-500">{{ __('admin.integrations.payment_urls_note') }}</p>
            <div class="grid gap-x-6 gap-y-4 lg:grid-cols-3">
                @foreach (['success' => config('qbazaar.web_url') . '/payment/success', 'cancel' => config('qbazaar.web_url') . '/payment/cancel', 'webhook' => rtrim((string) config('app.url'), '/') . '/api/v1/payments/webhook'] as $name => $url)
                    <x-admin.input :name="'payment_' . $name . '_url_display'" :label="__('admin.integrations.payment_' . $name . '_url')" :value="$url" readonly dir="ltr" />
                @endforeach
            </div>
        </div>
    @endif
</x-admin.card>

@if (in_array($group, [\App\Enums\IntegrationGroup::EMAIL, \App\Enums\IntegrationGroup::SMS, \App\Enums\IntegrationGroup::PUSH], true))
    @php($me = auth()->user())
    @php($pushDevices = $group === \App\Enums\IntegrationGroup::PUSH ? $me->deviceTokens()->withLiveSession()->count() : 0)
    <x-admin.card class="mt-4">
        <p class="mb-3 text-xs text-ink-500">{{ __('admin.integrations.save_first') }}</p>
        <div class="flex flex-wrap items-center gap-3">
            @if ($group === \App\Enums\IntegrationGroup::EMAIL)
                <div class="w-full sm:w-72">
                    <x-admin.input name="test_email" type="email" form="test-email-form" :label="__('admin.integrations.test_email_recipient')" :hint="__('admin.integrations.test_email_to', ['to' => $me->email])" :value="old('test_email')" :placeholder="$me->email" autocomplete="off" dir="ltr" />
                </div>
                <x-admin.button variant="secondary" form="test-email-form">{{ __('admin.integrations.test_email_button') }}</x-admin.button>
            @elseif ($group === \App\Enums\IntegrationGroup::SMS)
                <div class="w-full sm:w-64">
                    <x-admin.input name="test_phone" type="tel" form="test-sms-form" :label="__('admin.integrations.test_sms_number')" :hint="__('admin.integrations.test_sms_number_hint')" :value="old('test_phone')" placeholder="+974XXXXXXXX" autocomplete="off" dir="ltr" required />
                </div>
                <x-admin.button variant="secondary" form="test-sms-form">{{ __('admin.integrations.test_sms_button') }}</x-admin.button>
                <a href="{{ route('admin.settings.sms-log') }}" class="text-sm font-semibold text-coral-700 hover:underline">{{ __('admin.sms_log.open') }}</a>
            @else
                <x-admin.button variant="secondary" form="test-push-form" :disabled="$pushDevices === 0">{{ __('admin.integrations.test_push_button') }}</x-admin.button>
                <span class="text-sm text-ink-700">{{ $pushDevices > 0 ? __('admin.integrations.test_push_to', ['count' => $pushDevices]) : __('admin.integrations.test_push_no_devices') }}</span>
            @endif
        </div>
        @php($testError = $errors->first($group === \App\Enums\IntegrationGroup::EMAIL ? 'test_email' : ($group === \App\Enums\IntegrationGroup::SMS ? 'test_phone' : 'test_push')))
        @if ($group === \App\Enums\IntegrationGroup::SMS)
            <p class="mt-3 text-xs text-ink-500">{{ __('admin.integrations.sms_webhook_note') }}</p>
        @endif
        @if ($testError !== '')
            <p class="mt-2 text-xs font-semibold text-red-700">{{ $testError }}</p>
        @endif
    </x-admin.card>
@endif

@pushOnce('admin-scripts', 'integration-visibility')
    <script>
        (function () {
            var rows = document.querySelectorAll('[data-visible-when]');
            if (!rows.length) return;

            function valueOf(key) {
                var control = document.querySelector('[name="integrations[' + key + ']"]');
                return control ? control.value : null;
            }

            // Hiding is display only: the inputs stay in the form and submit as before.
            function refresh() {
                rows.forEach(function (row) {
                    var rule = JSON.parse(row.getAttribute('data-visible-when'));
                    row.hidden = !Object.keys(rule).every(function (key) {
                        return rule[key].indexOf(valueOf(key)) !== -1;
                    });
                });
            }

            document.addEventListener('change', function (event) {
                if (event.target.name && event.target.name.indexOf('integrations[') === 0) refresh();
            });
            refresh();
        })();
    </script>
@endpushOnce
