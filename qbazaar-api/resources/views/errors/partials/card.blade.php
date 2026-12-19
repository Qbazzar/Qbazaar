<section class="card">
    <span class="icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
            @switch($page['icon'])
                @case('lock')<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>@break
                @case('search')<circle cx="11" cy="11" r="6"/><path d="m20 20-4.2-4.2"/>@break
                @case('ban')<circle cx="12" cy="12" r="8"/><path d="m6.5 6.5 11 11"/>@break
                @case('clock')<circle cx="12" cy="12" r="8"/><path d="M12 8v4l3 2"/>@break
                @case('wrench')<path d="M14.5 6.5a4 4 0 0 0-5 5L4 17l3 3 5.5-5.5a4 4 0 0 0 5-5l-2.5 2.5-2.5-.5-.5-2.5z"/>@break
                @default<path d="M12 4 3 19h18z"/><path d="M12 10v4M12 17h.01"/>
            @endswitch
        </svg>
    </span>
    <p class="code"><span class="sr-only" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">{{ $page['codeLabel'] }}</span><bdi>{{ $page['code'] }}</bdi></p>
    <h1>{{ $page['title'] }}</h1>
    <p class="message">{{ $page['message'] }}</p>
    @if ($page['hint'])
        <p class="hint">{{ $page['hint'] }}</p>
    @endif
    @if ($page['actions'] !== [])
        <div class="actions">
            @foreach ($page['actions'] as $action)
                <a href="{{ $action['href'] }}" class="btn{{ $action['primary'] ? ' primary' : '' }}">{{ $action['label'] }}</a>
            @endforeach
        </div>
    @endif
</section>
