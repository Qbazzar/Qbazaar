@extends('admin.layout')

@section('title', __('admin.mailbox.nav'))
@section('heading', __('admin.mailbox.nav'))

@section('content')
    @if (! $configured)
        <x-admin.card>
            <x-admin.empty-state icon="inbox" :message="__('admin.mailbox.not_configured')">
                @can('settings.manage')
                    <a href="{{ route('admin.settings.edit') }}" class="mt-3 inline-block text-sm font-semibold text-coral-700 hover:underline">{{ __('admin.mailbox.open_settings') }}</a>
                @endcan
            </x-admin.empty-state>
        </x-admin.card>
    @elseif ($failed)
        <x-admin.card>
            <x-admin.error-state :message="__('admin.mailbox.load_failed')" :retry-url="request()->fullUrl()" />
        </x-admin.card>
    @else
        <x-admin.page-toolbar>
            <nav class="flex flex-wrap gap-2" aria-label="{{ __('admin.mailbox.filter_label') }}">
                <x-admin.button :href="route('admin.mail.index', ['folder' => $folder])" :variant="$unreadOnly ? 'secondary' : 'primary'" size="sm">{{ __('admin.mailbox.filter_all') }}</x-admin.button>
                <x-admin.button :href="route('admin.mail.index', ['folder' => $folder, 'filter' => 'unread'])" :variant="$unreadOnly ? 'primary' : 'secondary'" size="sm">{{ __('admin.mailbox.filter_unread') }}</x-admin.button>
                <span class="mx-1 w-px self-stretch bg-ink-200" aria-hidden="true"></span>
                @foreach ($folders as $name)
                    <x-admin.button :href="route('admin.mail.index', array_filter(['folder' => $name, 'filter' => $unreadOnly ? 'unread' : null]))" :variant="$folder === $name ? 'primary' : 'secondary'" size="sm" :aria-current="$folder === $name ? 'page' : null">{{ __('admin.mailbox.folders.' . $name) }}</x-admin.button>
                @endforeach
            </nav>
        </x-admin.page-toolbar>

        <x-admin.table
            :caption="__('admin.mailbox.nav')"
            :columns="[__('admin.mailbox.columns.from'), __('admin.mailbox.columns.subject'), ['label' => __('admin.mailbox.columns.messages'), 'secondary' => true], ['label' => __('admin.mailbox.columns.date'), 'secondary' => true], ['label' => __('admin.mailbox.columns.actions'), 'srOnly' => true]]"
            :empty="$page->threads === []"
            empty-icon="inbox"
            :empty-message="__('admin.mailbox.empty')"
        >
            @foreach ($page->threads as $thread)
                <x-admin.table.row>
                    <x-admin.table.cell primary>
                        <span @class(['font-bold' => ! $thread->read])>{{ \Illuminate\Support\Str::limit($thread->from, 40) }}</span>
                        @if (! $thread->read)
                            <x-admin.badge>{{ __('admin.mailbox.unread') }}</x-admin.badge>
                        @endif
                    </x-admin.table.cell>
                    <x-admin.table.cell :label="__('admin.mailbox.columns.subject')">
                        <a href="{{ route('admin.mail.show', $thread->id) }}" @class(['hover:text-coral-700', 'font-bold' => ! $thread->read, 'font-semibold' => $thread->read])>{{ \Illuminate\Support\Str::limit($thread->subject !== '' ? $thread->subject : __('admin.mailbox.no_subject'), 70) }}</a>
                        @if ($thread->hasAttachment)
                            <x-admin.icon name="document" class="inline size-4 text-ink-500" />
                        @endif
                    </x-admin.table.cell>
                    <x-admin.table.cell :label="__('admin.mailbox.columns.messages')" secondary class="text-ink-500">{{ $thread->emailCount }}</x-admin.table.cell>
                    <x-admin.table.cell :label="__('admin.mailbox.columns.date')" secondary class="text-ink-500">{{ $thread->receivedAt?->format('Y-m-d H:i') ?? '—' }}</x-admin.table.cell>
                    <x-admin.table.actions>
                        <x-admin.icon-button :href="route('admin.mail.show', $thread->id)" icon="eye" :label="__('admin.mailbox.open')" />
                    </x-admin.table.actions>
                </x-admin.table.row>
            @endforeach
        </x-admin.table>

        @php($keep = array_filter(['folder' => $folder, 'filter' => $unreadOnly ? 'unread' : null]))
        <div class="mt-6 flex items-center justify-between gap-3">
            <div>
                @if (request()->query('after') && $page->firstId())
                    <x-admin.button :href="route('admin.mail.index', $keep + ['before' => $page->firstId()])" variant="secondary" size="sm">{{ __('admin.mailbox.newer') }}</x-admin.button>
                @endif
            </div>
            <div>
                @if ($page->hasMore && $page->lastId())
                    <x-admin.button :href="route('admin.mail.index', $keep + ['after' => $page->lastId()])" variant="secondary" size="sm">{{ __('admin.mailbox.older') }}</x-admin.button>
                @endif
            </div>
        </div>
    @endif
@endsection
