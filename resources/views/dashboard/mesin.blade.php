@extends('layouts.app')

@section('title', 'Kepatuhan Per Mesin')

@section('content')
    <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3 mb-5">
        <div>
            <span class="text-[11px] font-bold text-[#ED1B24] uppercase tracking-wider">Unit Breakdown</span>
            <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight">Kepatuhan Per Mesin &amp; Kelompok</h1>
        </div>

        <form method="GET" action="{{ route('mesin') }}" class="flex flex-wrap items-center gap-2">
            <div class="flex items-center gap-1 p-1 rounded-full bg-white dark:bg-[#14161A] border border-black/5 dark:border-white/10">
                @foreach (['tubing' => 'Tubing Focus', 'all' => 'Semua Kelompok'] as $sk => $sl)
                    <a href="{{ route('mesin', ['scope' => $sk, 'month' => $month, 'kategori' => $kategori, 'mode' => $mode]) }}"
                       class="px-3 py-1.5 rounded-full text-[11px] font-bold transition {{ $scope === $sk ? 'bg-[#111111] dark:bg-[#ED1B24] text-white' : 'text-neutral-600 dark:text-neutral-300 hover:bg-neutral-100 dark:hover:bg-white/10' }}">
                        {{ $sl }}
                    </a>
                @endforeach
            </div>
            <input type="hidden" name="scope" value="{{ $scope }}">
            <select name="month" onchange="this.form.submit()" class="spindo-input font-semibold cursor-pointer">
                <option value="latest" @selected($month === 'latest')>Bulan Terbaru ({{ $selectedMonth }})</option>
                <option value="all" @selected($month === 'all')>Semua Bulan</option>
                @foreach ($months as $m)
                    <option value="{{ $m }}" @selected($month === $m)>{{ $m }}</option>
                @endforeach
            </select>
            <select name="kategori" onchange="this.form.submit()" class="spindo-input font-semibold cursor-pointer">
                <option value="all" @selected($kategori === 'all')>Semua Kategori</option>
                <option value="Dokumen Kerja" @selected($kategori === 'Dokumen Kerja')>Dokumen Kerja</option>
                <option value="Daily Check" @selected($kategori === 'Daily Check')>Daily Check</option>
            </select>
            <select name="mode" onchange="this.form.submit()" class="spindo-input font-semibold cursor-pointer">
                <option value="effective" @selected($mode === 'effective')>Effective (Override)</option>
                <option value="raw" @selected($mode === 'raw')>Raw Audit</option>
            </select>
        </form>
    </div>

    <div class="space-y-6">
        @forelse ($groupedUnits as $kelompok => $units)
            @php
                $kAud = array_sum(array_column($units, 'diaudit'));
                $kSes = array_sum(array_column($units, 'sesuai_v'));
                $kPct = $kAud > 0 ? round(($kSes / $kAud) * 100, 1) : 0.0;
            @endphp
            <section class="bento-card p-5">
                <div class="flex flex-wrap items-center justify-between gap-2 pb-4 mb-4 border-b border-neutral-100 dark:border-white/10">
                    <div class="flex items-center gap-2.5">
                        <span class="w-2.5 h-7 rounded-full {{ str_contains(strtolower($kelompok), 'tubing') ? 'bg-[#ED1B24]' : 'bg-[#111111] dark:bg-white/40' }}"></span>
                        <div>
                            <h2 class="text-base font-extrabold">{{ $kelompok }}</h2>
                            <p class="text-[11px] text-neutral-500">{{ count($units) }} Unit Mesin • {{ $selectedMonthLabel }}</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-3">
                        <div class="text-right">
                            <span class="block text-[10px] font-bold text-neutral-500 uppercase">Compliance Area</span>
                            <span class="text-lg font-extrabold {{ $kPct >= 90 ? 'text-emerald-600' : 'text-[#ED1B24]' }}">{{ number_format($kPct, 1) }}%</span>
                        </div>
                        <span class="px-3 py-1 rounded-full bg-neutral-100 dark:bg-white/10 text-xs font-bold">{{ $kSes }} / {{ $kAud }}</span>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3.5">
                    @foreach ($units as $u)
                        <div class="rounded-2xl p-4 bg-[#F8F9FA] dark:bg-white/[0.03] border border-black/5 dark:border-white/8 flex flex-col justify-between hover:border-[#ED1B24]/40 transition">
                            <div>
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <h3 class="text-sm font-extrabold">{{ $u['unit'] }}</h3>
                                        <span class="text-[10px] text-neutral-500">Master: {{ $u['master_count'] }} dok</span>
                                    </div>
                                    <span class="px-2.5 py-1 rounded-full text-xs font-extrabold {{ $u['compliance_pct'] >= 90 ? 'bg-emerald-100 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-400' : ($u['compliance_pct'] >= 75 ? 'bg-amber-100 dark:bg-amber-950/60 text-amber-700 dark:text-amber-400' : 'bg-red-100 dark:bg-red-950/60 text-[#ED1B24]') }}">
                                        {{ number_format($u['compliance_pct'], 1) }}%
                                    </span>
                                </div>

                                <div class="mt-3 h-2.5 rounded-full spindo-hatched-track overflow-hidden">
                                    <div class="h-full rounded-full {{ $u['compliance_pct'] >= 90 ? 'spindo-hatched-emerald' : 'spindo-hatched-bar' }}"
                                         style="width: {{ min(100, $u['compliance_pct']) }}%"></div>
                                </div>

                                <div class="mt-3 grid grid-cols-3 gap-1.5 text-center text-[11px]">
                                    <div class="rounded-xl bg-white dark:bg-white/5 py-1.5 border border-black/5 dark:border-white/5">
                                        <span class="block text-[9px] text-emerald-600 font-bold">V</span>
                                        <span class="font-extrabold">{{ $u['sesuai_v'] }}</span>
                                    </div>
                                    <div class="rounded-xl bg-white dark:bg-white/5 py-1.5 border border-black/5 dark:border-white/5">
                                        <span class="block text-[9px] text-amber-600 font-bold">O</span>
                                        <span class="font-extrabold">{{ $u['temuan_o'] }}</span>
                                    </div>
                                    <div class="rounded-xl bg-white dark:bg-white/5 py-1.5 border border-black/5 dark:border-white/5">
                                        <span class="block text-[9px] text-[#ED1B24] font-bold">X</span>
                                        <span class="font-extrabold">{{ $u['hilang_x'] }}</span>
                                    </div>
                                </div>
                            </div>

                            <div class="mt-3.5 pt-3 border-t border-black/5 dark:border-white/8 flex items-center justify-between gap-2 text-[11px] font-bold">
                                <a href="{{ route('temuan', ['scope' => $u['kelompok'], 'unit' => $u['unit'], 'month' => $selectedMonth, 'status' => 'findings']) }}"
                                   class="text-[#ED1B24] hover:underline">Lihat Temuan →</a>
                                <a href="{{ route('master', ['scope' => $u['kelompok'], 'unit' => $u['unit']]) }}"
                                   class="text-neutral-600 dark:text-neutral-300 hover:underline">Master IK</a>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @empty
            <div class="bento-card p-10 text-center text-xs text-neutral-500">Belum ada data unit. Silakan jalankan Sinkronisasi terlebih dahulu.</div>
        @endforelse
    </div>
@endsection
