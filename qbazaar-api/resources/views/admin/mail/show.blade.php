@extends('admin.layout')

@section('title', __('admin.mailbox.nav'))
@section('heading', __('admin.mailbox.nav'))

@php($canReply = auth()->user()->can('inbox.reply'))

@section('content')
    <x-admin.page :title="$subject !== '' ? $subject : __('admin.mailbox.no_subject')"
                  :crumbs="[[__('admin.mailbox.nav'), route('admin.mail.index')], \Illuminate\Support\Str::limit($subject !== '' ? $subject : __('admin.mailbox.no_subject'), 48)]"
                  width="reading">
        @if ($failed)
            <x-admin.card>
                <x-admin.error-state :message="__('admin.mailbox.load_failed')" :retry-url="request()->fullUrl()" />
            </x-admin.card>
        @else
            <div class="space-y-4">
                @foreach ($messages as $entry)
                    @php($m = $entry['message'])
                    <x-admin.card>
                        <div class="mb-3 flex flex-wrap items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-bold text-ink-900" dir="auto">{{ $m->from }}</p>
                                <p class="truncate text-xs text-ink-500" dir="auto">{{ __('admin.mailbox.to') }}: {{ implode(', ', $m->to) }}</p>
                            </div>
                            <div class="flex items-center gap-2 text-xs text-ink-500">
                                <x-admin.badge>{{ $m->inbound ? __('admin.mailbox.inbound') : __('admin.mailbox.outbound') }}</x-admin.badge>
                                {{ $m->receivedAt?->format('Y-m-d H:i') }}
                            </div>
                        </div>

                        @if ($entry['srcdoc'] !== null)
                            @if ($entry['hasRemoteImages'])
                                <div class="mb-2 flex flex-wrap items-center gap-2 text-xs text-ink-700">
                                    {{ __('admin.mailbox.images_blocked') }}
                                    <x-admin.button :href="request()->fullUrlWithQuery(['images' => $m->id])" variant="secondary" size="sm">{{ __('admin.mailbox.show_images') }}</x-admin.button>
                                </div>
                            @endif
                            {{-- No allow-scripts and no allow-same-origin: the mail cannot run code or reach this page. --}}
                            <iframe sandbox="allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer" loading="lazy"
                                    title="{{ __('admin.mailbox.message_frame') }}" class="h-[28rem] w-full rounded-xl border border-ink-200 bg-white"
                                    srcdoc="{{ $entry['srcdoc'] }}"></iframe>
                        @else
                            <p class="whitespace-pre-line break-words text-sm leading-relaxed text-ink-900" dir="auto">{{ $m->text }}</p>
                        @endif

                        @if ($m->attachments !== [])
                            <ul class="mt-3 flex flex-wrap gap-2" aria-label="{{ __('admin.mailbox.attachments') }}">
                                @foreach ($m->attachments as $attachment)
                                    <li>
                                        <x-admin.button :href="route('admin.mail.attachment', [$thread, $m->id, $attachment->id])" variant="secondary" size="sm" icon="document">
                                            {{ $attachment->filename }}@if ($attachment->size) ({{ \Illuminate\Support\Number::fileSize($attachment->size) }})@endif
                                        </x-admin.button>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </x-admin.card>
                @endforeach
            </div>

            @if ($canReply && $replyTo)
                <x-admin.card :title="__('admin.mailbox.reply_title')" icon="chat" class="mt-4">
                    <form method="POST" action="{{ route('admin.mail.reply', $thread) }}" class="space-y-3">
                        @csrf
                        <input type="hidden" name="message_id" value="{{ $replyTo }}">
                        <input type="hidden" name="idempotency" value="{{ $idempotency }}">
                        <x-admin.textarea name="body" :label="__('admin.mailbox.reply_label')" label-hidden :value="old('body')" rows="6" required :placeholder="__('admin.mailbox.reply_placeholder')" />
                        <div class="flex justify-end">
                            <x-admin.button icon="chat">{{ __('admin.mailbox.send') }}</x-admin.button>
                        </div>
                    </form>
                </x-admin.card>
            @endif
        @endif
    </x-admin.page>
@endsection

@if (! empty($markReadUrl))
    @push('admin-scripts')
        <script nonce="{{ Vite::cspNonce() }}">
            fetch(@json($markReadUrl, JSON_UNESCAPED_SLASHES), {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            });
        </script>
    @endpush
@endif
