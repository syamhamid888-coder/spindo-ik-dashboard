<!DOCTYPE html>
<html lang="id" x-data="{ mobileNav: false }">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Overview') — SPINDO Temuan Audit Internal</title>
    <link rel="icon" type="image/png" href="/images/spindo-icon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="min-h-screen bg-[#F2F3F5] dark:bg-[#0B0C0E] text-[#111111] dark:text-[#F4F4F5] transition-colors duration-200">
    @php
        $navItems = [
            ['route' => 'overview', 'label' => 'Overview'],
            ['route' => 'mesin', 'label' => 'Per Mesin'],
            ['route' => 'temuan', 'label' => 'Audit & Temuan'],
            ['route' => 'master', 'label' => 'Master Dokumen'],
            ['route' => 'print-ik', 'label' => 'Print IK'],
            ['route' => 'draft', 'label' => 'Draft Aktif'],
        ];
        $sheetUrl = config('spindo.spreadsheet_url');
    @endphp

    {{-- Sticky Top Floating Pill Header (Finexy layout) --}}
    <div x-data="{ scrolled: false }"
         x-init="scrolled = window.scrollY > 8"
         @scroll.window="scrolled = window.scrollY > 8"
         :class="scrolled
             ? 'bg-[#F2F3F5]/85 dark:bg-[#0B0C0E]/85 backdrop-blur-md border-black/6 dark:border-white/8 shadow-[0_8px_24px_-16px_rgba(0,0,0,0.22)]'
             : 'bg-[#F2F3F5] dark:bg-[#0B0C0E] border-transparent'"
         class="no-print sticky top-0 z-40 border-b transition-all duration-200">
        <div class="max-w-[1440px] mx-auto px-3 sm:px-5 py-3">
            <header class="flex items-center justify-between gap-3">
                {{-- Left Brand Pill --}}
                <a href="{{ route('overview') }}" class="flex items-center gap-2.5 px-3.5 py-2 rounded-full bg-white dark:bg-[#14161A] border border-black/5 dark:border-white/10 shadow-sm shrink-0">
                    <img src="/images/spindo-logo.png" alt="SPINDO" class="h-6 w-auto dark:hidden">
                    <img src="/images/spindo-logo-dark.png" alt="SPINDO" class="h-6 w-auto hidden dark:block">
                    <span class="hidden sm:inline-block h-4 w-px bg-neutral-200 dark:bg-white/15"></span>
                    <span class="hidden sm:inline text-xs font-extrabold tracking-tight text-neutral-800 dark:text-neutral-100 whitespace-nowrap">Temuan Audit Internal</span>
                </a>

                {{-- Center Floating Pill Navigation --}}
                <nav class="hidden lg:flex items-center gap-1 p-1.5 rounded-full bg-white dark:bg-[#14161A] border border-black/5 dark:border-white/10 shadow-sm">
                    @foreach ($navItems as $item)
                        @php $active = request()->routeIs($item['route']); @endphp
                        <a href="{{ route($item['route']) }}"
                            class="px-4 py-2 rounded-full text-xs font-semibold transition-all {{ $active ? 'bg-[#111111] dark:bg-[#ED1B24] text-white shadow-sm' : 'text-neutral-600 dark:text-neutral-300 hover:bg-neutral-100 dark:hover:bg-white/10' }}">
                            {{ $item['label'] }}
                        </a>
                    @endforeach
                </nav>

                {{-- Right Utility Pill + Quick Sync --}}
                <div class="flex items-center gap-2">
                    <a href="{{ route('sync.index') }}" title="Status Sinkronisasi & Storage Neon"
                        class="hidden sm:flex items-center gap-2 px-3.5 py-2 rounded-full bg-white dark:bg-[#14161A] border border-black/5 dark:border-white/10 shadow-sm text-xs font-medium hover:border-[#ED1B24]/40 transition">
                        <span class="w-2 h-2 rounded-full {{ isset($lastSync) && $lastSync ? 'bg-emerald-500' : 'bg-amber-500 animate-pulse' }}"></span>
                        <span class="text-neutral-600 dark:text-neutral-300">
                            @if (isset($lastSync) && $lastSync)
                                Sync {{ \Carbon\Carbon::parse($lastSync->created_at)->timezone('Asia/Jakarta')->format('d M H:i') }}
                            @else
                                Belum Sync
                            @endif
                        </span>
                    </a>

                    <form method="POST" action="{{ route('sync.run') }}" x-data="{ loading: false }" @submit="loading = true">
                        @csrf
                        <button type="submit" :disabled="loading"
                            class="flex items-center gap-1.5 px-3.5 py-2 rounded-full spindo-red-gradient text-white text-xs font-bold shadow-sm hover:opacity-95 disabled:opacity-60 transition cursor-pointer">
                            <svg class="w-3.5 h-3.5" :class="loading && 'animate-spin'" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 00-9-9 9.75 9.75 0 00-6.74 2.74L3 8m0-5v5h5M3 12a9 9 0 009 9 9.75 9.75 0 006.74-2.74L21 16m-5 0h5v5"/>
                            </svg>
                            <span x-text="loading ? 'Syncing...' : 'Sync Sheet'"></span>
                        </button>
                    </form>

                    {{-- Mobile Menu Toggle --}}
                    <button @click="mobileNav = !mobileNav" class="lg:hidden p-2.5 rounded-full bg-white dark:bg-[#14161A] border border-black/5 dark:border-white/10 shadow-sm cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                    </button>
                </div>
            </header>

            {{-- Mobile Nav Drawer --}}
            <div x-show="mobileNav" x-transition x-cloak
                 class="lg:hidden mt-3 p-2 rounded-2xl bg-white dark:bg-[#14161A] border border-black/5 dark:border-white/10 shadow-lg flex flex-wrap gap-1.5">
                @foreach ($navItems as $item)
                    @php $active = request()->routeIs($item['route']); @endphp
                    <a href="{{ route($item['route']) }}"
                        class="px-3.5 py-2 rounded-full text-xs font-semibold {{ $active ? 'bg-[#111111] dark:bg-[#ED1B24] text-white' : 'text-neutral-600 dark:text-neutral-300 bg-neutral-100 dark:bg-white/5' }}">
                        {{ $item['label'] }}
                    </a>
                @endforeach
                <a href="{{ route('sync.index') }}" class="px-3.5 py-2 rounded-full text-xs font-semibold text-[#ED1B24] bg-red-50 dark:bg-red-950/40">Sync &amp; Neon DB</a>
            </div>
        </div>
    </div>

    <div class="max-w-[1440px] mx-auto px-3 sm:px-5 pt-2 pb-8 print:max-w-none print:p-0">
        <div class="flex gap-4 print:block">
            {{-- Left Icon Rail (Desktop) --}}
            <aside class="no-print hidden lg:flex flex-col items-center justify-between gap-4 w-14 shrink-0 sticky top-[76px] self-start h-[calc(100vh-92px)] z-30">
                {{-- Light / Dark Toggle --}}
                <div class="flex flex-col items-center gap-1 p-1.5 rounded-full bg-white dark:bg-[#14161A] border border-black/5 dark:border-white/10 shadow-sm">
                    <button onclick="window.toggleTheme()" title="Toggle Tema Gelap/Terang"
                        class="w-9 h-9 rounded-full flex items-center justify-center bg-neutral-100 dark:bg-transparent text-neutral-800 dark:text-neutral-400 hover:bg-neutral-200 dark:hover:bg-white/10 cursor-pointer transition">
                        <svg class="w-4 h-4 dark:hidden" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32l1.41 1.41M2 12h2m16 0h2M4.93 19.07l1.41-1.41m11.32-11.32l1.41-1.41"/></svg>
                        <svg class="w-4 h-4 hidden dark:block text-amber-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 12.79A9 9 0 1111.21 3 7 7 0 0021 12.79z"/></svg>
                    </button>
                </div>

                {{-- Main Icons Rail --}}
                <div class="flex flex-col items-center gap-1.5 p-1.5 rounded-full bg-white dark:bg-[#14161A] border border-black/5 dark:border-white/10 shadow-sm">
                    <a href="{{ route('overview') }}" title="Overview Dashboard" class="w-9 h-9 rounded-full flex items-center justify-center transition {{ request()->routeIs('overview') ? 'bg-[#111111] dark:bg-[#ED1B24] text-white' : 'text-neutral-500 hover:bg-neutral-100 dark:hover:bg-white/10' }}">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
                    </a>
                    <a href="{{ route('mesin') }}" title="Compliance Per Mesin" class="w-9 h-9 rounded-full flex items-center justify-center transition {{ request()->routeIs('mesin') ? 'bg-[#111111] dark:bg-[#ED1B24] text-white' : 'text-neutral-500 hover:bg-neutral-100 dark:hover:bg-white/10' }}">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M3 20h18M5 20V10l5 3V8l5 3V5l4 2v13"/></svg>
                    </a>
                    <a href="{{ route('temuan') }}" title="Audit & Temuan Lapangan" class="w-9 h-9 rounded-full flex items-center justify-center transition {{ request()->routeIs('temuan') ? 'bg-[#111111] dark:bg-[#ED1B24] text-white' : 'text-neutral-500 hover:bg-neutral-100 dark:hover:bg-white/10' }}">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
                    </a>
                    <a href="{{ route('master') }}" title="Master Dokumen IK" class="w-9 h-9 rounded-full flex items-center justify-center transition {{ request()->routeIs('master') ? 'bg-[#111111] dark:bg-[#ED1B24] text-white' : 'text-neutral-500 hover:bg-neutral-100 dark:hover:bg-white/10' }}">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/></svg>
                    </a>
                    <a href="{{ route('print-ik') }}" title="Print IK (Google Drive)" class="w-9 h-9 rounded-full flex items-center justify-center transition {{ request()->routeIs('print-ik*') ? 'bg-[#111111] dark:bg-[#ED1B24] text-white' : 'text-neutral-500 hover:bg-neutral-100 dark:hover:bg-white/10' }}">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                    </a>
                    <a href="{{ route('draft') }}" title="Draft Audit Aktif" class="w-9 h-9 rounded-full flex items-center justify-center transition {{ request()->routeIs('draft') ? 'bg-[#111111] dark:bg-[#ED1B24] text-white' : 'text-neutral-500 hover:bg-neutral-100 dark:hover:bg-white/10' }}">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                    </a>
                    <a href="{{ route('sync.index') }}" title="Sinkronisasi & Neon DB" class="w-9 h-9 rounded-full flex items-center justify-center transition {{ request()->routeIs('sync.*') ? 'bg-[#111111] dark:bg-[#ED1B24] text-white' : 'text-neutral-500 hover:bg-neutral-100 dark:hover:bg-white/10' }}">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>
                    </a>
                </div>

                {{-- Bottom Google Sheets Shortcut --}}
                <div class="flex flex-col items-center gap-1.5 p-1.5 rounded-full bg-white dark:bg-[#14161A] border border-black/5 dark:border-white/10 shadow-sm">
                    <a href="{{ $sheetUrl }}" target="_blank" rel="noopener" title="Buka Google Sheets Sumber"
                        class="w-9 h-9 rounded-full flex items-center justify-center text-emerald-600 hover:bg-emerald-50 dark:hover:bg-emerald-950/40 transition">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/></svg>
                    </a>
                </div>
            </aside>

            {{-- Main Content Column --}}
            <main class="flex-1 min-w-0">
                @if (session('success'))
                    <div class="no-print mb-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-900 px-4 py-3 text-xs font-semibold text-emerald-800 dark:text-emerald-300 flex items-center justify-between gap-3">
                        <span>{{ session('success') }}</span>
                    </div>
                @endif
                @if (session('error'))
                    <div class="no-print mb-4 rounded-2xl bg-red-50 dark:bg-red-950/50 border border-red-200 dark:border-red-900 px-4 py-3 text-xs font-semibold text-[#B91C1C] dark:text-red-300">
                        {{ session('error') }}
                    </div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>

    {{-- Global Google Drive Evidence Preview Modal --}}
    <div x-data="{ open: false, url: '', fileId: '', title: '', note: '' }"
         @open-evidence.window="url = $event.detail.url || ''; fileId = $event.detail.fileId || ''; title = $event.detail.title || 'Bukti Temuan'; note = $event.detail.note || ''; open = true;"
         @keydown.escape.window="open = false"
         x-show="open"
         x-cloak
         class="no-print fixed inset-0 z-[90] flex items-center justify-center p-4">
        <div @click="open = false" class="absolute inset-0 bg-black/60 backdrop-blur-xs"></div>
        <div @click.stop class="relative w-full max-w-3xl rounded-3xl bg-white dark:bg-[#14161A] border border-black/10 dark:border-white/10 shadow-2xl overflow-hidden">
            <div class="flex items-center justify-between gap-3 px-5 py-4 border-b border-neutral-100 dark:border-white/10">
                <div class="min-w-0">
                    <h3 class="text-sm font-extrabold truncate" x-text="title"></h3>
                    <p class="text-xs text-neutral-500 truncate mt-0.5" x-show="note" x-text="note"></p>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <a :href="url" target="_blank" rel="noopener"
                       class="px-3 py-1.5 rounded-full bg-neutral-100 dark:bg-white/10 text-xs font-semibold hover:bg-[#ED1B24] hover:text-white transition">
                        Buka File Asli ↗
                    </a>
                    <button @click="open = false" class="w-8 h-8 rounded-full bg-neutral-100 dark:bg-white/10 flex items-center justify-center hover:bg-neutral-200 dark:hover:bg-white/20 cursor-pointer">✕</button>
                </div>
            </div>
            <div class="bg-neutral-950/95 aspect-[16/10] w-full flex items-center justify-center overflow-hidden">
                <template x-if="open && fileId">
                    <iframe :src="'https://drive.google.com/file/d/' + fileId + '/preview'"
                            class="w-full h-full border-0" allow="autoplay"></iframe>
                </template>
                <template x-if="open && !fileId && url && /\.(jpe?g|png|webp|gif)(\?|$)/i.test(url)">
                    <img :src="url" :alt="title" class="max-w-full max-h-full object-contain">
                </template>
                <template x-if="open && !fileId && (!url || !/\.(jpe?g|png|webp|gif)(\?|$)/i.test(url))">
                    <div class="p-6 text-center text-neutral-300 text-xs">
                        <p class="mb-3">Pratinjau tidak tersedia langsung. Klik tombol di bawah untuk membuka tautan.</p>
                        <a :href="url" target="_blank" rel="noopener" class="px-4 py-2 rounded-full bg-[#ED1B24] text-white font-semibold">Buka Evidence ↗</a>
                    </div>
                </template>
            </div>
        </div>
    </div>

    {{-- Global Hidden Same-Origin Frame for 1-Click Print IK --}}
    <iframe id="globalIkPrintFrame" class="no-print fixed -left-[9999px] -top-[9999px] w-px h-px border-0" title="Global Print IK Frame"></iframe>

    {{-- Global IK PDF Preview & Print Modal --}}
    <div id="globalIkPreviewModal"
         x-data="{
             open: false,
             file: null,
             printModalFrame() {
                 const frame = this.$refs.globalPreviewFrame;
                 if (!frame) return;
                 try {
                     frame.contentWindow.focus();
                     frame.contentWindow.print();
                 } catch (e) {
                     if (this.file?.proxy_inline_url) window.open(this.file.proxy_inline_url, '_blank');
                 }
             }
         }"
         @open-ik-preview.window="file = $event.detail.file || null; open = Boolean(file);"
         @keydown.escape.window="open = false"
         x-show="open"
         x-cloak
         class="no-print fixed inset-0 z-[96] flex items-center justify-center p-3 sm:p-5">
        <div @click="open = false" class="absolute inset-0 bg-black/65 backdrop-blur-xs"></div>
        <div @click.stop class="relative w-full max-w-5xl h-[90vh] rounded-3xl bg-white dark:bg-[#14161A] border border-black/10 dark:border-white/10 shadow-2xl overflow-hidden flex flex-col">
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5 border-b border-neutral-100 dark:border-white/10">
                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="px-2 py-0.5 rounded-full bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 text-[10px] font-extrabold">GOOGLE DRIVE IK</span>
                        <span class="font-mono text-xs font-extrabold text-[#ED1B24]" x-text="file?.no_dok"></span>
                        <span x-show="file?.rev" class="px-2 py-0.5 rounded-full bg-neutral-100 dark:bg-white/10 text-[10px] font-bold" x-text="'Rev ' + file?.rev"></span>
                    </div>
                    <h3 class="text-sm font-extrabold truncate mt-0.5" x-text="file?.title"></h3>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" @click="printModalFrame()"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-full spindo-red-gradient text-white text-xs font-extrabold shadow-xs hover:opacity-95 transition cursor-pointer">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6z"/></svg>
                        Print Sekarang
                    </button>
                    <a :href="file?.proxy_download_url"
                       class="px-3.5 py-2 rounded-full bg-neutral-100 dark:bg-white/10 text-xs font-bold hover:bg-emerald-600 hover:text-white transition">
                        Download PDF ↓
                    </a>
                    <a :href="file?.drive_view_url" target="_blank" rel="noopener noreferrer"
                       class="px-3.5 py-2 rounded-full bg-neutral-100 dark:bg-white/10 text-xs font-bold hover:bg-[#111111] hover:text-white transition">
                        Drive ↗
                    </a>
                    <button type="button" @click="open = false"
                            class="w-8 h-8 rounded-full bg-neutral-100 dark:bg-white/10 flex items-center justify-center hover:bg-neutral-200 dark:hover:bg-white/20 cursor-pointer">✕</button>
                </div>
            </div>
            <div class="flex-1 bg-neutral-900 relative">
                <template x-if="open && file">
                    <iframe x-ref="globalPreviewFrame" :src="file.proxy_inline_url" class="w-full h-full border-0 bg-white"></iframe>
                </template>
            </div>
        </div>
    </div>

    @stack('scripts')
</body>
</html>
