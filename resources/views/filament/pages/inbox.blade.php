<x-filament-panels::page>
    @php
        $threads = $this->threads;
        $thread = $this->thread;
        $counters = $this->counters;
        $filters = [
            'all' => 'Hammasi',
            'unread' => 'O\'qilmagan',
            'telegram' => 'Telegram',
            'app' => 'Ilova',
        ];
    @endphp

    <style>
        .ibx { --ibx-bg:#fff; --ibx-soft:#f8fafc; --ibx-line:#e5e7eb; --ibx-text:#0f172a; --ibx-muted:#64748b; --ibx-accent:#f59e0b; --ibx-accent-strong:#d97706; --ibx-accent-soft:#fef3c7; --ibx-in:#fff; --ibx-chat-bg:#f1f5f9; --ibx-tg:#229ed9; --ibx-app:#8b5cf6;
            display:grid; grid-template-columns: 340px minmax(0,1fr) 300px; height: calc(100vh - 7.5rem); min-height: 540px;
            border:1px solid var(--ibx-line); border-radius: 16px; overflow:hidden; background:var(--ibx-bg); color:var(--ibx-text); font-size:14px; }
        .dark .ibx { --ibx-bg:#111827; --ibx-soft:#1f2937; --ibx-line:#374151; --ibx-text:#f3f4f6; --ibx-muted:#9ca3af; --ibx-accent-soft:rgba(245,158,11,.15); --ibx-in:#1f2937; --ibx-chat-bg:#0b1220; }
        .ibx * { box-sizing:border-box; }
        .ibx button { cursor:pointer; font:inherit; color:inherit; background:none; border:0; }
        .ibx-col { display:flex; flex-direction:column; min-height:0; min-width:0; }
        .ibx-list { border-right:1px solid var(--ibx-line); background:var(--ibx-soft); }
        .ibx-list-head { padding:14px 14px 10px; border-bottom:1px solid var(--ibx-line); display:flex; flex-direction:column; gap:10px; }
        .ibx-row { display:flex; align-items:center; gap:8px; }
        .ibx-title { font-size:17px; font-weight:700; flex:1; }
        .ibx-icon-btn { width:34px; height:34px; border-radius:10px; display:inline-flex; align-items:center; justify-content:center; color:var(--ibx-muted) !important; }
        .ibx-icon-btn:hover { background:var(--ibx-line); color:var(--ibx-text) !important; }
        .ibx-search { position:relative; }
        .ibx-search input, .ibx-input { width:100%; border:1px solid var(--ibx-line); background:var(--ibx-bg); color:var(--ibx-text); border-radius:10px; padding:9px 12px 9px 36px; font-size:14px; outline:none; }
        .ibx-input { padding-left:12px; }
        .ibx-search input:focus, .ibx-input:focus { border-color:var(--ibx-accent); box-shadow:0 0 0 3px var(--ibx-accent-soft); }
        .ibx-search svg { position:absolute; left:11px; top:50%; transform:translateY(-50%); color:var(--ibx-muted); }
        .ibx-tabs { display:flex; gap:4px; flex-wrap:wrap; }
        .ibx-tab { padding:5px 10px; border-radius:999px; font-size:12.5px; font-weight:600; color:var(--ibx-muted) !important; display:inline-flex; gap:6px; align-items:center; }
        .ibx-tab:hover { background:var(--ibx-line); }
        .ibx-tab.on { background:var(--ibx-accent); color:#fff !important; }
        .ibx-tab .n { background:#ef4444; color:#fff; border-radius:999px; padding:0 6px; font-size:11px; line-height:17px; }
        .ibx-scroll { flex:1; overflow-y:auto; min-height:0; }
        .ibx-item { width:100%; display:flex; gap:11px; padding:10px 14px; text-align:left; border-bottom:1px solid transparent; align-items:center; }
        .ibx-item:hover { background:var(--ibx-line); }
        .ibx-item.on { background:var(--ibx-accent-soft); box-shadow: inset 3px 0 0 var(--ibx-accent); }
        .ibx-av { position:relative; width:44px; height:44px; flex-shrink:0; border-radius:999px; display:flex; align-items:center; justify-content:center; font-weight:700; color:#fff; font-size:16px; overflow:visible; }
        .ibx-av img { width:100%; height:100%; object-fit:cover; border-radius:999px; }
        .ibx-av .src { position:absolute; right:-2px; bottom:-2px; width:18px; height:18px; border-radius:999px; border:2px solid var(--ibx-soft); display:flex; align-items:center; justify-content:center; }
        .ibx-av .src.telegram { background:var(--ibx-tg); } .ibx-av .src.app { background:var(--ibx-app); }
        .ibx-av-sm { width:38px; height:38px; font-size:14px; }
        .ibx-meta { flex:1; min-width:0; }
        .ibx-name { font-weight:600; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; flex:1; }
        .ibx-time { font-size:11.5px; color:var(--ibx-muted); flex-shrink:0; }
        .ibx-prev { font-size:13px; color:var(--ibx-muted); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; flex:1; }
        .ibx-item.unread .ibx-name, .ibx-item.unread .ibx-prev { font-weight:700; color:var(--ibx-text); }
        .ibx-badge { background:#ef4444; color:#fff; font-size:11px; font-weight:700; min-width:20px; height:20px; border-radius:999px; display:inline-flex; align-items:center; justify-content:center; padding:0 6px; flex-shrink:0; }
        .ibx-chip { font-size:10.5px; font-weight:700; padding:1px 7px; border-radius:999px; background:var(--ibx-line); color:var(--ibx-muted); flex-shrink:0; text-transform:uppercase; letter-spacing:.02em; }
        .ibx-chip.red { background:#fee2e2; color:#b91c1c; }
        .ibx-empty { padding:40px 20px; text-align:center; color:var(--ibx-muted); }
        .ibx-chat { background:var(--ibx-chat-bg); }
        .ibx-chat-head { display:flex; align-items:center; gap:12px; padding:10px 16px; background:var(--ibx-bg); border-bottom:1px solid var(--ibx-line); }
        .ibx-chat-head .ibx-name { font-size:15px; }
        .ibx-sub { font-size:12.5px; color:var(--ibx-muted); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .ibx-msgs { flex:1; overflow-y:auto; padding:18px 22px; display:flex; flex-direction:column; gap:4px; min-height:0; }
        .ibx-day { align-self:center; font-size:12px; font-weight:600; color:var(--ibx-muted); background:var(--ibx-bg); border:1px solid var(--ibx-line); padding:3px 12px; border-radius:999px; margin:12px 0 8px; }
        .ibx-msg { max-width:min(70%, 560px); padding:8px 12px 6px; border-radius:16px; box-shadow:0 1px 1px rgba(0,0,0,.06); word-wrap:break-word; overflow-wrap:anywhere; }
        .ibx-msg.in { align-self:flex-start; background:var(--ibx-in); border-bottom-left-radius:5px; }
        .ibx-msg.out { align-self:flex-end; background:var(--ibx-accent); color:#fff; border-bottom-right-radius:5px; }
        .ibx-msg .body { white-space:pre-wrap; line-height:1.45; font-size:14.5px; }
        .ibx-msg .foot { display:flex; gap:6px; justify-content:flex-end; align-items:center; font-size:11px; opacity:.75; margin-top:3px; }
        .ibx-msg img.media { display:block; max-width:100%; max-height:320px; border-radius:10px; margin:2px 0 6px; }
        .ibx-msg video.media { display:block; max-width:100%; max-height:320px; border-radius:10px; margin:2px 0 6px; }
        .ibx-msg audio { display:block; width:260px; max-width:100%; height:38px; margin:2px 0 4px; }
        .ibx-file { display:flex; gap:8px; align-items:center; padding:8px 10px; border-radius:10px; background:rgba(0,0,0,.06); margin-bottom:4px; text-decoration:none; color:inherit; }
        .ibx-msg.out .ibx-file { background:rgba(255,255,255,.2); }
        .ibx-msg .lbl { font-size:12.5px; font-weight:600; opacity:.85; margin-bottom:2px; }
        .ibx-older { align-self:center; font-size:12.5px; font-weight:600; color:var(--ibx-accent-strong) !important; padding:6px 12px; border-radius:999px; background:var(--ibx-bg); border:1px solid var(--ibx-line) !important; margin-bottom:8px; }
        .ibx-compose { background:var(--ibx-bg); border-top:1px solid var(--ibx-line); padding:10px 14px 12px; }
        .ibx-quick { display:flex; gap:6px; overflow-x:auto; padding-bottom:8px; scrollbar-width:thin; }
        .ibx-quick button { flex-shrink:0; font-size:12.5px; padding:5px 11px; border-radius:999px; border:1px solid var(--ibx-line) !important; color:var(--ibx-muted) !important; white-space:nowrap; max-width:260px; overflow:hidden; text-overflow:ellipsis; }
        .ibx-quick button:hover { border-color:var(--ibx-accent) !important; color:var(--ibx-accent-strong) !important; }
        .ibx-compose-row { display:flex; gap:8px; align-items:flex-end; }
        .ibx-compose textarea { flex:1; resize:none; border:1px solid var(--ibx-line); background:var(--ibx-soft); color:var(--ibx-text); border-radius:14px; padding:10px 14px; font-size:14.5px; line-height:1.45; max-height:180px; min-height:44px; outline:none; }
        .ibx-compose textarea:focus { border-color:var(--ibx-accent); box-shadow:0 0 0 3px var(--ibx-accent-soft); }
        .ibx-send { width:44px; height:44px; border-radius:14px; background:var(--ibx-accent) !important; color:#fff !important; display:inline-flex; align-items:center; justify-content:center; flex-shrink:0; }
        .ibx-send:hover { background:var(--ibx-accent-strong) !important; }
        .ibx-send:disabled { opacity:.5; }
        .ibx-attach-preview { display:flex; align-items:center; gap:10px; margin-bottom:8px; padding:6px; border:1px dashed var(--ibx-line); border-radius:12px; }
        .ibx-attach-preview img { width:56px; height:56px; object-fit:cover; border-radius:8px; }
        .ibx-hint { font-size:11.5px; color:var(--ibx-muted); margin-top:6px; }
        .ibx-info { border-left:1px solid var(--ibx-line); background:var(--ibx-bg); padding:22px 18px; gap:16px; overflow-y:auto; }
        .ibx-info-card { text-align:center; display:flex; flex-direction:column; align-items:center; gap:6px; }
        .ibx-info-card .ibx-av { width:76px; height:76px; font-size:28px; }
        .ibx-dl { display:grid; grid-template-columns: auto 1fr; gap:8px 12px; font-size:13px; }
        .ibx-dl dt { color:var(--ibx-muted); }
        .ibx-dl dd { margin:0; text-align:right; font-weight:600; word-break:break-all; }
        .ibx-actions { display:flex; flex-direction:column; gap:8px; }
        .ibx-btn { width:100%; display:flex; gap:8px; align-items:center; justify-content:center; padding:9px 12px; border-radius:10px; border:1px solid var(--ibx-line) !important; font-weight:600; font-size:13px; text-decoration:none; color:var(--ibx-text) !important; }
        .ibx-btn:hover { background:var(--ibx-soft) !important; }
        .ibx-btn.danger { color:#dc2626 !important; }
        .ibx-section-title { font-size:11.5px; font-weight:700; text-transform:uppercase; letter-spacing:.05em; color:var(--ibx-muted); }
        .ibx-placeholder { flex:1; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:10px; color:var(--ibx-muted); text-align:center; padding:30px; }
        .ibx-placeholder .circle { width:84px; height:84px; border-radius:999px; background:var(--ibx-bg); display:flex; align-items:center; justify-content:center; border:1px solid var(--ibx-line); }
        .ibx-back { display:none; }
        @media (max-width: 1279px) { .ibx { grid-template-columns: 320px minmax(0,1fr); } .ibx-info { display:none; } }
        @media (max-width: 767px) {
            .ibx { grid-template-columns: 1fr; height: calc(100vh - 6rem); }
            .ibx.has-active .ibx-list { display:none; }
            .ibx:not(.has-active) .ibx-chat { display:none; }
            .ibx-back { display:inline-flex; }
            .ibx-msg { max-width:85%; }
        }
    </style>

    @php
        $palette = ['#f59e0b', '#10b981', '#3b82f6', '#8b5cf6', '#ef4444', '#ec4899', '#14b8a6', '#6366f1'];
        $colorFor = fn ($name) => $palette[abs(crc32((string) $name)) % count($palette)];
        $initial = fn ($name) => mb_strtoupper(mb_substr(trim(ltrim((string) $name, '@')) ?: '?', 0, 1));
        $timeLabel = function ($at) {
            if (! $at) return '';
            $at = $at->timezone(config('app.timezone'));
            if ($at->isToday()) return $at->format('H:i');
            if ($at->isYesterday()) return 'Kecha';
            if ($at->gt(now()->subDays(6))) return ['Yak','Du','Se','Chor','Pay','Ju','Sha'][$at->dayOfWeek];
            return $at->format('d.m.y');
        };
    @endphp

    <div class="ibx {{ $thread ? 'has-active' : '' }}" wire:poll.4s="refreshInbox">
        {{-- ============ SUHBATLAR RO'YXATI ============ --}}
        <aside class="ibx-col ibx-list">
            <div class="ibx-list-head">
                <div class="ibx-row">
                    <div class="ibx-title">Xabarlar</div>
                    <button type="button" class="ibx-icon-btn" title="Ilova foydalanuvchisiga yozish" x-on:click="$dispatch('open-modal', { id: 'inbox-new-chat' })">
                        <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z"/></svg>
                    </button>
                </div>
                <div class="ibx-search">
                    <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M21 21l-5.2-5.2M10.5 18a7.5 7.5 0 100-15 7.5 7.5 0 000 15z"/></svg>
                    <input type="search" wire:model.live.debounce.350ms="search" placeholder="Ism, telefon, @username..." />
                </div>
                <div class="ibx-tabs">
                    @foreach($filters as $key => $label)
                        @php $n = match($key) { 'unread', 'all' => $counters['telegram'] + $counters['app'], 'telegram' => $counters['telegram'], 'app' => $counters['app'] }; @endphp
                        <button type="button" wire:click="$set('filter', '{{ $key }}')" class="ibx-tab {{ $filter === $key ? 'on' : '' }}">
                            {{ $label }}
                            @if($n > 0 && $key !== 'all')<span class="n">{{ $n > 99 ? '99+' : $n }}</span>@endif
                        </button>
                    @endforeach
                </div>
            </div>

            <div class="ibx-scroll">
                @forelse($threads as $t)
                    <button type="button" wire:key="t-{{ $t['key'] }}" wire:click="openThread('{{ $t['key'] }}')"
                            class="ibx-item {{ $active === $t['key'] ? 'on' : '' }} {{ $t['unread'] > 0 ? 'unread' : '' }}">
                        <div class="ibx-av" style="background: {{ $colorFor($t['name']) }}">
                            @if($t['avatar'])<img src="{{ $t['avatar'] }}" alt="" loading="lazy" />@else{{ $initial($t['name']) }}@endif
                            <span class="src {{ $t['source'] }}" title="{{ $t['source'] === 'telegram' ? 'Telegram' : 'Ilova' }}">
                                @if($t['source'] === 'telegram')
                                    <svg width="9" height="9" viewBox="0 0 24 24" fill="#fff"><path d="M9.04 15.6l-.38 5.3c.54 0 .78-.23 1.06-.51l2.55-2.44 5.28 3.87c.97.53 1.66.25 1.92-.9l3.48-16.3c.31-1.44-.52-2-1.47-1.65L1.2 10.9c-1.4.55-1.38 1.33-.24 1.68l5.24 1.63L18.4 6.5c.57-.38 1.1-.17.67.21"/></svg>
                                @else
                                    <svg width="9" height="9" viewBox="0 0 24 24" fill="#fff"><path d="M7 2h10a2 2 0 012 2v16a2 2 0 01-2 2H7a2 2 0 01-2-2V4a2 2 0 012-2zm5 17a1 1 0 100 2 1 1 0 000-2z"/></svg>
                                @endif
                            </span>
                        </div>
                        <div class="ibx-meta">
                            <div class="ibx-row">
                                <span class="ibx-name">{{ $t['name'] }}</span>
                                <span class="ibx-time">{{ $timeLabel($t['at']) }}</span>
                            </div>
                            <div class="ibx-row" style="margin-top:2px">
                                <span class="ibx-prev">{{ $t['preview'] ?? '—' }}</span>
                                @if($t['blocked'])<span class="ibx-chip red">blok</span>
                                @elseif($t['closed'])<span class="ibx-chip">yopiq</span>@endif
                                @if($t['unread'] > 0)<span class="ibx-badge">{{ $t['unread'] > 99 ? '99+' : $t['unread'] }}</span>@endif
                            </div>
                        </div>
                    </button>
                @empty
                    <div class="ibx-empty">
                        <svg width="40" height="40" style="margin:0 auto 10px; opacity:.5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 13.5h3.86a2.25 2.25 0 012.012 1.244l.256.512a2.25 2.25 0 002.013 1.244h3.218a2.25 2.25 0 002.013-1.244l.256-.512a2.25 2.25 0 012.013-1.244h3.859M2.25 13.5V18a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18v-4.5M2.25 13.5l2.76-7.36A2.25 2.25 0 017.12 4.5h9.76a2.25 2.25 0 012.11 1.64l2.76 7.36"/></svg>
                        {{ $search !== '' ? 'Hech narsa topilmadi' : ($filter === 'unread' ? 'Hammasi o\'qilgan 🎉' : 'Hozircha xabarlar yo\'q') }}
                    </div>
                @endforelse
            </div>
        </aside>

        {{-- ============ SUHBAT ============ --}}
        <section class="ibx-col ibx-chat">
            @if($thread)
                @php $msgs = $this->messages; $lastId = collect($msgs['items'])->last()['id'] ?? '0'; @endphp
                <header class="ibx-chat-head">
                    <button type="button" class="ibx-icon-btn ibx-back" wire:click="closeThread" title="Orqaga">
                        <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5"/></svg>
                    </button>
                    <div class="ibx-av ibx-av-sm" style="background: {{ $colorFor($thread['name']) }}">
                        @if($thread['avatar'])<img src="{{ $thread['avatar'] }}" alt="" />@else{{ $initial($thread['name']) }}@endif
                    </div>
                    <div class="ibx-meta">
                        <div class="ibx-row">
                            <span class="ibx-name">{{ $thread['name'] }}</span>
                            <span class="ibx-chip" style="background: {{ $thread['type'] === 'tg' ? 'rgba(34,158,217,.15)' : 'rgba(139,92,246,.15)' }}; color: {{ $thread['type'] === 'tg' ? '#229ed9' : '#8b5cf6' }}">{{ $thread['type'] === 'tg' ? 'Telegram' : 'Ilova' }}</span>
                        </div>
                        <div class="ibx-sub">{{ $thread['subtitle'] }}</div>
                    </div>
                    @if($thread['type'] === 'tg')
                        <button type="button" class="ibx-icon-btn" wire:click="toggleStatus" title="{{ $thread['is_open'] ? 'Suhbatni yopish (hal qilindi)' : 'Qayta ochish' }}">
                            @if($thread['is_open'])
                                <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            @else
                                <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182"/></svg>
                            @endif
                        </button>
                    @endif
                    @if($thread['telegram_url'])
                        <a href="{{ $thread['telegram_url'] }}" target="_blank" rel="noopener" class="ibx-icon-btn" title="Telegram'da ochish">
                            <svg width="19" height="19" viewBox="0 0 24 24" fill="currentColor"><path d="M9.04 15.6l-.38 5.3c.54 0 .78-.23 1.06-.51l2.55-2.44 5.28 3.87c.97.53 1.66.25 1.92-.9l3.48-16.3c.31-1.44-.52-2-1.47-1.65L1.2 10.9c-1.4.55-1.38 1.33-.24 1.68l5.24 1.63L18.4 6.5c.57-.38 1.1-.17.67.21"/></svg>
                        </a>
                    @endif
                </header>

                <div class="ibx-msgs" wire:key="msgs-{{ $thread['key'] }}-{{ $lastId }}"
                     x-data x-init="$nextTick(() => { $el.scrollTop = $el.scrollHeight })"
                     x-on:inbox-sent.window="$nextTick(() => { $el.scrollTop = $el.scrollHeight })">
                    @if($msgs['has_more'])
                        <button type="button" class="ibx-older" wire:click="loadOlder">↑ Oldingi xabarlar</button>
                    @endif

                    @php $prevDay = null; @endphp
                    @forelse($msgs['items'] as $m)
                        @php $day = $m['at']->timezone(config('app.timezone'))->format('Y-m-d'); @endphp
                        @if($day !== $prevDay)
                            <div class="ibx-day">
                                {{ $m['at']->isToday() ? 'Bugun' : ($m['at']->isYesterday() ? 'Kecha' : $m['at']->timezone(config('app.timezone'))->format('d.m.Y')) }}
                            </div>
                            @php $prevDay = $day; @endphp
                        @endif

                        <div class="ibx-msg {{ $m['out'] ? 'out' : 'in' }}" wire:key="m-{{ $m['id'] }}">
                            @if($m['media_url'] && in_array($m['type'], ['photo', 'sticker'], true) && ! str_contains((string) $m['mime'], 'video') && ! str_contains((string) $m['mime'], 'tgsticker'))
                                <a href="{{ $m['media_url'] }}" target="_blank" rel="noopener"><img class="media" src="{{ $m['media_url'] }}" alt="" loading="lazy" @if($m['type'] === 'sticker') style="max-width:160px" @endif /></a>
                            @elseif($m['media_url'] && in_array($m['type'], ['voice', 'audio'], true))
                                <audio controls preload="none" src="{{ $m['media_url'] }}"></audio>
                            @elseif($m['media_url'] && in_array($m['type'], ['video', 'video_note', 'animation', 'sticker'], true))
                                <video class="media" controls preload="none" src="{{ $m['media_url'] }}" @if(in_array($m['type'], ['animation', 'sticker'], true)) autoplay loop muted playsinline @endif></video>
                            @elseif($m['media_url'])
                                <a class="ibx-file" href="{{ $m['media_url'] }}" target="_blank" rel="noopener">
                                    <svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/></svg>
                                    <span>{{ $m['file_name'] ?: $m['label'] }}</span>
                                </a>
                            @elseif($m['type'] !== 'text' && $m['label'])
                                <div class="lbl">{{ $m['label'] }}</div>
                            @endif

                            @if(filled($m['text']) && $m['type'] !== 'sticker')
                                @if($m['type'] === 'location')
                                    <div class="body"><a href="{{ $m['text'] }}" target="_blank" rel="noopener" style="text-decoration:underline">Xaritada ochish</a></div>
                                @else
                                    <div class="body">{{ $m['text'] }}</div>
                                @endif
                            @endif

                            <div class="foot">
                                @if($m['meta'])<span>{{ $m['meta'] }} ·</span>@endif
                                <span>{{ $m['at']->timezone(config('app.timezone'))->format('H:i') }}</span>
                                @if($m['read'] !== null)<span title="{{ $m['read'] ? 'O\'qildi' : 'Yuborildi' }}">{{ $m['read'] ? '✓✓' : '✓' }}</span>@endif
                            </div>
                        </div>
                    @empty
                        <div class="ibx-placeholder">Suhbat bo'sh. Birinchi xabarni yozing 👇</div>
                    @endforelse
                </div>

                <div class="ibx-compose">
                    @if($thread['is_blocked'])
                        <div class="ibx-hint" style="text-align:center; padding:8px">Foydalanuvchi bloklangan. Javob yozish uchun blokdan chiqaring.</div>
                    @else
                        @if(count($this->quickReplies()))
                            <div class="ibx-quick">
                                @foreach($this->quickReplies() as $i => $qr)
                                    <button type="button" wire:click="useQuickReply({{ $i }})" title="{{ $qr }}">{{ $qr }}</button>
                                @endforeach
                            </div>
                        @endif

                        @if($photo)
                            <div class="ibx-attach-preview">
                                @if(method_exists($photo, 'isPreviewable') && $photo->isPreviewable())<img src="{{ $photo->temporaryUrl() }}" alt="" />@endif
                                <span class="ibx-sub" style="flex:1">{{ $photo->getClientOriginalName() }} — izoh sifatida matn yozishingiz mumkin</span>
                                <button type="button" class="ibx-icon-btn" wire:click="removePhoto" title="Olib tashlash">✕</button>
                            </div>
                        @endif
                        @error('photo')<div class="ibx-hint" style="color:#dc2626">{{ $message }}</div>@enderror
                        @error('draft')<div class="ibx-hint" style="color:#dc2626">{{ $message }}</div>@enderror

                        <form wire:submit="send" class="ibx-compose-row"
                              x-data="{ resize() { $refs.ta.style.height = 'auto'; $refs.ta.style.height = Math.min($refs.ta.scrollHeight, 180) + 'px' } }"
                              x-on:inbox-sent.window="$nextTick(() => { resize(); $refs.ta.focus() })">
                            <label class="ibx-icon-btn" title="Rasm biriktirish" style="height:44px; cursor:pointer">
                                <svg width="21" height="21" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M18.375 12.739l-7.693 7.693a4.5 4.5 0 01-6.364-6.364l10.94-10.94A3 3 0 1119.5 7.372L8.552 18.32m.009-.01l-.01.01m5.699-9.941l-7.81 7.81a1.5 1.5 0 002.112 2.13"/></svg>
                                <input type="file" accept="image/*" wire:model="photo" style="display:none" />
                            </label>
                            <textarea x-ref="ta" rows="1" wire:model="draft" x-on:input="resize()"
                                      placeholder="Xabar yozing..."
                                      x-on:keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $wire.send() }"
                                      autofocus></textarea>
                            <button type="submit" class="ibx-send" title="Yuborish (Enter)" wire:loading.attr="disabled" wire:target="send,photo">
                                <svg wire:loading.remove wire:target="send" width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M3.478 2.405a.75.75 0 00-.926.94l2.432 7.905H13.5a.75.75 0 010 1.5H4.984l-2.432 7.905a.75.75 0 00.926.94 60.519 60.519 0 0018.445-8.986.75.75 0 000-1.218A60.517 60.517 0 003.478 2.405z"/></svg>
                                <x-filament::loading-indicator wire:loading wire:target="send" style="width:20px; height:20px" />
                            </button>
                        </form>
                        <div class="ibx-hint">Enter — yuborish · Shift+Enter — yangi qator · {{ $thread['type'] === 'tg' ? 'Javob Telegram bot orqali yuboriladi' : 'Javob ilovada «Avto Vodiy» nomidan chiqadi' }}</div>
                    @endif
                </div>
            @else
                <div class="ibx-placeholder">
                    <div class="circle">
                        <svg width="38" height="38" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20.25 8.511c.884.284 1.5 1.128 1.5 2.097v4.286c0 1.136-.847 2.1-1.98 2.193-.34.027-.68.052-1.02.072v3.091l-3-3c-1.354 0-2.694-.055-4.02-.163a2.115 2.115 0 01-.825-.242m9.345-8.334a2.126 2.126 0 00-.476-.095 48.64 48.64 0 00-8.048 0c-1.131.094-1.976 1.057-1.976 2.192v4.286c0 .837.46 1.58 1.155 1.951m9.345-8.334V6.637c0-1.621-1.152-3.026-2.76-3.235A48.455 48.455 0 0011.25 3c-2.115 0-4.198.137-6.24.402-1.608.209-2.76 1.614-2.76 3.235v6.226c0 1.621 1.152 3.026 2.76 3.235.577.075 1.157.14 1.74.194V21l4.155-4.155"/></svg>
                    </div>
                    <div style="font-weight:700; color:var(--ibx-text); font-size:16px">Suhbatni tanlang</div>
                    <div style="max-width:360px">Telegram support bot va ilovadagi «Avto Vodiy» chatiga yozilgan barcha xabarlar shu yerda. Javobingiz foydalanuvchiga darhol yetib boradi.</div>
                </div>
            @endif
        </section>

        {{-- ============ MA'LUMOT PANELI ============ --}}
        <aside class="ibx-col ibx-info">
            @if($thread)
                @php $u = $thread['user']; @endphp
                <div class="ibx-info-card">
                    <div class="ibx-av" style="background: {{ $colorFor($thread['name']) }}">
                        @if($thread['avatar'])<img src="{{ $thread['avatar'] }}" alt="" />@else{{ $initial($thread['name']) }}@endif
                    </div>
                    <div style="font-weight:700; font-size:16px">{{ $thread['name'] }}</div>
                    <div class="ibx-sub">{{ $thread['subtitle'] }}</div>
                </div>

                <div class="ibx-section-title">Ilova profili</div>
                @if($u)
                    <dl class="ibx-dl">
                        <dt>Ism</dt><dd>{{ $u->name ?: '—' }}</dd>
                        <dt>Telefon</dt><dd>{{ $u->phone ?: '—' }}</dd>
                        <dt>Balans</dt><dd>{{ number_format((int) $u->balance, 0, '.', ' ') }} so'm</dd>
                        <dt>Ro'yxatdan</dt><dd>{{ $u->created_at?->format('d.m.Y') ?? '—' }}</dd>
                        <dt>E'lonlar</dt><dd>{{ $u->moshinaElons()->count() }}</dd>
                    </dl>
                    <a class="ibx-btn" href="{{ \App\Filament\Resources\Users\UserResource::getUrl('index', ['search' => $u->phone]) }}">
                        Foydalanuvchini ochish
                    </a>
                @else
                    <div class="ibx-sub" style="white-space:normal">Telegram hisobi ilovadagi profilga ulanmagan.</div>
                @endif

                @if($thread['type'] === 'tg')
                    <div class="ibx-section-title">Boshqaruv</div>
                    <div class="ibx-actions">
                        <button type="button" class="ibx-btn" wire:click="toggleStatus">
                            {{ $thread['is_open'] ? '✅ Hal qilindi (yopish)' : '↺ Qayta ochish' }}
                        </button>
                        <button type="button" class="ibx-btn {{ $thread['is_blocked'] ? '' : 'danger' }}" wire:click="toggleBlock"
                                wire:confirm="{{ $thread['is_blocked'] ? 'Blokdan chiqarilsinmi?' : 'Foydalanuvchi bloklansinmi? Uning xabarlari endi sizga kelmaydi.' }}">
                            {{ $thread['is_blocked'] ? 'Blokdan chiqarish' : '🚫 Bloklash' }}
                        </button>
                    </div>
                @endif
            @else
                <div class="ibx-section-title">Qanday ishlaydi</div>
                <div class="ibx-sub" style="white-space:normal; line-height:1.6">
                    • Telegram support botga yozilgan xabarlar sizning Telegram'ingizga ham keladi — <b>reply</b> qilib javob bersangiz, foydalanuvchiga yetib boradi va shu yerda ham ko'rinadi.<br><br>
                    • Ilovada «Avto Vodiy»ga yozilgan xabarlar ham 📱 belgisi bilan Telegram'ga keladi.<br><br>
                    • Ro'yxat har 4 soniyada avtomatik yangilanadi.
                </div>
            @endif
        </aside>
    </div>

    {{-- Yangi suhbat: ilova foydalanuvchisini topish --}}
    <x-filament::modal id="inbox-new-chat" heading="Ilova foydalanuvchisiga yozish" width="md">
        <input type="search" class="ibx-input" wire:model.live.debounce.300ms="userSearch" placeholder="Ism yoki telefon raqam (kamida 2 belgi)" style="width:100%; border:1px solid #d1d5db; border-radius:10px; padding:9px 12px" />
        <div style="display:flex; flex-direction:column; gap:2px; margin-top:8px; max-height:360px; overflow-y:auto">
            @forelse($this->userResults as $user)
                <button type="button" wire:key="u-{{ $user->id }}" wire:click="startAppChat({{ $user->id }})"
                        style="display:flex; gap:10px; align-items:center; padding:8px; border-radius:10px; text-align:left; width:100%"
                        onmouseover="this.style.background='rgba(148,163,184,.15)'" onmouseout="this.style.background='none'">
                    <span style="width:36px; height:36px; border-radius:999px; background: {{ $colorFor($user->name) }}; color:#fff; display:flex; align-items:center; justify-content:center; font-weight:700; overflow:hidden; flex-shrink:0">
                        @if($user->avatar_url)<img src="{{ $user->avatar_url }}" style="width:100%; height:100%; object-fit:cover" alt="" />@else{{ $initial($user->name) }}@endif
                    </span>
                    <span style="min-width:0">
                        <span style="display:block; font-weight:600">{{ $user->name ?: 'Ismsiz' }}</span>
                        <span style="display:block; font-size:12.5px; opacity:.7">{{ $user->phone }}</span>
                    </span>
                </button>
            @empty
                @if(mb_strlen(trim($userSearch)) >= 2)
                    <div style="padding:16px; text-align:center; opacity:.7">Foydalanuvchi topilmadi</div>
                @endif
            @endforelse
        </div>
    </x-filament::modal>
</x-filament-panels::page>
