@extends('admin.layout')

@section('title', __('admin.sms_log.title'))
@section('heading', __('admin.sms_log.title'))

@section('content')
    <x-admin.page-toolbar :description="__('admin.sms_log.note')">
        <form method="GET" class="flex flex-wrap items-center gap-3">
            <label for="filter-status" class="sr-only">{{ __('admin.sms_log.columns.status') }}</label>
            <select id="filter-status" name="status" class="rounded-xl border border-ink-200 bg-cream-100 px-4 py-2.5 text-sm text-ink-900 outline-hidden transition focus:border-coral-600 focus:ring-2 focus:ring-coral-600/25">
                <option value="">{{ __('admin.sms_log.all_statuses') }}</option>
                @foreach (\App\Enums\SmsStatus::cases() as $case)
                    <option value="{{ $case->value }}" @selected($status === $case)>{{ __('admin.sms_log.status.' . $case->value) }}</option>
                @endforeach
            </select>
            <x-admin.button variant="secondary" type="submit">{{ __('admin.sms_log.filter') }}</x-admin.button>
            <a href="{{ route('admin.settings.edit') }}#sms" class="text-sm font-semibold text-coral-700 hover:underline">{{ __('admin.sms_log.back') }}</a>
        </form>
    </x-admin.page-toolbar>

    <x-admin.table
        :caption="__('admin.sms_log.title')"
        :columns="[__('admin.sms_log.columns.created'), __('admin.sms_log.columns.provider'), __('admin.sms_log.columns.purpose'), __('admin.sms_log.columns.recipient'), __('admin.sms_log.columns.status'), ['label' => __('admin.sms_log.columns.error'), 'secondary' => true], ['label' => __('admin.sms_log.columns.delivered'), 'secondary' => true]]"
        :empty="$messages->isEmpty()"
        empty-icon="activity"
        :empty-message="__('admin.sms_log.empty')"
    >
        @foreach ($messages as $message)
            <x-admin.table.row>
                <x-admin.table.cell primary class="text-ink-700">{{ $message->created_at?->format('Y-m-d H:i:s') }}</x-admin.table.cell>
                <x-admin.table.cell :label="__('admin.sms_log.columns.provider')">{{ $message->provider->value }}</x-admin.table.cell>
                <x-admin.table.cell :label="__('admin.sms_log.columns.purpose')">{{ __('admin.sms_log.purpose.' . $message->purpose->value) }}</x-admin.table.cell>
                <x-admin.table.cell :label="__('admin.sms_log.columns.recipient')" class="font-mono text-xs"><span dir="ltr">{{ $message->recipient_masked }}</span></x-admin.table.cell>
                <x-admin.table.cell :label="__('admin.sms_log.columns.status')">
                    <x-admin.badge :tone="match ($message->status) { \App\Enums\SmsStatus::DELIVERED => 'success', \App\Enums\SmsStatus::FAILED => 'danger', \App\Enums\SmsStatus::SENT => 'info', default => 'neutral' }">{{ __('admin.sms_log.status.' . $message->status->value) }}</x-admin.badge>
                </x-admin.table.cell>
                <x-admin.table.cell :label="__('admin.sms_log.columns.error')" secondary class="text-xs text-ink-500"><span dir="ltr">{{ $message->error_code ?? '—' }}</span></x-admin.table.cell>
                <x-admin.table.cell :label="__('admin.sms_log.columns.delivered')" secondary class="text-ink-500">{{ $message->delivered_at?->format('Y-m-d H:i:s') ?? '—' }}</x-admin.table.cell>
            </x-admin.table.row>
        @endforeach
    </x-admin.table>

    <x-admin.pagination :paginator="$messages" />
@endsection
