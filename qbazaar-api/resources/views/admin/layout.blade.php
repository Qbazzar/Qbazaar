<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'الإدارة') · QBazaar</title>
    <link rel="preload" href="{{ Vite::asset('resources/fonts/noto-kufi-arabic-variable.woff2') }}" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-cream-50 text-ink-900 antialiased">
    <a href="#main" class="sr-only z-50 rounded-lg bg-coral-600 px-4 py-2 text-sm font-bold text-white focus:not-sr-only focus:fixed focus:start-4 focus:top-4">تخطٍّ إلى المحتوى</a>

    <div class="flex min-h-screen">
        <div id="admin-nav-backdrop" data-nav-close class="fixed inset-0 z-30 hidden bg-black/40 md:hidden"></div>

        {{-- A slide-in drawer below md; a sticky full-height column from md up. --}}
        <aside id="admin-nav"
               class="fixed inset-y-0 start-0 z-40 flex w-64 shrink-0 flex-col border-e border-ink-200 bg-cream-100 transition-[translate,visibility] duration-200 max-md:invisible max-md:translate-x-full data-open:visible data-open:translate-x-0 md:sticky md:top-0 md:h-screen ltr:max-md:-translate-x-full">
            <div class="flex h-16 items-center justify-between gap-2 border-b border-ink-200 px-6">
                <div class="flex items-center gap-2">
                    <span class="text-xl font-extrabold text-coral">QBazaar</span>
                    <span class="text-sm font-semibold text-ink-500">الإدارة</span>
                </div>
                <button type="button" data-nav-close class="rounded-lg text-ink-500 hover:text-ink-900 md:hidden" aria-label="إغلاق القائمة">
                    <x-admin.icon name="x-circle" class="size-6" />
                </button>
            </div>
            <nav aria-label="القائمة الرئيسية" class="flex-1 space-y-4 overflow-y-auto p-4">
                @php($pendingReviewCount = auth()->user()->can(\App\Listeners\Ads\NotifyAdminsOfPendingAd::REVIEW_PERMISSION) ? app(\App\Services\Ads\PendingReviewCounter::class)->count() : 0)
                @php($pendingBusinessApplications = auth()->user()->can('companies.view') ? app(\App\Services\Business\BusinessApplicationQueue::class)->pendingCount() : 0)
                @php($mailbox = auth()->user()->can('inbox.view') ? app(\App\Services\Mailbox\MailboxService::class) : null)
                @php($mailboxOn = $mailbox?->isConfigured() ?? false)
                @php($mailboxUnread = $mailboxOn ? (int) $mailbox->unreadCount() : 0)
                @php($groups = [
                    'عام' => [
                        ['route' => 'admin.dashboard', 'label' => __('admin.navigation.home'), 'match' => 'admin.dashboard', 'icon' => 'home'],
                        ['route' => 'admin.inbox.index', 'label' => __('admin.inbox.nav'), 'match' => 'admin.inbox.*', 'icon' => 'bell'],
                    ],
                    'الإشراف' => [
                        ['route' => 'admin.ads.index', 'label' => 'الإعلانات', 'match' => 'admin.ads.*', 'icon' => 'tag', 'permission' => 'ads.view'],
                        ['route' => 'admin.moderation.queue', 'label' => __('admin.review_queue.nav'), 'match' => 'admin.moderation.*', 'icon' => 'clock', 'permission' => 'ads.approve', 'badge' => $pendingReviewCount, 'badge_label' => __('admin.ad_review.pending_badge')],
                        ['route' => 'admin.reports.index', 'label' => 'البلاغات', 'match' => 'admin.reports.*', 'icon' => 'flag', 'permission' => 'reports.view'],
                        ['route' => 'admin.moderation-rules.index', 'label' => 'قواعد الإشراف', 'match' => 'admin.moderation-rules.*', 'icon' => 'shield', 'permission' => 'moderation-rules.manage'],
                    ],
                    'المستخدمون' => [
                        ['route' => 'admin.users.index', 'label' => 'المستخدمون', 'match' => 'admin.users.*', 'icon' => 'users', 'permission' => 'users.view'],
                        ['route' => 'admin.roles.index', 'label' => 'الأدوار', 'match' => 'admin.roles.*', 'icon' => 'key', 'permission' => 'roles.manage'],
                        ['route' => 'admin.companies.index', 'label' => __('admin.companies.nav'), 'match' => 'admin.companies.*', 'icon' => 'shield', 'permission' => 'companies.view'],
                        ['route' => 'admin.business-applications.index', 'label' => __('admin.business_applications.nav'), 'match' => 'admin.business-applications.*', 'icon' => 'inbox', 'permission' => 'companies.view', 'badge' => $pendingBusinessApplications, 'badge_label' => __('admin.business_applications.pending_badge')],
                    ],
                    'المالية' => [
                        ['route' => 'admin.finance.revenue.index', 'label' => __('admin.revenue.nav'), 'match' => 'admin.finance.revenue.*', 'icon' => 'trend', 'permission' => 'finance.view'],
                        ['route' => 'admin.finance.orders.index', 'label' => __('admin.orders_admin.nav'), 'match' => 'admin.finance.orders.*', 'icon' => 'banknotes', 'permission' => 'finance.view'],
                        ['route' => 'admin.finance.settlements.index', 'label' => 'تسويات العمولة', 'match' => 'admin.finance.settlements.*', 'icon' => 'banknotes', 'permission' => 'finance.manage'],
                        ['route' => 'admin.finance.withdrawals.index', 'label' => 'طلبات السحب', 'match' => 'admin.finance.withdrawals.*', 'icon' => 'banknotes', 'permission' => 'finance.manage'],
                        ['route' => 'admin.finance.disputes.index', 'label' => 'نزاعات الطلبات', 'match' => 'admin.finance.disputes.*', 'icon' => 'flag', 'permission' => 'finance.manage'],
                        ['route' => 'admin.finance.promotions.index', 'label' => 'تحويلات الترويج', 'match' => 'admin.finance.promotions.*', 'icon' => 'banknotes', 'permission' => 'finance.manage'],
                    ],
                    'التواصل' => [
                        ['route' => 'admin.conversations.index', 'label' => 'المحادثات', 'match' => 'admin.conversations.*', 'icon' => 'chat', 'permission' => 'conversations.view'],
                        ['route' => 'admin.support.index', 'label' => 'الدعم الفني', 'match' => 'admin.support.*', 'icon' => 'lifebuoy', 'permission' => 'support.view'],
                        ...($mailboxOn ? [['route' => 'admin.mail.index', 'label' => __('admin.mailbox.nav'), 'match' => 'admin.mail.*', 'icon' => 'inbox', 'permission' => 'inbox.view', 'badge' => $mailboxUnread, 'badge_label' => __('admin.mailbox.unread_badge')]] : []),
                        ['route' => 'admin.offers.index', 'label' => 'العروض', 'match' => 'admin.offers.*', 'icon' => 'banknotes', 'permission' => 'offers.view'],
                        ['route' => 'admin.broadcasts.index', 'label' => __('admin.broadcasts.nav'), 'match' => 'admin.broadcasts.*', 'icon' => 'bell', 'permission' => 'notifications.broadcast'],
                    ],
                    'المحتوى' => [
                        ['route' => 'admin.categories.index', 'label' => 'التصنيفات', 'match' => 'admin.categories.*', 'icon' => 'folder', 'permission' => 'categories.manage'],
                        ['route' => 'admin.locations.index', 'label' => 'المواقع', 'match' => 'admin.locations.*', 'icon' => 'map-pin', 'permission' => 'locations.manage'],
                        ['route' => 'admin.home-sections.index', 'label' => __('admin.home_sections.nav'), 'match' => 'admin.home-sections.*', 'icon' => 'home', 'permission' => 'home-sections.manage'],
                        ['route' => 'admin.pages.index', 'label' => 'الصفحات', 'match' => 'admin.pages.*', 'icon' => 'document', 'permission' => 'pages.manage'],
                        ['route' => 'admin.help-categories.index', 'label' => 'أقسام المساعدة', 'match' => 'admin.help-categories.*', 'icon' => 'help', 'permission' => 'articles.manage'],
                        ['route' => 'admin.help-articles.index', 'label' => 'مقالات المساعدة', 'match' => 'admin.help-articles.*', 'icon' => 'document', 'permission' => 'articles.manage'],
                    ],
                    'المراقبة' => [
                        ['route' => 'admin.saved-searches.index', 'label' => 'عمليات البحث المحفوظة', 'match' => 'admin.saved-searches.*', 'icon' => 'bookmark', 'permission' => 'users.view'],
                        ['route' => 'admin.notifications.index', 'label' => 'الإشعارات', 'match' => 'admin.notifications.*', 'icon' => 'bell', 'permission' => 'users.view'],
                        ['route' => 'admin.activity.index', 'label' => 'سجل النشاط', 'match' => 'admin.activity.*', 'icon' => 'activity', 'permission' => 'activity.view'],
                    ],
                    __('admin.navigation_groups.system') => [
                        ['route' => 'admin.settings.edit', 'label' => __('admin.navigation.settings'), 'match' => 'admin.settings.*', 'icon' => 'adjustments', 'permission' => 'settings.manage'],
                    ],
                ])
                @foreach ($groups as $groupLabel => $items)
                    @php($items = array_filter($items, fn (array $item): bool => ! isset($item['permission']) || auth()->user()->can($item['permission'])))
                    @continue($items === [])
                    <div>
                        <p id="nav-group-{{ $loop->index }}" class="px-4 pb-1 text-[11px] font-bold uppercase tracking-wide text-ink-500">{{ $groupLabel }}</p>
                        <ul aria-labelledby="nav-group-{{ $loop->index }}">
                            @foreach ($items as $item)
                                @php($active = request()->routeIs($item['match']))
                                <li>
                                    <a href="{{ route($item['route']) }}" @if ($active) aria-current="page" @endif
                                       @class([
                                           'flex items-center gap-3 rounded-xl px-4 py-2 text-sm font-semibold transition',
                                           'bg-coral-soft text-coral-700' => $active,
                                           'text-ink-700 hover:bg-cream-200' => ! $active,
                                       ])>
                                        <x-admin.icon :name="$item['icon']" class="size-[18px] shrink-0 {{ $active ? 'text-coral-700' : 'text-ink-500' }}" />
                                        {{ $item['label'] }}
                                        @if (($item['badge'] ?? 0) > 0)
                                            <span class="ms-auto rounded-full bg-coral-600 px-2 py-0.5 text-[11px] font-bold text-white" title="{{ $item['badge_label'] }}">
                                                {{ $item['badge'] > 99 ? '99+' : $item['badge'] }}<span class="sr-only"> {{ $item['badge_label'] }}</span>
                                            </span>
                                        @endif
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </nav>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <header class="flex h-16 items-center justify-between gap-3 border-b border-ink-200 bg-cream-100 px-4 sm:px-6">
                <div class="flex min-w-0 items-center gap-3">
                    <button type="button" id="admin-nav-toggle" aria-controls="admin-nav" aria-expanded="false"
                            class="rounded-lg text-ink-500 hover:text-ink-900 md:hidden" aria-label="فتح القائمة">
                        <x-admin.icon name="menu" class="size-6" />
                    </button>
                    {{-- Pages built on <x-admin.page> own the h1; for them the bar names the section. --}}
                    @if (trim($__env->yieldPushContent('admin-page-shell')) !== '')
                        <p class="truncate text-sm font-bold text-ink-500">@yield('heading', '')</p>
                    @else
                        <h1 class="truncate text-base font-bold sm:text-lg">@yield('heading', '')</h1>
                    @endif
                </div>
                <div class="flex shrink-0 items-center gap-3">
                    @php($me = auth()->user())
                    @php($meName = $me?->full_name ?? $me?->email ?? '')
                    @if ($me)
                        <x-admin.staff-bell :unread="app(\App\Services\Admin\Inbox\StaffInbox::class)->unreadCount($me)"
                                            :href="route('admin.inbox.index')" :summary-url="route('admin.inbox.summary')"
                                            :poll-seconds="(int) config('qbazaar.admin.inbox_poll_seconds')" />
                    @endif
                    <a href="{{ route('admin.profile.edit') }}" class="flex items-center gap-2.5 rounded-lg px-1.5 py-1 transition hover:bg-cream-200" title="حسابي">
                        <span class="flex size-8 items-center justify-center rounded-full bg-coral-soft text-sm font-bold text-coral-700" aria-hidden="true">
                            {{ mb_strtoupper(mb_substr($meName, 0, 1)) ?: 'Q' }}
                        </span>
                        <span class="hidden text-sm font-semibold text-ink-700 sm:block">{{ $meName }}</span>
                        <span class="sr-only sm:hidden">حسابي</span>
                    </a>
                    <form method="POST" action="{{ route('admin.logout') }}">
                        @csrf
                        <button type="submit" aria-label="خروج" class="flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-semibold text-ink-500 transition hover:bg-cream-200 hover:text-ink-900">
                            <x-admin.icon name="logout" class="size-[18px]" />
                            <span class="hidden sm:block">خروج</span>
                        </button>
                    </form>
                </div>
            </header>

            @include('admin.partials.toast')

            <main id="main" tabindex="-1" class="flex-1 overflow-x-clip p-4 outline-hidden sm:p-6">
                @yield('content')
            </main>
        </div>
    </div>

    <x-admin.confirm-dialog />

    @stack('admin-detached-forms')

    <script nonce="{{ Vite::cspNonce() }}">
        // One submission per form: a second click while the first request is in flight is dropped.
        // GET filters, dialogs and forms that open a new tab (impersonation) are left alone, and so are
        // forms marked data-download: their response never replaces the page, so there is nothing to wait for.
        (function () {
            // A POST that answers with a file or a 204 leaves the page in place, so the guard lifts itself.
            var RELEASE_AFTER_MS = 8000;

            function release(form) {
                delete form.dataset.submitting;
                // form.elements also covers buttons that sit outside the form and point at it with form="...".
                Array.prototype.forEach.call(form.elements, function (button) {
                    if (button.getAttribute('aria-busy') !== 'true') return;
                    button.removeAttribute('aria-busy');
                    button.disabled = false;
                });
            }

            window.addEventListener('submit', function (event) {
                var form = event.target;
                if (event.defaultPrevented || !(form instanceof HTMLFormElement)) return;
                if (form.method !== 'post' || (form.target && form.target !== '_self')) return;
                if (form.hasAttribute('data-download')) return;
                if (form.dataset.submitting) { event.preventDefault(); return; }
                form.dataset.submitting = '1';
                setTimeout(function () { release(form); }, RELEASE_AFTER_MS);
                var submitter = event.submitter;
                if (!submitter) return;
                submitter.setAttribute('aria-busy', 'true');
                // Disabled buttons drop out of the posted data, so wait until the browser has collected it.
                setTimeout(function () { submitter.disabled = true; }, 0);
            });
            // A page restored from the back/forward cache must be usable again.
            window.addEventListener('pageshow', function (event) {
                if (!event.persisted) return;
                document.querySelectorAll('form[data-submitting]').forEach(release);
            });
        })();
    </script>

    @stack('admin-scripts')

    <script nonce="{{ Vite::cspNonce() }}">
        (function () {
            var drawer = document.getElementById('admin-nav');
            var backdrop = document.getElementById('admin-nav-backdrop');
            var toggle = document.getElementById('admin-nav-toggle');
            var desktop = window.matchMedia('(min-width: 48rem)');

            function setOpen(open) {
                drawer.toggleAttribute('data-open', open);
                backdrop.classList.toggle('hidden', !open);
                toggle.setAttribute('aria-expanded', String(open));
                document.body.classList.toggle('overflow-hidden', open);
                if (open) {
                    var firstLink = drawer.querySelector('nav a');
                    if (firstLink) firstLink.focus();
                } else if (!desktop.matches) {
                    toggle.focus();
                }
            }

            toggle.addEventListener('click', function () { setOpen(true); });
            document.querySelectorAll('[data-nav-close]').forEach(function (element) {
                element.addEventListener('click', function () { setOpen(false); });
            });
            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && drawer.hasAttribute('data-open')) setOpen(false);
            });
            desktop.addEventListener('change', function () {
                if (drawer.hasAttribute('data-open')) setOpen(false);
            });
        })();
    </script>
</body>
</html>
