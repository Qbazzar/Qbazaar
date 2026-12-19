@props([
    'name',
    'label' => null,
    'id' => null,
    'value' => null,
    'hint' => null,
    'required' => false,
    'mode' => 'date',
    'min' => null,
    'max' => null,
    // Setting toName turns this into a linked from/to range with one shared calendar.
    'toName' => null,
    'toLabel' => null,
    'toValue' => null,
    // Longest allowed from/to gap in days, so an over-long range is never pickable.
    'maxSpan' => null,
    // The app clock is UTC; the business day is Qatar's, so "today" comes from the server.
    'today' => null,
    'fieldClass' => null,
])

@php
    $fields = [['name' => $name, 'label' => $label, 'value' => $value]];
    if ($toName) {
        $mode = 'range';
        $fields[] = ['name' => $toName, 'label' => $toLabel, 'value' => $toValue];
    }
    $fieldClass ??= $toName ? 'w-48' : 'w-full';
    $today ??= now(\App\Services\Admin\Dashboard\DashboardPeriod::TIMEZONE)->toDateString();
    $locale = app()->getLocale();
    $display = function (?string $iso) use ($mode, $locale): string {
        if (! $iso || ! \Illuminate\Support\Carbon::canBeCreatedFromFormat(substr($iso, 0, 10), 'Y-m-d')) {
            return __('admin.datepicker.placeholder');
        }
        $date = \Illuminate\Support\Carbon::parse($iso)->locale($locale);
        $text = $date->translatedFormat($locale === 'ar' ? 'j F Y' : 'j M Y') . ($mode === 'datetime' ? '  ' . $date->format('H:i') : '');

        // Western digits, whichever locale data Carbon loaded.
        return strtr($text, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
    };
    $baseId = $id ?? str_replace(['[]', '[', ']'], ['', '-', ''], $name);
@endphp

@once
    @vite('resources/js/admin/date-picker.js')
@endonce

<div data-dp
     data-dp-mode="{{ $mode }}"
     data-dp-min="{{ $min }}"
     data-dp-max="{{ $max }}"
     data-dp-today="{{ $today }}"
     @if ($toName && $maxSpan) data-dp-max-span="{{ $maxSpan }}" @endif
     data-dp-lang="{{ app()->getLocale() }}"
     data-dp-t="{{ json_encode(__('admin.datepicker'), JSON_UNESCAPED_UNICODE) }}"
     {{ $attributes->class(['flex flex-wrap items-end gap-2' => $toName]) }}>
    @foreach ($fields as $i => $field)
        @php
            $fid = $i === 0 ? $baseId : $field['name'];
            $error = ($errors ?? null)?->first(str_replace(['[]', '[', ']'], ['', '.', ''], $field['name']));
            $describedBy = trim(($hint && $i === 0 ? "{$fid}-hint " : '') . ($error ? "{$fid}-error" : ''));
        @endphp
        <x-admin.field :for="$fid" :label="$field['label']" :hint="$i === 0 ? $hint : null" :error="$error" :required="$required" class="{{ $fieldClass }}">
            <input type="hidden" name="{{ $field['name'] }}" value="{{ $field['value'] }}" data-dp-input @required($required)>
            <button type="button" id="{{ $fid }}" data-dp-trigger
                    aria-haspopup="dialog" aria-expanded="false"
                    @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
                    @class([
                        'flex w-full min-w-0 items-center justify-between gap-2 rounded-xl border bg-cream-50 px-4 py-2.5 text-start text-sm text-ink-900 outline-hidden transition focus:border-coral-600 focus:ring-2 focus:ring-coral-600/25',
                        'border-red-600' => $error,
                        'border-ink-200' => ! $error,
                    ])>
                <span data-dp-text @class(['min-w-0 truncate tabular-nums', 'text-ink-500' => ! $field['value']])>{{ $display($field['value']) }}</span>
                <x-admin.icon name="calendar" class="size-4 shrink-0 text-ink-500" />
            </button>
            <p data-dp-err hidden class="mt-1 text-xs font-semibold text-red-700"></p>
        </x-admin.field>
    @endforeach
</div>
