@extends('layouts.app')

@section('title', 'Overview Temuan Audit Internal')

@section('content')
    {{-- Top Title & Filter Pill Row --}}
    <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3 mb-5">
        <div>
            <div class="flex items-center gap-2">
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-red-50 dark:bg-red-950/50 text-[#ED1B24] text-[11px] font-bold">
                    <span class="w-1.5 h-1.5 rounded-full bg-[#ED1B24]"></span>
                    PT Steel Pipe Industry of Indonesia Tbk
                </span>
                @if (!$empty)
                    <span class="text-[11px] text-neutral-500 font-medium">Periode: <strong class="text-neutral-800 dark:text-neutral-200">{{ $selectedMonthLabel }}</strong></span>
                @endif
            </div>
            <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight mt-1">
                Dashboard Kepatuhan IK &amp; Audit Tubing
            </h1>
        </div>

        {{-- Interactive Filter Form --}}
        <form method="GET" action="{{ route('overview') }}" class="flex flex-wrap items-center gap-2">
            {{-- Quick Scope Pills --}}
            <div class="flex items-center gap-1 p-1 rounded-full bg-white dark:bg-[#14161A] border border-black/5 dark:border-white/10 shadow-xs">
                @foreach ([
                    'tubing' => 'Tubing Focus',
                    'Tubing Eksisting' => 'Eksisting',
                    'Tubing Ekspansi' => 'Ekspansi',
                    'all' => 'Semua Area',
                ] as $scKey => $scLabel)
                    <a href="{{ route('overview', ['scope' => $scKey, 'month' => $month, 'kategori' => $kategori, 'mode' => $mode]) }}"
                       class="px-3 py-1.5 rounded-full text-[11px] font-bold transition {{ $scope === $scKey ? 'bg-[#111111] dark:bg-[#ED1B24] text-white' : 'text-neutral-600 dark:text-neutral-300 hover:bg-neutral-100 dark:hover:bg-white/10' }}">
                        {{ $scLabel }}
                    </a>
                @endforeach
            </div>

            <input type="hidden" name="scope" value="{{ $scope }}">

            <select name="month" onchange="this.form.submit()" class="spindo-input font-semibold cursor-pointer pr-7">
                <option value="latest" @selected($month === 'latest')>Bulan Terbaru</option>
                <option value="all" @selected($month === 'all')>Semua Bulan</option>
                @foreach ($months as $m)
                    <option value="{{ $m }}" @selected($month === $m || ($month === 'latest' && $selectedMonth === $m))>{{ $m }}</option>
                @endforeach
            </select>

            <select name="kategori" onchange="this.form.submit()" class="spindo-input font-semibold cursor-pointer pr-7">
                <option value="all" @selected($kategori === 'all')>Semua Kategori</option>
                <option value="Dokumen Kerja" @selected($kategori === 'Dokumen Kerja')>Dokumen Kerja</option>
                <option value="Daily Check" @selected($kategori === 'Daily Check')>Daily Check</option>
            </select>

            <select name="mode" onchange="this.form.submit()" class="spindo-input font-semibold cursor-pointer pr-7" title="Mode perhitungan angka compliance">
                <option value="effective" @selected($mode === 'effective')>Mode: Effective (Override)</option>
                <option value="raw" @selected($mode === 'raw')>Mode: Raw Audit</option>
            </select>
        </form>
    </div>

    @if ($empty)
        <div class="bento-card p-10 text-center">
            <div class="w-14 h-14 rounded-2xl bg-red-50 dark:bg-red-950/50 text-[#ED1B24] mx-auto flex items-center justify-center mb-4">
                <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 12a9 9 0 00-9-9 9.75 9.75 0 00-6.74 2.74L3 8m0-5v5h5M3 12a9 9 0 009 9 9.75 9.75 0 006.74-2.74L21 16m-5 0h5v5"/></svg>
            </div>
            <h2 class="text-lg font-extrabold">Database Neon Belum Tersinkronisasi</h2>
            <p class="text-xs text-neutral-500 mt-1.5 max-w-md mx-auto">
                Klik tombol di bawah untuk menarik seluruh data live (Master, Audit, Override, Kelompok, Draft) dari Google Sheets SPINDO ke database Neon Postgres.
            </p>
            <form method="POST" action="{{ route('sync.run') }}" class="mt-5">
                @csrf
                <input type="hidden" name="force" value="1">
                <button type="submit" class="px-6 py-2.5 rounded-full spindo-red-gradient text-white text-xs font-bold shadow-md hover:opacity-95 cursor-pointer">
                    Sinkronkan Google Sheets Sekarang
                </button>
            </form>
        </div>
    @else
        {{-- Row 1: 4 Finexy-style Bento KPI Cards --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-5">
            {{-- Hero SPINDO Red Card: Compliance Rate --}}
            <div class="rounded-3xl spindo-red-gradient text-white p-5 shadow-lg relative overflow-hidden">
                <div class="absolute -right-8 -top-8 w-32 h-32 rounded-full bg-white/10 blur-xl pointer-events-none"></div>
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-white/85">Tingkat Kepatuhan (Compliance)</span>
                    <span class="px-2.5 py-0.5 rounded-full bg-white/20 text-[10px] font-bold backdrop-blur-xs">
                        {{ $kpi['units_count'] }} Unit
                    </span>
                </div>
                <div class="mt-3 flex items-baseline gap-2">
                    <span class="text-3xl sm:text-4xl font-extrabold tracking-tight">{{ number_format($kpi['compliance_pct'], 1) }}%</span>
                    <span class="text-xs font-semibold text-white/80">Target ≥ 90%</span>
                </div>
                <div class="mt-3.5 h-2.5 w-full rounded-full bg-black/25 overflow-hidden">
                    <div class="h-full rounded-full bg-white transition-all duration-500" style="width: {{ min(100, $kpi['compliance_pct']) }}%"></div>
                </div>
                <div class="mt-3 flex items-center justify-between text-[11px] text-white/85 font-medium">
                    <span>Sesuai (V): <strong class="text-white">{{ number_format($kpi['sesuai_v']) }}</strong></span>
                    <span>Diaudit: <strong class="text-white">{{ number_format($kpi['diaudit']) }}</strong></span>
                </div>
            </div>

            {{-- Card 2: Dokumen Kerja (IK, Lampiran, Form) --}}
            <div class="bento-card p-5 flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-neutral-500 dark:text-neutral-400">Dokumen Kerja (IK)</span>
                    <span class="w-8 h-8 rounded-2xl bg-neutral-100 dark:bg-white/10 flex items-center justify-center text-neutral-800 dark:text-white">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><path d="M14 2v6h6"/></svg>
                    </span>
                </div>
                <div class="mt-2 flex items-baseline gap-2">
                    <span class="text-3xl font-extrabold tracking-tight">{{ number_format($kpi['dok_kerja_pct'], 1) }}%</span>
                    <span class="text-[11px] font-semibold {{ $kpi['dok_kerja_pct'] >= 90 ? 'text-emerald-600' : 'text-[#ED1B24]' }}">
                        {{ number_format($kpi['dok_kerja_sesuai']) }}/{{ number_format($kpi['dok_kerja_diaudit']) }}
                    </span>
                </div>
                <div class="mt-3 h-2.5 rounded-full spindo-hatched-track overflow-hidden">
                    <div class="h-full rounded-full {{ $kpi['dok_kerja_pct'] >= 90 ? 'spindo-hatched-emerald' : 'spindo-hatched-bar' }}"
                         style="width: {{ min(100, $kpi['dok_kerja_pct']) }}%"></div>
                </div>
                <p class="mt-2.5 text-[11px] text-neutral-500">
                    Master IK: <strong class="text-neutral-800 dark:text-neutral-200">{{ number_format($masterStats['ik']) }}</strong> • Lampiran/Form: <strong class="text-neutral-800 dark:text-neutral-200">{{ number_format($masterStats['lampiran'] + $masterStats['form']) }}</strong>
                </p>
            </div>

            {{-- Card 3: Daily Check Sheet --}}
            <div class="bento-card p-5 flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-neutral-500 dark:text-neutral-400">Daily Check Sheet</span>
                    <span class="w-8 h-8 rounded-2xl bg-amber-50 dark:bg-amber-950/50 text-amber-600 flex items-center justify-center">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg>
                    </span>
                </div>
                <div class="mt-2 flex items-baseline gap-2">
                    <span class="text-3xl font-extrabold tracking-tight">{{ number_format($kpi['daily_check_pct'], 1) }}%</span>
                    <span class="text-[11px] font-semibold {{ $kpi['daily_check_pct'] >= 90 ? 'text-emerald-600' : 'text-amber-600' }}">
                        {{ number_format($kpi['daily_check_sesuai']) }}/{{ number_format($kpi['daily_check_diaudit']) }}
                    </span>
                </div>
                <div class="mt-3 h-2.5 rounded-full spindo-hatched-track overflow-hidden">
                    <div class="h-full rounded-full {{ $kpi['daily_check_pct'] >= 90 ? 'spindo-hatched-emerald' : 'spindo-hatched-amber' }}"
                         style="width: {{ min(100, $kpi['daily_check_pct']) }}%"></div>
                </div>
                <p class="mt-2.5 text-[11px] text-neutral-500">
                    Master Check Sheet: <strong class="text-neutral-800 dark:text-neutral-200">{{ number_format($masterStats['daily']) }}</strong> dokumen
                </p>
            </div>

            {{-- Card 4: Temuan (O) & Tidak Ada (X) --}}
            <div class="rounded-3xl spindo-dark-gradient text-white p-5 shadow-md flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-neutral-300">Temuan Lapangan (O &amp; X)</span>
                    <a href="{{ route('temuan', ['scope' => $scope, 'month' => $selectedMonth]) }}" class="text-[11px] font-bold text-[#F87171] hover:underline">Detail →</a>
                </div>
                <div class="mt-2 flex items-baseline gap-3">
                    <span class="text-3xl font-extrabold">{{ number_format($kpi['temuan_o'] + $kpi['hilang_x']) }}</span>
                    <span class="text-[11px] text-neutral-400">Item butuh tindak lanjut</span>
                </div>
                <div class="mt-3 grid grid-cols-2 gap-2">
                    <div class="rounded-2xl bg-white/8 px-3 py-2 border border-white/10">
                        <span class="block text-[10px] text-amber-400 font-bold">O • REVISI/CATATAN</span>
                        <span class="text-base font-extrabold">{{ number_format($kpi['temuan_o']) }}</span>
                    </div>
                    <div class="rounded-2xl bg-white/8 px-3 py-2 border border-white/10">
                        <span class="block text-[10px] text-red-400 font-bold">X • TIDAK ADA</span>
                        <span class="text-base font-extrabold">{{ number_format($kpi['hilang_x']) }}</span>
                    </div>
                </div>
                <div class="mt-2.5 flex items-center justify-between text-[11px] text-neutral-400">
                    <span>Foto Bukti Drive: <strong class="text-white">{{ number_format($kpi['evidence_count']) }}</strong></span>
                    <span>Draft Aktif: <strong class="text-white">{{ number_format($kpi['draft_count']) }}</strong></span>
                </div>
            </div>
        </div>

        {{-- Row 2: Main Charts (Unit Compliance Bar + Monthly Trend Line) --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 mb-5">
            {{-- Unit Compliance Bar Chart --}}
            <div class="bento-card p-5 lg:col-span-7 flex flex-col">
                <div class="flex items-center justify-between gap-2 mb-4">
                    <div>
                        <h2 class="text-sm font-extrabold">Kepatuhan Per Mesin / Unit</h2>
                        <p class="text-[11px] text-neutral-500">Bar merah arsiran menandakan unit di bawah target 90% ({{ $selectedMonthLabel }})</p>
                    </div>
                    <a href="{{ route('mesin', ['scope' => $scope, 'month' => $month]) }}" class="px-3 py-1.5 rounded-full bg-neutral-100 dark:bg-white/10 text-[11px] font-bold hover:bg-[#ED1B24] hover:text-white transition">
                        Lihat Semua Mesin →
                    </a>
                </div>
                <div class="relative flex-1 min-h-[280px]">
                    <canvas id="unitComplianceChart"></canvas>
                </div>
            </div>

            {{-- Monthly Trend Chart --}}
            <div class="bento-card p-5 lg:col-span-5 flex flex-col">
                <div class="flex items-center justify-between gap-2 mb-4">
                    <div>
                        <h2 class="text-sm font-extrabold">Tren Kepatuhan Bulanan</h2>
                        <p class="text-[11px] text-neutral-500">Perbandingan Dokumen Kerja vs Daily Check</p>
                    </div>
                    <span class="px-2.5 py-1 rounded-full bg-red-50 dark:bg-red-950/40 text-[#ED1B24] text-[10px] font-bold">
                        {{ count($monthlyTrend) }} Bulan
                    </span>
                </div>
                <div class="relative flex-1 min-h-[280px]">
                    <canvas id="monthlyTrendChart"></canvas>
                </div>
            </div>
        </div>

        {{-- Row 3: Plant Kelompok Comparison Strip + Status Donut --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 mb-5">
            <div class="bento-card p-5 lg:col-span-8">
                <div class="flex items-center justify-between mb-3.5">
                    <div>
                        <h2 class="text-sm font-extrabold">Ringkasan Kepatuhan Seluruh Kelompok Plant</h2>
                        <p class="text-[11px] text-neutral-500">Klik kelompok untuk memfilter dashboard secara langsung</p>
                    </div>
                    <span class="text-[11px] text-neutral-500 font-semibold">{{ $selectedMonthLabel }}</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-3">
                    @foreach ($kelompokSummary as $ks)
                        <a href="{{ route('overview', ['scope' => $ks['kelompok'], 'month' => $month, 'kategori' => $kategori, 'mode' => $mode]) }}"
                           class="group rounded-2xl p-3.5 border transition {{ $scope === $ks['kelompok'] ? 'border-[#ED1B24] bg-red-50/60 dark:bg-red-950/20' : 'border-black/6 dark:border-white/8 bg-[#F8F9FA] dark:bg-white/[0.03] hover:border-[#ED1B24]/40' }}">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-extrabold truncate {{ $ks['is_tubing'] ? 'text-[#ED1B24]' : '' }}">{{ $ks['kelompok'] }}</span>
                                <span class="text-xs font-extrabold {{ $ks['compliance_pct'] >= 90 ? 'text-emerald-600' : ($ks['compliance_pct'] >= 75 ? 'text-amber-600' : 'text-[#ED1B24]') }}">
                                    {{ number_format($ks['compliance_pct'], 1) }}%
                                </span>
                            </div>
                            <div class="mt-2 h-2 rounded-full spindo-hatched-track overflow-hidden">
                                <div class="h-full rounded-full {{ $ks['compliance_pct'] >= 90 ? 'spindo-hatched-emerald' : 'spindo-hatched-bar' }}"
                                     style="width: {{ min(100, $ks['compliance_pct']) }}%"></div>
                            </div>
                            <div class="mt-2 flex items-center justify-between text-[10px] text-neutral-500 font-medium">
                                <span>IK: <strong class="text-neutral-800 dark:text-neutral-200">{{ number_format($ks['dok_kerja_pct'], 0) }}%</strong></span>
                                <span>DC: <strong class="text-neutral-800 dark:text-neutral-200">{{ number_format($ks['daily_check_pct'], 0) }}%</strong></span>
                                <span>{{ $ks['sesuai_v'] }}/{{ $ks['diaudit'] }}</span>
                            </div>
                        </a>
                    @endforeach
                </div>
            </div>

            {{-- Status Donut Card --}}
            <div class="bento-card p-5 lg:col-span-4 flex flex-col justify-between">
                <div>
                    <h2 class="text-sm font-extrabold">Komposisi Status Audit</h2>
                    <p class="text-[11px] text-neutral-500">Distribusi V (Sesuai), O (Temuan), X (Tidak Ada)</p>
                </div>
                <div class="relative my-3 h-[190px] flex items-center justify-center">
                    <canvas id="statusDonutChart"></canvas>
                </div>
                <div class="grid grid-cols-3 gap-2 text-center">
                    <div class="rounded-2xl bg-emerald-50 dark:bg-emerald-950/30 p-2">
                        <span class="block text-[10px] font-bold text-emerald-700 dark:text-emerald-400">V • Sesuai</span>
                        <span class="text-sm font-extrabold">{{ number_format($kpi['sesuai_v']) }}</span>
                    </div>
                    <div class="rounded-2xl bg-amber-50 dark:bg-amber-950/30 p-2">
                        <span class="block text-[10px] font-bold text-amber-700 dark:text-amber-400">O • Temuan</span>
                        <span class="text-sm font-extrabold">{{ number_format($kpi['temuan_o']) }}</span>
                    </div>
                    <div class="rounded-2xl bg-red-50 dark:bg-red-950/30 p-2">
                        <span class="block text-[10px] font-bold text-[#ED1B24]">X • Hilang</span>
                        <span class="text-sm font-extrabold">{{ number_format($kpi['hilang_x']) }}</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- Row 4: Recent Findings Action Table --}}
        <div class="bento-card p-5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-4">
                <div>
                    <h2 class="text-sm font-extrabold">Daftar Temuan Terbaru (Status O &amp; X)</h2>
                    <p class="text-[11px] text-neutral-500">Temuan revisi, 5R, dokumen hilang &amp; bukti foto Google Drive</p>
                </div>
                <a href="{{ route('temuan', ['scope' => $scope, 'month' => $selectedMonth, 'status' => 'findings']) }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full bg-[#111111] dark:bg-[#ED1B24] text-white text-xs font-bold self-start sm:self-auto">
                    Buka Semua Audit &amp; Temuan →
                </a>
            </div>
            <div class="overflow-x-auto spindo-scroll">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-neutral-100 dark:border-white/10 text-[11px] text-neutral-500 uppercase tracking-wider">
                            <th class="py-2.5 px-3">Bulan / Unit</th>
                            <th class="py-2.5 px-3">No &amp; Nama Dokumen</th>
                            <th class="py-2.5 px-3">Status</th>
                            <th class="py-2.5 px-3">Temuan / Catatan</th>
                            <th class="py-2.5 px-3">Auditor / PIC</th>
                            <th class="py-2.5 px-3 text-center whitespace-nowrap">Print IK</th>
                            <th class="py-2.5 px-3 text-center whitespace-nowrap">Lampiran</th>
                            <th class="py-2.5 px-3 text-right whitespace-nowrap">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral-100 dark:divide-white/5">
                        @forelse ($recentFindings as $f)
                            <tr class="hover:bg-neutral-50 dark:hover:bg-white/[0.02] transition">
                                <td class="py-3 px-3 whitespace-nowrap">
                                    <span class="font-bold text-neutral-900 dark:text-white">{{ $f->unit_dashboard }}</span>
                                    <span class="block text-[10px] text-neutral-500">{{ $f->kelompok }} • {{ $f->audit_month }}</span>
                                </td>
                                <td class="py-3 px-3 max-w-xs">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        @if (!empty($f->ik_file))
                                            <button type="button"
                                                onclick='window.openIkPreviewModal(@json($f->ik_file))'
                                                class="font-mono text-[11px] font-bold text-[#ED1B24] hover:underline cursor-pointer text-left">
                                                {{ $f->no_dokumen ?: '—' }}
                                            </button>
                                            <span class="px-1.5 py-0.5 rounded bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 text-[9px] font-extrabold">PDF Drive</span>
                                        @else
                                            <span class="font-mono text-[11px] font-bold text-[#ED1B24]">{{ $f->no_dokumen ?: '—' }}</span>
                                        @endif
                                    </div>
                                    <span class="block text-xs font-semibold truncate" title="{{ $f->nama_dokumen }}">{{ $f->nama_dokumen }}</span>
                                </td>
                                <td class="py-3 px-3 whitespace-nowrap">
                                    @if ($f->status === 'X')
                                        <span class="px-2.5 py-1 rounded-full bg-red-100 dark:bg-red-950/60 text-[#ED1B24] text-[10px] font-extrabold">X • Tidak Ada</span>
                                    @else
                                        <span class="px-2.5 py-1 rounded-full bg-amber-100 dark:bg-amber-950/60 text-amber-700 dark:text-amber-400 text-[10px] font-extrabold">O • Temuan</span>
                                    @endif
                                </td>
                                <td class="py-3 px-3 max-w-sm">
                                    <p class="text-xs text-neutral-700 dark:text-neutral-300 line-clamp-2">{{ $f->temuan ?: ($f->keterangan ?: '—') }}</p>
                                </td>
                                <td class="py-3 px-3 whitespace-nowrap text-[11px] text-neutral-500">
                                    <div>{{ $f->auditor ?: '-' }}</div>
                                    <div class="text-[10px]">PIC: {{ $f->pic ?: '-' }}</div>
                                </td>
                                <td class="py-3 px-3 text-center whitespace-nowrap">
                                    @if (!empty($f->ik_file))
                                        <button type="button"
                                            onclick='window.printIkDirect(@json($f->ik_file), this)'
                                            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-full spindo-red-gradient text-white hover:opacity-95 text-[11px] font-extrabold shadow-xs transition cursor-pointer">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6z"/></svg>
                                            <span>Print IK</span>
                                        </button>
                                    @else
                                        <span class="text-[11px] text-neutral-400">—</span>
                                    @endif
                                </td>
                                <td class="py-3 px-3 text-center whitespace-nowrap">
                                    @if ($f->evidence_url)
                                        <button type="button"
                                            onclick='window.openEvidenceModal(@json($f->evidence_url), @json($f->evidence_file_id), @json(($f->no_dokumen ?: $f->nama_dokumen)." — ".$f->unit_dashboard), @json($f->temuan))'
                                            class="px-3 py-1.5 rounded-full bg-red-50 dark:bg-red-950/50 text-[#ED1B24] hover:bg-[#ED1B24] hover:text-white text-[11px] font-bold transition cursor-pointer">
                                            Lihat Foto
                                        </button>
                                    @else
                                        <span class="text-[11px] text-neutral-400">—</span>
                                    @endif
                                </td>
                                <td class="py-3 px-3 text-right whitespace-nowrap">
                                    <a href="{{ route('temuan', ['scope' => $f->kelompok, 'unit' => $f->unit_dashboard, 'month' => $f->audit_month, 'status' => 'all', 'edit' => $f->id]) }}"
                                       class="inline-flex items-center px-3 py-1.5 rounded-full bg-neutral-100 dark:bg-white/10 text-neutral-700 dark:text-neutral-200 hover:bg-[#111111] hover:text-white dark:hover:bg-[#ED1B24] text-[11px] font-bold transition">
                                        Edit
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="py-8 text-center text-neutral-500">Tidak ada temuan O/X pada filter ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection

@if (!$empty)
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const unitData = @json($unitBreakdown);
    const trendData = @json($monthlyTrend);
    const kpiData = @json($kpi);

    let unitChart, trendChart, donutChart;

    function buildCharts() {
        const isDark = document.documentElement.classList.contains('dark');
        const gridColor = isDark ? 'rgba(255,255,255,0.08)' : 'rgba(17,17,17,0.06)';
        const tickColor = isDark ? '#A1A1AA' : '#52525B';

        // 1. Unit Compliance Bar Chart
        const uEl = document.getElementById('unitComplianceChart');
        if (uEl) {
            if (unitChart) unitChart.destroy();
            const ctx = uEl.getContext('2d');
            const hatchedRed = window.createSpindoHatchedPattern(ctx, '#ED1B24', '#FCA5A5');
            const displayUnits = unitData.slice(0, 18);

            const barValueLabelsPlugin = {
                id: 'barValueLabels',
                afterDatasetsDraw(chart) {
                    const { ctx: c } = chart;
                    const meta = chart.getDatasetMeta(0);
                    if (!meta || !meta.data) return;

                    c.save();
                    c.font = '700 11px "Plus Jakarta Sans", ui-sans-serif, system-ui, sans-serif';
                    c.textAlign = 'center';
                    c.textBaseline = 'bottom';
                    c.lineJoin = 'round';
                    c.lineWidth = 3;
                    c.strokeStyle = isDark ? '#14161A' : '#FFFFFF';

                    meta.data.forEach((bar, i) => {
                        const u = displayUnits[i];
                        if (!u) return;
                        const isUnaudited = Number(u.diaudit) === 0;
                        const val = Number(u.compliance_pct || 0);
                        const label = isUnaudited
                            ? '—'
                            : (Number.isInteger(val) ? `${val}%` : `${val.toFixed(1)}%`);

                        const x = bar.x;
                        const y = Math.min(bar.y - 6, chart.chartArea.bottom - 6);

                        if (isUnaudited) {
                            c.fillStyle = isDark ? '#71717A' : '#9CA3AF';
                        } else if (val < 90) {
                            c.fillStyle = isDark ? '#F87171' : '#ED1B24';
                        } else {
                            c.fillStyle = isDark ? '#34D399' : '#111111';
                        }

                        c.strokeText(label, x, y);
                        c.fillText(label, x, y);
                    });
                    c.restore();
                },
            };

            unitChart = new window.Chart(ctx, {
                type: 'bar',
                data: {
                    labels: displayUnits.map(u => u.unit),
                    datasets: [{
                        label: 'Compliance (%)',
                        data: displayUnits.map(u => u.compliance_pct),
                        backgroundColor: displayUnits.map(u => u.compliance_pct < 90 ? hatchedRed : (isDark ? '#10B981' : '#111111')),
                        borderRadius: 10,
                        borderSkipped: false,
                        maxBarThickness: 32,
                    }],
                },
                plugins: [barValueLabelsPlugin],
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    layout: {
                        padding: { top: 22 },
                    },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: (item) => {
                                    const u = displayUnits[item.dataIndex];
                                    return ` ${u.compliance_pct}% (${u.sesuai_v}/${u.diaudit} sesuai • O:${u.temuan_o} X:${u.hilang_x})`;
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            max: 100,
                            grid: { color: gridColor },
                            ticks: { color: tickColor, callback: v => v + '%', font: { size: 11 } },
                        },
                        x: {
                            grid: { display: false },
                            ticks: { color: tickColor, font: { size: 11, weight: '600' } },
                        }
                    }
                }
            });
        }

        // 2. Monthly Trend Chart
        const tEl = document.getElementById('monthlyTrendChart');
        if (tEl) {
            if (trendChart) trendChart.destroy();
            trendChart = new window.Chart(tEl.getContext('2d'), {
                type: 'line',
                data: {
                    labels: trendData.map(t => t.label),
                    datasets: [
                        {
                            label: 'Dokumen Kerja (%)',
                            data: trendData.map(t => t.dok_kerja_pct),
                            borderColor: '#ED1B24',
                            backgroundColor: 'rgba(237, 27, 36, 0.12)',
                            fill: true,
                            tension: 0.35,
                            borderWidth: 2.5,
                            pointRadius: 4,
                            pointBackgroundColor: '#ED1B24',
                        },
                        {
                            label: 'Daily Check (%)',
                            data: trendData.map(t => t.daily_check_pct),
                            borderColor: isDark ? '#F59E0B' : '#111111',
                            backgroundColor: 'transparent',
                            borderDash: [5, 4],
                            tension: 0.35,
                            borderWidth: 2.2,
                            pointRadius: 4,
                            pointBackgroundColor: isDark ? '#F59E0B' : '#111111',
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: { color: tickColor, usePointStyle: true, boxWidth: 8, font: { size: 11, weight: '600' } }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            max: 100,
                            grid: { color: gridColor },
                            ticks: { color: tickColor, callback: v => v + '%', font: { size: 11 } },
                        },
                        x: {
                            grid: { display: false },
                            ticks: { color: tickColor, font: { size: 11, weight: '600' } },
                        }
                    }
                }
            });
        }

        // 3. Status Donut Chart
        const dEl = document.getElementById('statusDonutChart');
        if (dEl) {
            if (donutChart) donutChart.destroy();
            donutChart = new window.Chart(dEl.getContext('2d'), {
                type: 'doughnut',
                data: {
                    labels: ['Sesuai (V)', 'Temuan (O)', 'Tidak Ada (X)'],
                    datasets: [{
                        data: [kpiData.sesuai_v, kpiData.temuan_o, kpiData.hilang_x],
                        backgroundColor: ['#10B981', '#F59E0B', '#ED1B24'],
                        borderWidth: 0,
                        hoverOffset: 6,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '70%',
                    plugins: {
                        legend: { display: false }
                    }
                }
            });
        }
    }

    buildCharts();
    window.addEventListener('spindo-theme-changed', buildCharts);
});
</script>
@endpush
@endif
