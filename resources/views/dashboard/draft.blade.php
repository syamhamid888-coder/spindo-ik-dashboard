@extends('layouts.app')

@section('title', 'Draft Audit Aktif')

@section('content')
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-5">
        <div>
            <span class="text-[11px] font-bold text-[#ED1B24] uppercase tracking-wider">In-Progress Audits</span>
            <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight">Draft Audit Aktif (Sheet Draft)</h1>
        </div>

        <form method="GET" action="{{ route('draft') }}" class="flex items-center gap-2">
            <select name="scope" onchange="this.form.submit()" class="spindo-input font-semibold cursor-pointer">
                <option value="all" @selected($scope === 'all')>Semua Kelompok ({{ count($drafts) }})</option>
                <option value="tubing" @selected($scope === 'tubing')>Tubing Focus</option>
                @foreach ($kelompokList as $k)
                    <option value="{{ $k }}" @selected($scope === $k)>{{ $k }}</option>
                @endforeach
            </select>
        </form>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        @forelse ($drafts as $d)
            @php
                $total = max(1, (int) $d->total_items);
                $pct = round(($d->count_v / $total) * 100, 1);
            @endphp
            <div class="bento-card p-5 flex flex-col justify-between" x-data="{ expanded: false }">
                <div>
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <span class="text-[10px] font-bold text-[#ED1B24] uppercase">{{ $d->kelompok }}</span>
                            <h2 class="text-base font-extrabold">{{ $d->unit_dashboard }}</h2>
                            <p class="text-[11px] text-neutral-500 font-mono mt-0.5">{{ $d->audit_id }}</p>
                        </div>
                        <span class="px-2.5 py-1 rounded-full text-xs font-extrabold {{ $pct >= 90 ? 'bg-emerald-100 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-400' : 'bg-red-100 dark:bg-red-950/60 text-[#ED1B24]' }}">
                            {{ $pct }}%
                        </span>
                    </div>

                    <div class="mt-3 h-2.5 rounded-full spindo-hatched-track overflow-hidden">
                        <div class="h-full rounded-full {{ $pct >= 90 ? 'spindo-hatched-emerald' : 'spindo-hatched-bar' }}" style="width: {{ min(100, $pct) }}%"></div>
                    </div>

                    <div class="mt-3 grid grid-cols-4 gap-1.5 text-center text-[11px]">
                        <div class="rounded-xl bg-[#F8F9FA] dark:bg-white/5 py-1.5"><span class="block text-[9px] text-neutral-500 font-bold">TOTAL</span><strong class="font-extrabold">{{ $d->total_items }}</strong></div>
                        <div class="rounded-xl bg-emerald-50 dark:bg-emerald-950/30 py-1.5"><span class="block text-[9px] text-emerald-600 font-bold">V</span><strong class="font-extrabold">{{ $d->count_v }}</strong></div>
                        <div class="rounded-xl bg-amber-50 dark:bg-amber-950/30 py-1.5"><span class="block text-[9px] text-amber-600 font-bold">O</span><strong class="font-extrabold">{{ $d->count_o }}</strong></div>
                        <div class="rounded-xl bg-red-50 dark:bg-red-950/30 py-1.5"><span class="block text-[9px] text-[#ED1B24] font-bold">X</span><strong class="font-extrabold">{{ $d->count_x }}</strong></div>
                    </div>

                    <div class="mt-3 flex items-center justify-between text-[11px] text-neutral-500">
                        <span>Auditor: <strong class="text-neutral-800 dark:text-neutral-200">{{ $d->auditor ?: '-' }}</strong></span>
                        <span>{{ $d->updated_at_text }}</span>
                    </div>
                </div>

                <div class="mt-4 pt-3 border-t border-neutral-100 dark:border-white/10">
                    <button type="button" @click="expanded = !expanded"
                            class="w-full py-2 rounded-full bg-neutral-100 dark:bg-white/10 hover:bg-[#111111] hover:text-white dark:hover:bg-[#ED1B24] text-xs font-bold transition cursor-pointer">
                        <span x-text="expanded ? 'Tutup Rincian Item ▲' : 'Lihat {{ count($d->items) }} Item Draft ▼'"></span>
                    </button>

                    <div x-show="expanded" x-cloak class="mt-3 max-h-72 overflow-y-auto spindo-scroll space-y-2 pr-1">
                        @foreach ($d->items as $it)
                            @php
                                $st = strtoupper(trim($it['status'] ?? ''));
                                $evUrl = $it['evidence'] ?? '';
                                $evId = $it['evidenceId'] ?? '';
                                if ($evId === '' && preg_match('#/d/([a-zA-Z0-9_-]{10,})#', $evUrl, $m)) { $evId = $m[1]; }
                            @endphp
                            <div class="rounded-xl p-2.5 bg-[#F8F9FA] dark:bg-white/[0.04] border border-black/5 dark:border-white/5 text-[11px]">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <span class="font-mono text-[10px] font-bold text-[#ED1B24]">{{ $it['noDok'] ?? '—' }}</span>
                                        <p class="font-semibold text-neutral-800 dark:text-neutral-200">{{ $it['nama'] ?? '-' }}</p>
                                    </div>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold shrink-0 {{ $st === 'V' ? 'bg-emerald-100 text-emerald-700' : ($st === 'O' ? 'bg-amber-100 text-amber-700' : 'bg-red-100 text-[#ED1B24]') }}">
                                        {{ $st ?: '-' }}
                                    </span>
                                </div>
                                @if (!empty($it['temuan']))
                                    <p class="mt-1 text-amber-700 dark:text-amber-400 font-medium">Temuan: {{ $it['temuan'] }}</p>
                                @endif
                                <div class="mt-1.5 flex flex-wrap items-center gap-2">
                                    @if (!empty($it['ik_file']))
                                        <button type="button"
                                            onclick='window.printIkDirect(@json($it["ik_file"]), this)'
                                            class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full spindo-red-gradient text-white text-[10px] font-extrabold cursor-pointer">
                                            Print IK
                                        </button>
                                        <button type="button"
                                            onclick='window.openIkPreviewModal(@json($it["ik_file"]))'
                                            class="text-[10px] font-bold text-emerald-700 dark:text-emerald-400 hover:underline cursor-pointer">
                                            Preview PDF ↗
                                        </button>
                                    @endif
                                    @if (!empty($evUrl))
                                        <button type="button"
                                            onclick='window.openEvidenceModal(@json($evUrl), @json($evId), @json(($it["noDok"] ?? $it["nama"] ?? "Draft")." — ".$d->unit_dashboard), @json($it["temuan"] ?? ""))'
                                            class="text-[10px] font-bold text-[#ED1B24] hover:underline cursor-pointer">
                                            Lihat Bukti Foto ↗
                                        </button>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @empty
            <div class="bento-card p-10 text-center text-xs text-neutral-500 col-span-full">Belum ada draft audit yang tersinkronisasi.</div>
        @endforelse
    </div>
@endsection
