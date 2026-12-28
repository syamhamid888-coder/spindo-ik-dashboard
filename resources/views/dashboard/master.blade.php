@extends('layouts.app')

@section('title', 'Master Dokumen IK')

@section('content')
    <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3 mb-5">
        <div>
            <span class="text-[11px] font-bold text-[#ED1B24] uppercase tracking-wider">Document Registry</span>
            <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight">Master Dokumen IK &amp; Daily Check</h1>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <form method="GET" action="{{ route('master') }}" class="flex flex-wrap items-center gap-2">
                <select name="scope" onchange="this.form.submit()" class="spindo-input font-semibold cursor-pointer">
                    <option value="tubing" @selected($scope === 'tubing')>Tubing Focus</option>
                    <option value="all" @selected($scope === 'all')>Semua Kelompok</option>
                    @foreach ($kelompokList as $k)
                        <option value="{{ $k }}" @selected($scope === $k)>{{ $k }}</option>
                    @endforeach
                </select>
                <select name="unit" onchange="this.form.submit()" class="spindo-input font-semibold cursor-pointer">
                    <option value="">Semua Unit</option>
                    @foreach ($units as $u)
                        <option value="{{ $u }}" @selected($unit === $u)>{{ $u }}</option>
                    @endforeach
                </select>
                <select name="jenis" onchange="this.form.submit()" class="spindo-input font-semibold cursor-pointer">
                    <option value="">Semua Jenis Dokumen</option>
                    @foreach ($jenisList as $j)
                        <option value="{{ $j }}" @selected($jenis === $j)>{{ $j }}</option>
                    @endforeach
                </select>
            </form>
            <a href="{{ $ikDriveFolderUrl ?? config('spindo.ik_drive_folder_url') }}" target="_blank" rel="noopener noreferrer"
               class="inline-flex items-center gap-1.5 px-4 py-2 rounded-full bg-white dark:bg-[#14161A] border border-black/8 dark:border-white/10 hover:border-emerald-500/60 text-xs font-bold transition shadow-xs">
                <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                <span>Folder IK Drive ({{ $ikMatchedCount ?? 0 }} cocok) ↗</span>
            </a>
            <a href="{{ route('master.export', ['scope' => $scope, 'unit' => $unit, 'jenis' => $jenis]) }}"
               class="px-4 py-2 rounded-full bg-[#111111] dark:bg-white dark:text-[#111111] text-white text-xs font-bold hover:opacity-90 transition">
                Export CSV ↓
            </a>
        </div>
    </div>

    <div class="bento-card p-5"
         x-data="spindoTable({
            rows: @js($rows),
            searchKeys: ['kelompok','unit','mesin','jenis','no_dok','nama_dok','pic','lokasi'],
            filters: { has_ik_file: '' },
            defaultPerPage: 20,
         })">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
            <div class="flex flex-wrap items-center gap-2 flex-1">
                <div class="relative flex-1 min-w-[220px] max-w-md">
                    <input type="text" x-model="q" placeholder="Cari No Dokumen, Nama IK, Mesin, PIC, Lokasi..."
                           class="spindo-input w-full pl-9">
                    <svg class="w-4 h-4 text-neutral-400 absolute left-3 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                </div>
                <select x-model="filters.has_ik_file" @change="page = 1" class="spindo-input py-1.5 text-xs font-semibold cursor-pointer">
                    <option value="">Semua Status Drive IK</option>
                    <option value="yes">Siap Print IK (Tersedia di Drive)</option>
                    <option value="no">Belum Ada File di Drive</option>
                </select>
            </div>
            <div class="flex items-center gap-2 text-xs text-neutral-500">
                <span>Total: <strong class="text-neutral-900 dark:text-white" x-text="filteredCount"></strong> dokumen</span>
                <select x-model="perPage" @change="page = 1" class="spindo-input py-1.5 text-xs font-semibold cursor-pointer">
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
                        <th class="py-2.5 px-3 cursor-pointer" @click="toggleSort('unit')">Unit / Kelompok <span x-text="sortIcon('unit')"></span></th>
                        <th class="py-2.5 px-3 cursor-pointer" @click="toggleSort('jenis')">Jenis <span x-text="sortIcon('jenis')"></span></th>
                        <th class="py-2.5 px-3 cursor-pointer" @click="toggleSort('no_dok')">No Dokumen <span x-text="sortIcon('no_dok')"></span></th>
                        <th class="py-2.5 px-3 cursor-pointer" @click="toggleSort('nama_dok')">Nama Dokumen <span x-text="sortIcon('nama_dok')"></span></th>
                        <th class="py-2.5 px-3">Rev / Tgl</th>
                        <th class="py-2.5 px-3 cursor-pointer" @click="toggleSort('pic')">PIC <span x-text="sortIcon('pic')"></span></th>
                        <th class="py-2.5 px-3">Lokasi</th>
                        <th class="py-2.5 px-3 text-right">Print IK (Drive)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-100 dark:divide-white/5">
                    <template x-for="r in pageItems" :key="r.id">
                        <tr class="hover:bg-neutral-50 dark:hover:bg-white/[0.02] transition">
                            <td class="py-3 px-3 whitespace-nowrap">
                                <span class="font-bold text-neutral-900 dark:text-white" x-text="r.unit"></span>
                                <span class="block text-[10px] text-neutral-500" x-text="r.kelompok"></span>
                            </td>
                            <td class="py-3 px-3 whitespace-nowrap">
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold"
                                      :class="r.kategori_utama === 'Daily Check' ? 'bg-amber-100 dark:bg-amber-950/60 text-amber-700 dark:text-amber-400' : 'bg-neutral-100 dark:bg-white/10 text-neutral-700 dark:text-neutral-200'"
                                      x-text="r.jenis"></span>
                            </td>
                            <td class="py-3 px-3 whitespace-nowrap">
                                <template x-if="r.ik_file">
                                    <button type="button" @click="window.openIkPreviewModal(r.ik_file)"
                                            :title="'Preview PDF Drive: ' + r.ik_file.file_name"
                                            class="font-mono text-[11px] font-bold text-[#ED1B24] hover:underline cursor-pointer text-left block"
                                            x-text="r.no_dok"></button>
                                </template>
                                <template x-if="!r.ik_file">
                                    <span class="font-mono text-[11px] font-bold text-[#ED1B24]" x-text="r.no_dok"></span>
                                </template>
                                <span x-show="r.ik_file" class="inline-flex items-center mt-0.5 px-1.5 py-0.5 rounded bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 text-[9px] font-extrabold">
                                    PDF Drive ↗
                                </span>
                            </td>
                            <td class="py-3 px-3 max-w-md font-semibold" x-text="r.nama_dok"></td>
                            <td class="py-3 px-3 whitespace-nowrap text-[11px]">
                                <span class="font-bold" x-text="'Rev ' + r.rev"></span>
                                <span class="block text-[10px] text-neutral-500" x-text="r.tanggal"></span>
                            </td>
                            <td class="py-3 px-3 whitespace-nowrap text-neutral-600 dark:text-neutral-300" x-text="r.pic"></td>
                            <td class="py-3 px-3 max-w-[180px] text-[11px] text-neutral-500 truncate" :title="r.lokasi" x-text="r.lokasi"></td>
                            <td class="py-3 px-3 text-right whitespace-nowrap">
                                <template x-if="r.ik_file">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button type="button" @click="window.printIkDirect(r.ik_file, $el)"
                                                :title="'Print langsung: ' + r.ik_file.file_name"
                                                class="inline-flex items-center gap-1 px-3 py-1.5 rounded-full spindo-red-gradient text-white hover:opacity-95 text-[11px] font-extrabold shadow-xs transition cursor-pointer">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6z"/></svg>
                                            <span>Print IK</span>
                                        </button>
                                        <button type="button" @click="window.openIkPreviewModal(r.ik_file)"
                                                class="px-2.5 py-1.5 rounded-full bg-neutral-100 dark:bg-white/10 text-neutral-800 dark:text-neutral-200 hover:bg-[#111111] hover:text-white text-[11px] font-bold transition cursor-pointer">
                                            Preview
                                        </button>
                                        <a :href="r.ik_file.proxy_download_url" title="Download PDF IK"
                                           class="w-7 h-7 rounded-full bg-neutral-100 dark:bg-white/10 text-neutral-600 dark:text-neutral-300 hover:bg-emerald-600 hover:text-white inline-flex items-center justify-center transition">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3"/></svg>
                                        </a>
                                    </div>
                                </template>
                                <template x-if="!r.ik_file">
                                    <span class="text-[10.5px] text-neutral-400">—</span>
                                </template>
                            </td>
                        </tr>
                    </template>
                    <tr x-show="pageItems.length === 0">
                        <td colspan="8" class="py-10 text-center text-neutral-500">Belum ada data master dokumen.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="mt-4 pt-4 border-t border-neutral-100 dark:border-white/10 flex flex-wrap items-center justify-between gap-3 text-xs">
            <span class="text-neutral-500">Halaman <strong x-text="safePage"></strong> dari <strong x-text="totalPages"></strong></span>
            <div class="flex items-center gap-1">
                <button type="button" @click="prevPage()" :disabled="safePage <= 1" class="px-3 py-1.5 rounded-full bg-neutral-100 dark:bg-white/10 font-bold disabled:opacity-40 cursor-pointer">Prev</button>
                <template x-for="(p, i) in pageNumbers" :key="i">
                    <button type="button" @click="goTo(p)" :disabled="p === '...'"
                            class="w-8 h-8 rounded-full font-bold text-xs transition cursor-pointer"
                            :class="p === safePage ? 'bg-[#ED1B24] text-white' : 'hover:bg-neutral-100 dark:hover:bg-white/10'"
                            x-text="p"></button>
                </template>
                <button type="button" @click="nextPage()" :disabled="safePage >= totalPages" class="px-3 py-1.5 rounded-full bg-neutral-100 dark:bg-white/10 font-bold disabled:opacity-40 cursor-pointer">Next</button>
            </div>
        </div>
    </div>
@endsection
