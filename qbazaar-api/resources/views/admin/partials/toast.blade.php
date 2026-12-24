@php
    // Flash messages only: validation errors are shown inline next to their fields.
    $toasts = [];
    if (session('status')) {
        $toasts[] = ['type' => 'success', 'message' => session('status')];
    }
    if (session('error')) {
        $toasts[] = ['type' => 'error', 'message' => session('error')];
    }
    $styles = [
        'success' => ['ring' => 'ring-emerald-200', 'bar' => 'bg-emerald-500', 'icon' => 'text-emerald-700', 'glyph' => 'check', 'role' => 'status'],
        'error' => ['ring' => 'ring-red-200', 'bar' => 'bg-red-500', 'icon' => 'text-red-700', 'glyph' => 'x-circle', 'role' => 'alert'],
    ];
@endphp

@if ($toasts !== [])
    <div class="pointer-events-none fixed inset-x-0 top-4 z-50 flex flex-col items-center gap-2 px-4">
        @foreach ($toasts as $toast)
            @php($style = $styles[$toast['type']])
            <div
                data-toast
                class="qb-toast pointer-events-auto flex w-full max-w-md items-start gap-3 overflow-hidden rounded-2xl bg-white p-4 shadow-lg ring-1 {{ $style['ring'] }}"
                role="{{ $style['role'] }}"
            >
                <span class="mt-0.5 shrink-0 {{ $style['icon'] }}">
                    <x-admin.icon :name="$style['glyph']" class="size-5" />
                </span>
                <p class="flex-1 text-sm font-semibold leading-relaxed text-ink-900">{{ $toast['message'] }}</p>
                <button type="button" class="shrink-0 rounded-lg text-ink-500 transition hover:text-ink-900" aria-label="إغلاق التنبيه">
                    <x-admin.icon name="x-circle" class="size-5" />
                </button>
                <span class="qb-toast__bar absolute bottom-0 start-0 h-0.5 {{ $style['bar'] }}"></span>
            </div>
        @endforeach
    </div>

    <style>
        .qb-toast { position: relative; animation: qb-toast-in .28s cubic-bezier(.16,1,.3,1) both; }
        .qb-toast__bar { animation: qb-toast-bar 5s linear forwards; }
        @keyframes qb-toast-in { from { opacity: 0; transform: translateY(-12px); } to { opacity: 1; transform: translateY(0); } }
        @keyframes qb-toast-bar { from { width: 100%; } to { width: 0%; } }
        @media (prefers-reduced-motion: reduce) {
            .qb-toast, .qb-toast__bar { animation: none; }
        }
    </style>
    <script nonce="{{ Vite::cspNonce() }}">
        // Auto-dismiss each toast after its progress bar completes (5s). No deps.
        document.querySelectorAll('[data-toast]').forEach(function (el) {
            el.querySelector('button').addEventListener('click', function () { el.remove(); });
            setTimeout(function () {
                el.style.transition = 'opacity .3s, transform .3s';
                el.style.opacity = '0';
                el.style.transform = 'translateY(-12px)';
                setTimeout(function () { el.remove(); }, 300);
            }, 5000);
        });
    </script>
@endif
