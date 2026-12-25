@extends('layouts.app')

@section('title', 'Sinkronisasi Google Sheets & Neon DB')

@section('content')
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-5">
        <div>
            <span class="text-[11px] font-bold text-[#ED1B24] uppercase tracking-wider">Rust Sync Engine + Neon Postgres</span>
            <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight">Sinkronisasi Google Sheets &amp; Kapasitas Neon</h1>
        </div>
        <a href="{{ $spreadsheetUrl }}" target="_blank" rel="noopener"
           class="px-4 py-2 rounded-full bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition self-start sm:self-auto">
            Buka Google Sheets Sumber ↗
        </a>
    </div>

    {{-- Top Row: Sync Control + Neon Storage Meter --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 mb-5">
        {{-- Sync Control Card --}}
        <div class="bento-card p-5 lg:col-span-7 flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-sm font-extrabold">Kontrol Sinkronisasi Google Sheets → Neon</h2>
                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold {{ $rustSyncUrl ? 'bg-emerald-100 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-400' : 'bg-amber-100 dark:bg-amber-950/60 text-amber-700' }}">
                        {{ $rustSyncUrl ? 'Rust Engine Connected' : 'Local PHP Fallback' }}
                    </span>
                </div>
                <p class="text-xs text-neutral-500 mt-1.5 leading-relaxed">
                    Google Sheets tetap menjadi <strong>Source of Truth</strong> (5 tab: <code>Kelompok</code>, <code>Master</code>, <code>Audit</code>, <code>Override</code>, <code>Draft</code>). Foto bukti tetap tersimpan di Google Drive sehingga database Neon tetap super ringan &amp; tidak pernah penuh.
                </p>

                <div class="mt-4 rounded-2xl bg-[#F8F9FA] dark:bg-white/[0.03] border border-black/5 dark:border-white/8 p-3.5 text-xs space-y-1.5">
                    <div class="flex justify-between gap-2">
                        <span class="text-neutral-500">Spreadsheet ID</span>
                        <span class="font-mono font-bold truncate">{{ $spreadsheetId }}</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-neutral-500">Auto-Sync Schedule</span>
                        <span class="font-bold">Vercel Schedules (07:00, 11:00, 15:00, 19:00, 23:00 WIB)</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-neutral-500">Sinkronisasi Terakhir</span>
                        <span class="font-bold">
                            @if ($lastSync)
                                {{ \Carbon\Carbon::parse($lastSync->created_at)->timezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB ({{ strtoupper($lastSync->status) }})
                            @else
                                Belum pernah dijalankan
                            @endif
                        </span>
                    </div>
                </div>
            </div>

            <div class="mt-4 flex flex-wrap items-center gap-2.5">
                <form method="POST" action="{{ route('sync.run') }}" x-data="{ busy: false }" @submit="busy = true">
                    @csrf
                    <button type="submit" :disabled="busy"
                        class="px-5 py-2.5 rounded-full spindo-red-gradient text-white text-xs font-bold shadow-sm hover:opacity-95 disabled:opacity-60 transition cursor-pointer">
                        <span x-text="busy ? 'Sedang Sinkronisasi...' : 'Sinkronkan Sekarang (Smart Hash)'"></span>
                    </button>
                </form>

                <form method="POST" action="{{ route('sync.run') }}" x-data="{ busy: false }" @submit="busy = true">
                    @csrf
                    <input type="hidden" name="force" value="1">
                    <button type="submit" :disabled="busy"
                        class="px-5 py-2.5 rounded-full bg-[#111111] dark:bg-white/10 hover:bg-neutral-800 text-white text-xs font-bold disabled:opacity-60 transition cursor-pointer">
                        <span x-text="busy ? 'Memproses...' : 'Force Full Sync'"></span>
                    </button>
                </form>
            </div>
        </div>

        {{-- Neon Storage Capacity Card --}}
        <div class="rounded-3xl spindo-dark-gradient text-white p-5 lg:col-span-5 flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-neutral-300">Kapasitas Storage Neon Postgres</span>
                    <span class="px-2.5 py-0.5 rounded-full bg-emerald-500/20 text-emerald-300 text-[10px] font-bold">AMAN • LEGA</span>
                </div>
                <div class="mt-3 flex items-baseline gap-2">
                    <span class="text-3xl font-extrabold">{{ number_format($dbSizeMb, 2) }} MB</span>
                    <span class="text-xs text-neutral-400">/ {{ number_format($quotaMb) }} MB ({{ number_format($usagePct, 2) }}%)</span>
                </div>
                <div class="mt-3 h-2.5 w-full rounded-full bg-white/10 overflow-hidden">
                    <div class="h-full rounded-full bg-[#ED1B24]" style="width: {{ max(1.5, min(100, $usagePct)) }}%"></div>
                </div>
            </div>

            <div class="mt-4 space-y-1.5 text-xs">
                @foreach ($tableCounts as $tc)
                    <div class="flex items-center justify-between py-1 border-b border-white/8 last:border-0">
                        <span class="text-neutral-300">{{ $tc['label'] }}</span>
                        <span class="font-mono text-[11px]">
                            <strong>{{ number_format($tc['rows']) }}</strong> baris
                            @if ($tc['size_kb'] > 0)
                                <span class="text-neutral-400">({{ number_format($tc['size_kb'], 1) }} KB)</span>
                            @endif
                        </span>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Sync Logs Table --}}
    <div class="bento-card p-5">
        <h2 class="text-sm font-extrabold mb-3.5">Riwayat Sinkronisasi</h2>
        <div class="overflow-x-auto spindo-scroll">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-neutral-100 dark:border-white/10 text-[11px] text-neutral-500 uppercase">
                        <th class="py-2.5 px-3">Waktu (WIB)</th>
                        <th class="py-2.5 px-3">Pemicu</th>
                        <th class="py-2.5 px-3">Status</th>
                        <th class="py-2.5 px-3">Baris Tersinkron</th>
                        <th class="py-2.5 px-3">Durasi</th>
                        <th class="py-2.5 px-3">Pesan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-100 dark:divide-white/5">
                    @forelse ($logs as $l)
                        <tr>
                            <td class="py-2.5 px-3 whitespace-nowrap font-semibold">
                                {{ \Carbon\Carbon::parse($l->created_at)->timezone('Asia/Jakarta')->format('d M Y H:i:s') }}
                            </td>
                            <td class="py-2.5 px-3 whitespace-nowrap uppercase text-[10px] font-bold text-neutral-500">{{ $l->triggered_by }}</td>
                            <td class="py-2.5 px-3 whitespace-nowrap">
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold {{ $l->status === 'success' ? 'bg-emerald-100 text-emerald-700' : ($l->status === 'skipped' ? 'bg-neutral-100 text-neutral-600' : 'bg-red-100 text-[#ED1B24]') }}">
                                    {{ strtoupper($l->status) }}
                                </span>
                            </td>
                            <td class="py-2.5 px-3 whitespace-nowrap font-mono">{{ number_format($l->total_rows) }}</td>
                            <td class="py-2.5 px-3 whitespace-nowrap font-mono">{{ number_format($l->duration_ms) }} ms</td>
                            <td class="py-2.5 px-3 text-neutral-600 dark:text-neutral-300">{{ $l->message }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-neutral-500">Belum ada log sinkronisasi.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
