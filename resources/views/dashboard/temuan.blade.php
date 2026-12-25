@extends('layouts.app')

@section('title', 'Audit & Temuan Lapangan')

@section('content')
    <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3 mb-5">
        <div>
            <span class="text-[11px] font-bold text-[#ED1B24] uppercase tracking-wider">Field Audit Log</span>
            <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight">Audit &amp; Temuan Lapangan</h1>
        </div>

        <form method="GET" action="{{ route('temuan') }}" class="flex flex-wrap items-center gap-2">
            <select name="scope" onchange="this.form.submit()" class="spindo-input font-semibold cursor-pointer">
                <option value="tubing" @selected($scope === 'tubing')>Tubing Focus (Eksisting + Ekspansi)</option>
                <option value="all" @selected($scope === 'all')>Semua Kelompok</option>
                @foreach ($kelompokList as $k)
                    <option value="{{ $k }}" @selected($scope === $k)>{{ $k }}</option>
                @endforeach
            </select>
            <select name="month" onchange="this.form.submit()" class="spindo-input font-semibold cursor-pointer">
                <option value="all" @selected($month === 'all')>Semua Bulan</option>
                @foreach ($months as $m)
                    <option value="{{ $m }}" @selected($month === $m)>{{ $m }}</option>
                @endforeach
            </select>
            <select name="unit" onchange="this.form.submit()" class="spindo-input font-semibold cursor-pointer">
                <option value="">Semua Unit</option>
                @foreach ($units as $u)
                    <option value="{{ $u }}" @selected($unit === $u)>{{ $u }}</option>
                @endforeach
            </select>
            <select name="status" onchange="this.form.submit()" class="spindo-input font-semibold cursor-pointer">
                <option value="findings" @selected($status === 'findings')>Temuan (O &amp; X)</option>
                <option value="O" @selected($status === 'O')>O • Revisi / Catatan</option>
                <option value="X" @selected($status === 'X')>X • Tidak Ada</option>
                <option value="V" @selected($status === 'V')>V • Sesuai</option>
                <option value="all" @selected($status === 'all')>Semua Status</option>
            </select>
        </form>
    </div>

    {{-- Summary Strip --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-5">
        <div class="bento-card p-4">
            <span class="text-[11px] font-bold text-emerald-600">V • SESUAI</span>
            <p class="text-2xl font-extrabold mt-1">{{ number_format($counts['v']) }}</p>
        </div>
        <div class="bento-card p-4">
            <span class="text-[11px] font-bold text-amber-600">O • TEMUAN / REVISI</span>
            <p class="text-2xl font-extrabold mt-1">{{ number_format($counts['o']) }}</p>
        </div>
        <div class="bento-card p-4">
            <span class="text-[11px] font-bold text-[#ED1B24]">X • TIDAK ADA</span>
            <p class="text-2xl font-extrabold mt-1">{{ number_format($counts['x']) }}</p>
        </div>
        <div class="bento-card p-4">
            <span class="text-[11px] font-bold text-neutral-500">FOTO BUKTI DRIVE</span>
            <p class="text-2xl font-extrabold mt-1">{{ number_format($counts['ev']) }}</p>
        </div>
    </div>

    {{-- Searchable DataTable --}}
    <div class="bento-card p-5"
         x-data="spindoTable({
            rows: @js($rows),
            searchKeys: ['audit_id','unit','kelompok','no_dok','nama_dok','pic','temuan','keterangan','auditor','lokasi'],
            defaultPerPage: 20,
         })">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
            <div class="relative flex-1 max-w-md">
                <input type="text" x-model="q" placeholder="Cari No Dokumen, Nama IK, Temuan, PIC, Auditor..."
                       class="spindo-input w-full pl-9">
                <svg class="w-4 h-4 text-neutral-400 absolute left-3 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
            </div>
            <div class="flex items-center gap-2 text-xs text-neutral-500">
                <span>Menampilkan <strong class="text-neutral-900 dark:text-white" x-text="startIndex + '–' + endIndex"></strong> dari <strong class="text-neutral-900 dark:text-white" x-text="filteredCount"></strong> baris</span>
                <select x-model="perPage" @change="page = 1" class="spindo-input py-1.5 text-xs font-semibold cursor-pointer">
                    <option value="15">15 / hal</option>
                    <option value="20">20 / hal</option>
                    <option value="50">50 / hal</option>
                    <option value="100">100 / hal</option>
                </select>
            </div>
        </div>

        <div class="overflow-x-auto spindo-scroll">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-neutral-100 dark:border-white/10 text-[11px] text-neutral-500 uppercase">
                        <th class="py-2.5 px-3 cursor-pointer" @click="toggleSort('bulan')">Bulan <span x-text="sortIcon('bulan')"></span></th>
                        <th class="py-2.5 px-3 cursor-pointer" @click="toggleSort('unit')">Unit / Area <span x-text="sortIcon('unit')"></span></th>
                        <th class="py-2.5 px-3 cursor-pointer" @click="toggleSort('no_dok')">Dokumen <span x-text="sortIcon('no_dok')"></span></th>
                        <th class="py-2.5 px-3 cursor-pointer" @click="toggleSort('status')">Status <span x-text="sortIcon('status')"></span></th>
                        <th class="py-2.5 px-3">Temuan &amp; Catatan</th>
                        <th class="py-2.5 px-3">PIC / Auditor</th>
                        <th class="py-2.5 px-3 text-right">Bukti</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-100 dark:divide-white/5">
                    <template x-for="r in pageItems" :key="r.id">
                        <tr class="hover:bg-neutral-50 dark:hover:bg-white/[0.02] transition">
                            <td class="py-3 px-3 whitespace-nowrap">
                                <span class="font-bold" x-text="r.bulan || '—'"></span>
                                <span class="block text-[10px] text-neutral-500" x-text="r.waktu"></span>
                            </td>
                            <td class="py-3 px-3 whitespace-nowrap">
                                <span class="font-bold text-neutral-900 dark:text-white" x-text="r.unit"></span>
                                <span class="block text-[10px] text-neutral-500" x-text="r.kelompok"></span>
                            </td>
                            <td class="py-3 px-3 max-w-xs">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-mono text-[11px] font-bold text-[#ED1B24]" x-text="r.no_dok"></span>
                                    <span class="px-1.5 py-0.5 rounded bg-neutral-100 dark:bg-white/10 text-[9px] font-bold" x-text="'Rev ' + r.rev"></span>
                                </div>
                                <span class="block font-semibold truncate" :title="r.nama_dok" x-text="r.nama_dok"></span>
                                <span class="block text-[10px] text-neutral-500" x-text="r.jenis"></span>
                            </td>
                            <td class="py-3 px-3 whitespace-nowrap">
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-extrabold"
                                      :class="r.status === 'V' ? 'bg-emerald-100 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-400' : (r.status === 'O' ? 'bg-amber-100 dark:bg-amber-950/60 text-amber-700 dark:text-amber-400' : (r.status === 'X' ? 'bg-red-100 dark:bg-red-950/60 text-[#ED1B24]' : 'bg-neutral-100 text-neutral-500'))"
                                      x-text="r.status === 'V' ? 'V • Sesuai' : (r.status === 'O' ? 'O • Temuan' : (r.status === 'X' ? 'X • Tidak Ada' : 'Belum Cek'))"></span>
                            </td>
                            <td class="py-3 px-3 max-w-sm">
                                <p class="text-xs font-medium text-neutral-800 dark:text-neutral-200 whitespace-pre-line" x-text="r.temuan || '—'"></p>
                                <p class="text-[10px] text-neutral-500 mt-0.5" x-show="r.keterangan" x-text="'Ket: ' + r.keterangan"></p>
                            </td>
                            <td class="py-3 px-3 whitespace-nowrap text-[11px] text-neutral-500">
                                <div>PIC: <strong class="text-neutral-700 dark:text-neutral-300" x-text="r.pic"></strong></div>
                                <div>Aud: <span x-text="r.auditor"></span></div>
                            </td>
                            <td class="py-3 px-3 text-right whitespace-nowrap">
                                <template x-if="r.evidence_url">
                                    <button type="button"
                                        @click="window.openEvidenceModal(r.evidence_url, r.evidence_file_id, r.no_dok + ' — ' + r.unit, r.temuan)"
                                        class="px-3 py-1.5 rounded-full bg-red-50 dark:bg-red-950/50 text-[#ED1B24] hover:bg-[#ED1B24] hover:text-white text-[11px] font-bold transition cursor-pointer">
                                        Lihat Foto
                                    </button>
                                </template>
                                <template x-if="!r.evidence_url">
                                    <span class="text-neutral-400">—</span>
                                </template>
                            </td>
                        </tr>
                    </template>
                    <tr x-show="pageItems.length === 0">
                        <td colspan="7" class="py-10 text-center text-neutral-500">Tidak ada data audit yang cocok dengan filter.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        <div class="mt-4 pt-4 border-t border-neutral-100 dark:border-white/10 flex flex-wrap items-center justify-between gap-3 text-xs">
            <span class="text-neutral-500">Halaman <strong x-text="safePage"></strong> dari <strong x-text="totalPages"></strong></span>
            <div class="flex items-center gap-1">
                <button type="button" @click="prevPage()" :disabled="safePage <= 1"
                        class="px-3 py-1.5 rounded-full bg-neutral-100 dark:bg-white/10 font-bold disabled:opacity-40 cursor-pointer">Prev</button>
                <template x-for="(p, i) in pageNumbers" :key="i">
                    <button type="button" @click="goTo(p)" :disabled="p === '...'"
                            class="w-8 h-8 rounded-full font-bold text-xs transition cursor-pointer"
                            :class="p === safePage ? 'bg-[#ED1B24] text-white' : 'hover:bg-neutral-100 dark:hover:bg-white/10'"
                            x-text="p"></button>
                </template>
                <button type="button" @click="nextPage()" :disabled="safePage >= totalPages"
                        class="px-3 py-1.5 rounded-full bg-neutral-100 dark:bg-white/10 font-bold disabled:opacity-40 cursor-pointer">Next</button>
            </div>
        </div>
    </div>
@endsection
