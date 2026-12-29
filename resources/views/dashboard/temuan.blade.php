@extends('layouts.app')

@section('title', 'Audit & Temuan Lapangan')

@section('content')
    <div x-data="temuanManager({
            rows: @js($rows),
            counts: @js($counts),
            formOptions: @js($formOptions),
            ikDriveOptions: @js($ikDriveOptions ?? []),
            ikDriveFolderUrl: @js($ikDriveFolderUrl ?? ''),
            autoEditId: @js((int) request()->query('edit', 0)),
            csrfToken: @js(csrf_token()),
         })">
        {{-- Top Header & Filters --}}
        <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3 mb-5">
            <div>
                <span class="text-[11px] font-bold text-[#ED1B24] uppercase tracking-wider">Field Audit Log • Input &amp; Edit Manual</span>
                <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight">Audit &amp; Temuan Lapangan</h1>
            </div>

            <div class="flex flex-wrap items-center gap-2">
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

                <button type="button" @click="openAdd()"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-full spindo-red-gradient text-white text-xs font-extrabold shadow-sm hover:opacity-95 transition cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                    Tambah Temuan
                </button>
                <a href="{{ $ikDriveFolderUrl ?? config('spindo.ik_drive_folder_url') }}" target="_blank" rel="noopener noreferrer"
                   title="Buka Folder Google Drive Master PDF IK"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full bg-white dark:bg-[#14161A] border border-black/8 dark:border-white/10 hover:border-emerald-500/60 text-xs font-bold transition shadow-xs">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    <span>Drive IK ({{ $ikMatchedCount ?? 0 }}) ↗</span>
                </a>
            </div>
        </div>

        {{-- Live Toast Banner --}}
        <div x-show="toast.show" x-transition x-cloak
             :class="toast.type === 'error'
                 ? 'bg-red-50 dark:bg-red-950/60 border-red-200 dark:border-red-900 text-[#B91C1C] dark:text-red-300'
                 : 'bg-emerald-50 dark:bg-emerald-950/60 border-emerald-200 dark:border-emerald-900 text-emerald-800 dark:text-emerald-300'"
             class="mb-4 rounded-2xl border px-4 py-3 text-xs font-semibold flex items-center justify-between gap-3">
            <span x-text="toast.message"></span>
            <button type="button" @click="toast.show = false" class="opacity-70 hover:opacity-100 cursor-pointer">✕</button>
        </div>

        {{-- Live Summary Strip --}}
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-5">
            <div class="bento-card p-4">
                <span class="text-[11px] font-bold text-emerald-600">V • SESUAI</span>
                <p class="text-2xl font-extrabold mt-1" x-text="Number(counts.v).toLocaleString('id-ID')"></p>
            </div>
            <div class="bento-card p-4">
                <span class="text-[11px] font-bold text-amber-600">O • TEMUAN / REVISI</span>
                <p class="text-2xl font-extrabold mt-1" x-text="Number(counts.o).toLocaleString('id-ID')"></p>
            </div>
            <div class="bento-card p-4">
                <span class="text-[11px] font-bold text-[#ED1B24]">X • TIDAK ADA</span>
                <p class="text-2xl font-extrabold mt-1" x-text="Number(counts.x).toLocaleString('id-ID')"></p>
            </div>
            <div class="bento-card p-4">
                <span class="text-[11px] font-bold text-neutral-500">LAMPIRAN FOTO</span>
                <p class="text-2xl font-extrabold mt-1" x-text="Number(counts.ev).toLocaleString('id-ID')"></p>
            </div>
        </div>

        {{-- Searchable DataTable --}}
        <div class="bento-card p-5">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 mb-4">
                <div class="flex flex-col sm:flex-row sm:items-center gap-2.5 flex-1">
                    {{-- Search Bar --}}
                    <div class="relative flex-1 max-w-md">
                        <input type="text" x-model="q" placeholder="Cari No Dokumen, Nama IK, Temuan, PIC, Auditor..."
                               class="spindo-input w-full pl-9">
                        <svg class="w-4 h-4 text-neutral-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                    </div>

                    {{-- Searchable & Scrollable Unit / Area Filter Combobox --}}
                    <div class="relative w-full sm:w-64" @click.outside="unitPicker.open = false">
                        <button type="button"
                                @click="toggleUnitPicker()"
                                class="spindo-input w-full flex items-center justify-between gap-2 text-left cursor-pointer"
                                :class="(filters.unit || filters.kelompok) ? 'border-[#ED1B24]/60 bg-red-50/50 dark:bg-red-950/20' : ''">
                            <div class="flex items-center gap-2 min-w-0">
                                <svg class="w-3.5 h-3.5 shrink-0" :class="(filters.unit || filters.kelompok) ? 'text-[#ED1B24]' : 'text-neutral-400'" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 4h18l-7 8v6l-4 2v-8L3 4z"/></svg>
                                <span class="truncate font-semibold" x-text="unitPickerLabel"></span>
                            </div>
                            <div class="flex items-center gap-1 shrink-0">
                                <span x-show="filters.unit || filters.kelompok"
                                      @click.stop="clearUnitFilter()"
                                      title="Reset filter Unit/Area"
                                      class="w-4 h-4 rounded-full bg-neutral-200 dark:bg-white/15 hover:bg-[#ED1B24] hover:text-white inline-flex items-center justify-center text-[10px] leading-none transition">
                                    ✕
                                </span>
                                <svg class="w-3.5 h-3.5 text-neutral-400 transition-transform" :class="unitPicker.open ? 'rotate-180' : ''" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                            </div>
                        </button>

                        {{-- Dropdown Panel --}}
                        <div x-show="unitPicker.open" x-transition.opacity.duration.150ms x-cloak
                             @keydown.escape.stop="unitPicker.open = false"
                             class="absolute left-0 right-0 sm:w-80 mt-2 z-50 rounded-2xl bg-white dark:bg-[#181A20] border border-black/10 dark:border-white/10 shadow-xl overflow-hidden">
                            {{-- Search input inside dropdown --}}
                            <div class="p-2.5 border-b border-neutral-100 dark:border-white/10">
                                <div class="relative">
                                    <input type="text" x-ref="unitSearchInput" x-model="unitPicker.search"
                                           @keydown.enter.prevent="selectFirstUnitMatch()"
                                           placeholder="Ketik Unit / Area (mis. 507, Slitter, Repro)..."
                                           class="spindo-input w-full pl-8 pr-7 py-1.5 text-xs">
                                    <svg class="w-3.5 h-3.5 text-neutral-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                                    <button type="button" x-show="unitPicker.search" @click="unitPicker.search = ''"
                                            class="absolute right-2.5 top-1/2 -translate-y-1/2 text-neutral-400 hover:text-neutral-700 dark:hover:text-white text-xs cursor-pointer">✕</button>
                                </div>
                            </div>

                            {{-- Scrollable options list --}}
                            <div class="max-h-64 overflow-y-auto spindo-scroll py-1.5">
                                {{-- Reset option --}}
                                <button type="button" @click="clearUnitFilter()"
                                        :class="(!filters.unit && !filters.kelompok) ? 'bg-red-50 dark:bg-red-950/40 text-[#ED1B24]' : 'hover:bg-neutral-50 dark:hover:bg-white/[0.05] text-neutral-700 dark:text-neutral-200'"
                                        class="w-full px-3.5 py-2 text-left text-xs flex items-center justify-between gap-2 transition cursor-pointer">
                                    <span class="font-bold">Semua Unit / Area</span>
                                    <span class="px-2 py-0.5 rounded-full bg-neutral-100 dark:bg-white/10 text-[10px] font-bold text-neutral-500 dark:text-neutral-300" x-text="rows.length"></span>
                                </button>

                                {{-- Area / Kelompok Group --}}
                                <template x-if="filteredUnitGroups.kelompoks.length > 0">
                                    <div>
                                        <div class="px-3.5 pt-2.5 pb-1 text-[10px] font-extrabold uppercase tracking-wider text-neutral-400">
                                            Area / Kelompok
                                        </div>
                                        <template x-for="g in filteredUnitGroups.kelompoks" :key="'kel-' + g.name">
                                            <button type="button" @click="applyAreaFilter(g.name)"
                                                    :class="filters.kelompok === g.name ? 'bg-red-50 dark:bg-red-950/40 text-[#ED1B24]' : 'hover:bg-neutral-50 dark:hover:bg-white/[0.05] text-neutral-800 dark:text-neutral-200'"
                                                    class="w-full px-3.5 py-2 text-left text-xs flex items-center justify-between gap-2 transition cursor-pointer">
                                                <span class="font-semibold truncate" x-text="g.name"></span>
                                                <span class="px-2 py-0.5 rounded-full bg-neutral-100 dark:bg-white/10 text-[10px] font-bold text-neutral-500 dark:text-neutral-300 shrink-0" x-text="g.count"></span>
                                            </button>
                                        </template>
                                    </div>
                                </template>

                                {{-- Unit / Mesin Group --}}
                                <template x-if="filteredUnitGroups.units.length > 0">
                                    <div>
                                        <div class="px-3.5 pt-2.5 pb-1 text-[10px] font-extrabold uppercase tracking-wider text-neutral-400">
                                            Unit / Mesin
                                        </div>
                                        <template x-for="u in filteredUnitGroups.units" :key="'unit-' + u.name">
                                            <button type="button" @click="applyUnitFilter(u.name)"
                                                    :class="filters.unit === u.name ? 'bg-red-50 dark:bg-red-950/40 text-[#ED1B24]' : 'hover:bg-neutral-50 dark:hover:bg-white/[0.05] text-neutral-800 dark:text-neutral-200'"
                                                    class="w-full px-3.5 py-2 text-left text-xs flex items-center justify-between gap-2 transition cursor-pointer">
                                                <div class="min-w-0">
                                                    <span class="font-bold block truncate" x-text="u.name"></span>
                                                    <span class="text-[10px] text-neutral-500 block truncate" x-text="u.kelompok"></span>
                                                </div>
                                                <span class="px-2 py-0.5 rounded-full bg-neutral-100 dark:bg-white/10 text-[10px] font-bold text-neutral-500 dark:text-neutral-300 shrink-0" x-text="u.count"></span>
                                            </button>
                                        </template>
                                    </div>
                                </template>

                                <div x-show="filteredUnitGroups.kelompoks.length === 0 && filteredUnitGroups.units.length === 0"
                                     class="px-3.5 py-5 text-center text-xs text-neutral-500">
                                    Unit / Area tidak ditemukan.
                                </div>
                            </div>
                        </div>
                    </div>
                    {{-- Quick Filter: Only rows linked to Drive IK PDF --}}
                    <button type="button"
                            @click="filters.has_ik_file = filters.has_ik_file === 'yes' ? '' : 'yes'; page = 1;"
                            :class="filters.has_ik_file === 'yes'
                                ? 'bg-emerald-600 text-white border-emerald-600 shadow-xs'
                                : 'bg-white dark:bg-[#14161A] text-neutral-700 dark:text-neutral-200 border-black/10 dark:border-white/10 hover:border-emerald-500/60'"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full border text-xs font-bold whitespace-nowrap transition cursor-pointer">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6z"/></svg>
                        <span>Siap Print IK</span>
                        <span class="px-1.5 py-0.5 rounded-full text-[10px] font-extrabold"
                              :class="filters.has_ik_file === 'yes' ? 'bg-white/20 text-white' : 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300'"
                              x-text="rows.filter(r => r.has_ik_file === 'yes').length"></span>
                    </button>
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
                            <th class="py-2.5 px-3 text-center whitespace-nowrap">Print IK</th>
                            <th class="py-2.5 px-3 text-center whitespace-nowrap">Lampiran</th>
                            <th class="py-2.5 px-3 text-right whitespace-nowrap">Aksi</th>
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
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <template x-if="r.ik_file">
                                            <button type="button" @click="window.openIkPreviewModal(r.ik_file)"
                                                    :title="'Preview PDF Drive: ' + r.ik_file.file_name"
                                                    class="font-mono text-[11px] font-bold text-[#ED1B24] hover:underline cursor-pointer text-left"
                                                    x-text="r.no_dok"></button>
                                        </template>
                                        <template x-if="!r.ik_file">
                                            <span class="font-mono text-[11px] font-bold text-[#ED1B24]" x-text="r.no_dok"></span>
                                        </template>
                                        <span class="px-1.5 py-0.5 rounded bg-neutral-100 dark:bg-white/10 text-[9px] font-bold" x-text="'Rev ' + r.rev"></span>
                                        <template x-if="r.ik_file">
                                            <button type="button" @click="window.openIkPreviewModal(r.ik_file)"
                                                    :title="'Tersambung Google Drive: ' + r.ik_file.file_name"
                                                    class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-600 hover:text-white text-[9px] font-extrabold transition cursor-pointer">
                                                PDF Drive ↗
                                            </button>
                                        </template>
                                        <span x-show="r.is_manual" :title="r.direvisi"
                                              class="px-1.5 py-0.5 rounded bg-purple-100 dark:bg-purple-950/60 text-purple-700 dark:text-purple-300 text-[9px] font-bold">Manual</span>
                                        <span x-show="r.is_edited && !r.is_manual" :title="r.direvisi"
                                              class="px-1.5 py-0.5 rounded bg-blue-100 dark:bg-blue-950/60 text-blue-700 dark:text-blue-300 text-[9px] font-bold">Edited</span>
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
                                    <p class="text-[10px] text-blue-600 dark:text-blue-400 mt-0.5" x-show="(r.is_edited || r.is_manual) && r.direvisi" x-text="r.direvisi"></p>
                                </td>
                                <td class="py-3 px-3 whitespace-nowrap text-[11px] text-neutral-500">
                                    <div>PIC: <strong class="text-neutral-700 dark:text-neutral-300" x-text="r.pic"></strong></div>
                                    <div>Aud: <span x-text="r.auditor"></span></div>
                                </td>
                                <td class="py-3 px-3 text-center whitespace-nowrap">
                                    <template x-if="r.ik_file">
                                        <button type="button"
                                            @click="window.printIkDirect(r.ik_file, $el)"
                                            :title="'Print langsung PDF IK dari Google Drive: ' + r.ik_file.file_name"
                                            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-full spindo-red-gradient text-white hover:opacity-95 text-[11px] font-extrabold shadow-xs transition cursor-pointer">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6z"/></svg>
                                            <span>Print IK</span>
                                        </button>
                                    </template>
                                    <template x-if="!r.ik_file">
                                        <span class="text-[11px] text-neutral-400">—</span>
                                    </template>
                                </td>
                                <td class="py-3 px-3 text-center whitespace-nowrap">
                                    <template x-if="r.evidence_url">
                                        <button type="button"
                                            @click="window.openEvidenceModal(r.evidence_url, r.evidence_file_id, r.no_dok + ' — ' + r.unit, r.temuan)"
                                            class="px-3 py-1.5 rounded-full bg-red-50 dark:bg-red-950/50 text-[#ED1B24] hover:bg-[#ED1B24] hover:text-white text-[11px] font-bold transition cursor-pointer">
                                            Lihat Foto
                                        </button>
                                    </template>
                                    <template x-if="!r.evidence_url">
                                        <span class="text-[11px] text-neutral-400">—</span>
                                    </template>
                                </td>
                                <td class="py-3 px-3 text-right whitespace-nowrap">
                                    <button type="button" @click="openEdit(r)"
                                        class="inline-flex items-center gap-1 px-3 py-1.5 rounded-full bg-neutral-100 dark:bg-white/10 text-neutral-800 dark:text-neutral-200 hover:bg-[#111111] hover:text-white dark:hover:bg-[#ED1B24] text-[11px] font-bold transition cursor-pointer">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path stroke-linecap="round" stroke-linejoin="round" d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                                        Edit
                                    </button>
                                </td>
                            </tr>
                        </template>
                        <tr x-show="pageItems.length === 0">
                            <td colspan="9" class="py-10 text-center text-neutral-500">Tidak ada data audit yang cocok dengan filter.</td>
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

        {{-- Shared Datalists for PIC & Auditor --}}
        <datalist id="spindo-pic-list">
            @foreach ($formOptions['picList'] as $p)
                <option value="{{ $p }}"></option>
            @endforeach
        </datalist>
        <datalist id="spindo-auditor-list">
            @foreach ($formOptions['auditorList'] as $a)
                <option value="{{ $a }}"></option>
            @endforeach
        </datalist>

        {{-- ==================== ADD TEMUAN MODAL ==================== --}}
        <div x-show="addModal.open" x-cloak @keydown.escape.window="closeAdd()"
             class="no-print fixed inset-0 z-[95] flex items-center justify-center p-3 sm:p-4">
            <div @click="closeAdd()" class="absolute inset-0 bg-black/55 backdrop-blur-xs"></div>
            <div @click.stop class="relative w-full max-w-3xl rounded-3xl bg-white dark:bg-[#14161A] border border-black/10 dark:border-white/10 shadow-2xl overflow-hidden max-h-[94vh] flex flex-col">
                {{-- Header --}}
                <div class="flex items-start justify-between gap-3 px-6 py-4 border-b border-neutral-100 dark:border-white/10">
                    <div>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-red-50 dark:bg-red-950/50 text-[#ED1B24] text-[10px] font-extrabold">
                            + TAMBAH TEMUAN BARU
                        </span>
                        <h3 class="text-base font-extrabold mt-1">Input Temuan Audit &amp; Upload Foto Bukti</h3>
                        <p class="text-[11px] text-neutral-500 mt-0.5">Tersimpan permanen di Neon Postgres + Vercel Blob dan aman dari sinkronisasi Google Sheets.</p>
                    </div>
                    <button type="button" @click="closeAdd()" class="w-8 h-8 rounded-full bg-neutral-100 dark:bg-white/10 flex items-center justify-center hover:bg-neutral-200 dark:hover:bg-white/20 shrink-0 cursor-pointer">✕</button>
                </div>

                {{-- Body Form --}}
                <form @submit.prevent="saveAdd()" class="p-6 overflow-y-auto spindo-scroll space-y-4">
                    {{-- Row 1: Tanggal, Bulan, Tahun Audit + Unit/Area All Mesin --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div id="addAuditDateGroup">
                            <label class="block text-[11px] font-bold text-neutral-500 uppercase mb-1.5">Tanggal, Bulan, Tahun Audit *</label>
                            <div class="grid grid-cols-12 gap-1.5">
                                <select x-model="addForm.audit_day" @change="syncAddAuditDate()" aria-label="Tanggal Audit" required class="col-span-3 spindo-input rounded-2xl font-semibold cursor-pointer px-2.5 text-center">
                                    <template x-for="d in addAuditDays" :key="d">
                                        <option :value="d" x-text="d"></option>
                                    </template>
                                </select>
                                <select x-model="addForm.audit_month_num" @change="syncAddAuditDate()" aria-label="Bulan Audit" required class="col-span-5 spindo-input rounded-2xl font-semibold cursor-pointer px-2.5">
                                    <option value="01">Januari</option>
                                    <option value="02">Februari</option>
                                    <option value="03">Maret</option>
                                    <option value="04">April</option>
                                    <option value="05">Mei</option>
                                    <option value="06">Juni</option>
                                    <option value="07">Juli</option>
                                    <option value="08">Agustus</option>
                                    <option value="09">September</option>
                                    <option value="10">Oktober</option>
                                    <option value="11">November</option>
                                    <option value="12">Desember</option>
                                </select>
                                <select x-model="addForm.audit_year" @change="syncAddAuditDate()" aria-label="Tahun Audit" required class="col-span-4 spindo-input rounded-2xl font-semibold cursor-pointer px-2.5 text-center">
                                    <template x-for="yr in addAuditYears" :key="yr">
                                        <option :value="yr" x-text="yr"></option>
                                    </template>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-neutral-500 uppercase mb-1.5">Unit / Area (Semua Mesin) *</label>
                            <select id="addUnitSelect" x-model="addForm.unit_key" @change="onUnitChange()" required class="spindo-input w-full rounded-2xl font-semibold cursor-pointer">
                                <option value="">— Pilih Mesin / Unit —</option>
                                @foreach ($formOptions['allUnitsGrouped'] as $kel => $uList)
                                    <optgroup label="{{ $kel }}">
                                        @foreach ($uList as $uItem)
                                            <option value="{{ $uItem['kelompok'] }}||{{ $uItem['unit'] }}||{{ $uItem['mesin'] }}">
                                                {{ $uItem['label'] ?? $uItem['unit'] }} ({{ $uItem['kelompok'] }})
                                            </option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    {{-- Row 2: Strict Unit-Matched Master IK Picker with Per-IK Status Audit Pills --}}
                    <div id="addMasterIkListBox" class="rounded-2xl bg-[#F8F9FA] dark:bg-white/[0.03] border border-black/8 dark:border-white/10 p-3.5 space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2 flex-wrap">
                                <label class="text-[11px] font-extrabold text-neutral-700 dark:text-neutral-200 uppercase">
                                    List IK Sheet Master
                                </label>
                                <span x-show="addForm.unit_dashboard" x-cloak
                                      class="px-2 py-0.5 rounded-full bg-red-50 dark:bg-red-950/60 text-[#ED1B24] dark:text-red-300 text-[10px] font-extrabold"
                                      x-text="(addForm.mesin || addForm.unit_dashboard) + ' • ' + unitMasterDocs.length + ' Dokumen'"></span>
                                <span x-show="!addForm.unit_dashboard"
                                      class="px-2 py-0.5 rounded-full bg-neutral-200/80 dark:bg-white/10 text-neutral-600 dark:text-neutral-300 text-[10px] font-bold">
                                    Pilih Mesin / Unit terlebih dahulu
                                </span>
                            </div>

                            <div x-show="selectedIkBatchCount > 0" x-cloak class="flex items-center gap-1.5 flex-wrap text-[10px]">
                                <span class="px-2 py-0.5 rounded-full bg-[#111111] dark:bg-white text-white dark:text-[#111111] font-extrabold"
                                      x-text="selectedIkBatchCount + ' IK diberi status'"></span>
                                <span x-show="selectedIkStatusSummary.o > 0" class="px-1.5 py-0.5 rounded-full bg-amber-100 text-amber-800 font-bold" x-text="'O: ' + selectedIkStatusSummary.o"></span>
                                <span x-show="selectedIkStatusSummary.x > 0" class="px-1.5 py-0.5 rounded-full bg-red-100 text-[#ED1B24] font-bold" x-text="'X: ' + selectedIkStatusSummary.x"></span>
                                <span x-show="selectedIkStatusSummary.v > 0" class="px-1.5 py-0.5 rounded-full bg-emerald-100 text-emerald-700 font-bold" x-text="'V: ' + selectedIkStatusSummary.v"></span>
                                <button type="button" @click="clearBatchStatusSelection()" class="text-[#ED1B24] hover:underline font-bold cursor-pointer ml-1">Reset</button>
                            </div>
                        </div>

                        <div class="relative" x-show="addForm.unit_dashboard" x-cloak>
                            <input type="text" x-model="docPicker.search" @focus="docPicker.open = true"
                                placeholder="Cari No Dokumen atau Nama IK di unit ini (mis. 02-15, Welding, Daily Check)..."
                                class="spindo-input w-full pl-9 rounded-2xl bg-white dark:bg-[#14161A]">
                            <svg class="w-4 h-4 text-neutral-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                        </div>

                        {{-- Empty Prompt before picking a Unit / Mesin --}}
                        <div x-show="!addForm.unit_dashboard"
                             class="rounded-xl border border-dashed border-black/12 dark:border-white/15 bg-white dark:bg-[#14161A] px-4 py-6 text-center">
                            <p class="text-xs font-bold text-neutral-700 dark:text-neutral-200">Belum ada Mesin / Unit yang dipilih</p>
                            <p class="text-[11px] text-neutral-500 mt-1">Pilih <strong>Unit / Area (Semua Mesin)</strong> di atas untuk menampilkan daftar IK resmi sesuai sheet <strong>Master</strong> beserta status masing-masing IK.</p>
                        </div>

                        {{-- Filtered Master Document List (Strictly matching chosen Unit/Mesin) --}}
                        <div x-show="addForm.unit_dashboard" x-cloak
                             class="max-h-[420px] overflow-y-auto spindo-scroll rounded-xl border border-black/8 dark:border-white/10 bg-white dark:bg-[#14161A] divide-y divide-neutral-100 dark:divide-white/5">
                            <template x-for="doc in filteredMasterDocs" :key="doc.id">
                                <div :class="addForm.selected_doc_id === doc.id
                                        ? 'bg-red-50/50 dark:bg-red-950/25'
                                        : (docStatusMap[doc.id] ? 'bg-neutral-50/80 dark:bg-white/[0.03]' : 'hover:bg-neutral-50/60 dark:hover:bg-white/[0.02]')"
                                     class="px-3 py-3 transition space-y-2.5">
                                    {{-- Top Info (click to focus doc details) --}}
                                    <div @click="selectMasterDoc(doc)" class="flex items-start justify-between gap-2 cursor-pointer">
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <span class="font-mono text-[11px] font-bold text-[#ED1B24]" x-text="doc.no_dok || '—'"></span>
                                                <span class="px-1.5 py-0.5 rounded bg-neutral-100 dark:bg-white/10 text-[9px] font-bold text-neutral-700 dark:text-neutral-200" x-text="doc.jenis"></span>
                                                <span class="text-[10px] text-neutral-500" x-text="doc.mesin || doc.unit"></span>
                                            </div>
                                            <p class="text-xs font-semibold text-neutral-900 dark:text-white mt-0.5 leading-snug" x-text="doc.nama_dok"></p>
                                        </div>
                                        <span class="text-[10px] font-bold text-neutral-400 shrink-0" x-text="'Rev ' + (doc.rev || '-')"></span>
                                    </div>

                                    {{-- Per-IK Status Audit Selector Pills (O • Temuan / Revisi | X • Tidak Ada | V • Sesuai) --}}
                                    <div class="grid grid-cols-3 gap-1.5">
                                        <button type="button"
                                                @click.stop="setDocStatus(doc, 'O')"
                                                :class="docStatusMap[doc.id] === 'O'
                                                    ? 'bg-amber-500 text-white border-amber-500 shadow-xs'
                                                    : 'bg-[#F8F9FA] dark:bg-white/5 border-black/8 dark:border-white/10 text-neutral-700 dark:text-neutral-300 hover:border-amber-400'"
                                                class="py-1.5 px-2 rounded-full border text-[10.5px] font-extrabold transition cursor-pointer">
                                            O • Temuan / Revisi
                                        </button>
                                        <button type="button"
                                                @click.stop="setDocStatus(doc, 'X')"
                                                :class="docStatusMap[doc.id] === 'X'
                                                    ? 'bg-[#ED1B24] text-white border-[#ED1B24] shadow-xs'
                                                    : 'bg-[#F8F9FA] dark:bg-white/5 border-black/8 dark:border-white/10 text-neutral-700 dark:text-neutral-300 hover:border-red-400'"
                                                class="py-1.5 px-2 rounded-full border text-[10.5px] font-extrabold transition cursor-pointer">
                                            X • Tidak Ada
                                        </button>
                                        <button type="button"
                                                @click.stop="setDocStatus(doc, 'V')"
                                                :class="docStatusMap[doc.id] === 'V'
                                                    ? 'bg-emerald-600 text-white border-emerald-600 shadow-xs'
                                                    : 'bg-[#F8F9FA] dark:bg-white/5 border-black/8 dark:border-white/10 text-neutral-700 dark:text-neutral-300 hover:border-emerald-400'"
                                                class="py-1.5 px-2 rounded-full border text-[10.5px] font-extrabold transition cursor-pointer">
                                            V • Sesuai
                                        </button>
                                    </div>

                                    {{-- Lokasi Dokumen (Always shown on every IK card) --}}
                                    <div class="flex items-center gap-2">
                                        <label class="text-[10px] font-bold text-neutral-500 uppercase whitespace-nowrap shrink-0">Lokasi Dokumen:</label>
                                        <input type="text"
                                               :value="getDocDetail(doc).lokasi_dokumen"
                                               @input="updateDocDetail(doc, 'lokasi_dokumen', $event.target.value)"
                                               placeholder="Mis. panel forming / meja welding / papan hijau..."
                                               class="spindo-input w-full rounded-xl bg-white dark:bg-[#14161A] py-1 px-2.5 text-[11px]">
                                    </div>

                                    {{-- Conditional Panel when O (Temuan / Revisi) --}}
                                    <template x-if="docStatusMap[doc.id] === 'O'">
                                        <div class="rounded-xl bg-amber-50/80 dark:bg-amber-950/25 border border-amber-200 dark:border-amber-800/60 p-3 space-y-2.5">
                                            <div>
                                                <label class="block text-[10px] font-extrabold text-amber-800 dark:text-amber-300 uppercase mb-1">Nama Temuan</label>
                                                <input type="text"
                                                       :value="getDocDetail(doc).temuan"
                                                       @input="updateDocDetail(doc, 'temuan', $event.target.value)"
                                                       placeholder="Mis. revisi belum update, IK kotor/rusak, belum TTD..."
                                                       class="spindo-input w-full rounded-xl bg-white dark:bg-[#14161A] py-1.5 px-2.5 text-[11px]">
                                            </div>
                                            <div>
                                                <label class="block text-[10px] font-extrabold text-amber-800 dark:text-amber-300 uppercase mb-1">Foto Evidence</label>
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-[#111111] dark:bg-white dark:text-[#111111] text-white text-[10.5px] font-bold hover:opacity-90 transition cursor-pointer">
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M12 4v12m0-12l-4 4m4-4l4 4"/></svg>
                                                        Pilih File
                                                        <input type="file" accept="image/*,.pdf" class="hidden" @change="handleDocFileSelect($event, doc)">
                                                    </label>
                                                    <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-amber-600 hover:bg-amber-700 text-white text-[10.5px] font-bold transition cursor-pointer">
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M23 19a2 2 0 01-2 2H3a2 2 0 01-2-2V8a2 2 0 012-2h4l2-3h6l2 3h4a2 2 0 012 2z"/><circle cx="12" cy="13" r="4"/></svg>
                                                        Buka Kamera
                                                        <input type="file" accept="image/*" capture="environment" class="hidden" @change="handleDocFileSelect($event, doc)">
                                                    </label>
                                                </div>
                                                <template x-if="getDocDetail(doc).fileName">
                                                    <div class="mt-2 flex items-center gap-2.5 p-2 rounded-xl bg-white dark:bg-[#14161A] border border-amber-200 dark:border-amber-800/40">
                                                        <template x-if="getDocDetail(doc).previewUrl">
                                                            <img :src="getDocDetail(doc).previewUrl" alt="Preview" class="w-11 h-11 rounded-lg object-cover shrink-0">
                                                        </template>
                                                        <div class="min-w-0 flex-1">
                                                            <p class="text-[11px] font-bold truncate" x-text="getDocDetail(doc).fileName"></p>
                                                            <p class="text-[10px] text-emerald-600 font-semibold" x-text="getDocDetail(doc).fileSizeLabel"></p>
                                                        </div>
                                                        <button type="button" @click="clearDocFile(doc)" class="px-2.5 py-1 rounded-full bg-red-50 text-[#ED1B24] text-[10px] font-bold cursor-pointer">Hapus</button>
                                                    </div>
                                                </template>
                                            </div>
                                            <div>
                                                <label class="block text-[10px] font-extrabold text-amber-800 dark:text-amber-300 uppercase mb-1">Keterangan</label>
                                                <textarea rows="2"
                                                          :value="getDocDetail(doc).keterangan"
                                                          @input="updateDocDetail(doc, 'keterangan', $event.target.value)"
                                                          placeholder="Catatan / tindak lanjut temuan..."
                                                          class="w-full rounded-xl border border-amber-200 dark:border-amber-800/60 bg-white dark:bg-[#14161A] px-2.5 py-1.5 text-[11px] focus:outline-none focus:border-amber-500"></textarea>
                                            </div>
                                        </div>
                                    </template>

                                    {{-- Conditional Panel when X (Tidak Ada di Lapangan) --}}
                                    <template x-if="docStatusMap[doc.id] === 'X'">
                                        <div class="rounded-xl bg-red-50/85 dark:bg-red-950/30 border border-red-200 dark:border-red-800/60 p-3 space-y-2.5">
                                            <div class="flex items-center gap-1.5 text-[10px] font-extrabold text-[#ED1B24] uppercase">
                                                <span class="w-1.5 h-1.5 rounded-full bg-[#ED1B24]"></span>
                                                Sama sekali tidak ada dokumen di lapangan
                                            </div>
                                            <div>
                                                <label class="block text-[10px] font-extrabold text-[#B91C1C] dark:text-red-300 uppercase mb-1">Keterangan Temuan</label>
                                                <input type="text"
                                                       :value="getDocDetail(doc).temuan"
                                                       @input="updateDocDetail(doc, 'temuan', $event.target.value)"
                                                       placeholder="Mis. dokumen tidak ada sama sekali di area mesin..."
                                                       class="spindo-input w-full rounded-xl bg-white dark:bg-[#14161A] py-1.5 px-2.5 text-[11px]">
                                            </div>
                                            <div>
                                                <label class="block text-[10px] font-extrabold text-[#B91C1C] dark:text-red-300 uppercase mb-1">Foto Evidence</label>
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-[#111111] dark:bg-white dark:text-[#111111] text-white text-[10.5px] font-bold hover:opacity-90 transition cursor-pointer">
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M12 4v12m0-12l-4 4m4-4l4 4"/></svg>
                                                        Pilih File
                                                        <input type="file" accept="image/*,.pdf" class="hidden" @change="handleDocFileSelect($event, doc)">
                                                    </label>
                                                    <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-[#ED1B24] hover:bg-[#B91C1C] text-white text-[10.5px] font-bold transition cursor-pointer">
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M23 19a2 2 0 01-2 2H3a2 2 0 01-2-2V8a2 2 0 012-2h4l2-3h6l2 3h4a2 2 0 012 2z"/><circle cx="12" cy="13" r="4"/></svg>
                                                        Buka Kamera
                                                        <input type="file" accept="image/*" capture="environment" class="hidden" @change="handleDocFileSelect($event, doc)">
                                                    </label>
                                                </div>
                                                <template x-if="getDocDetail(doc).fileName">
                                                    <div class="mt-2 flex items-center gap-2.5 p-2 rounded-xl bg-white dark:bg-[#14161A] border border-red-200 dark:border-red-800/40">
                                                        <template x-if="getDocDetail(doc).previewUrl">
                                                            <img :src="getDocDetail(doc).previewUrl" alt="Preview" class="w-11 h-11 rounded-lg object-cover shrink-0">
                                                        </template>
                                                        <div class="min-w-0 flex-1">
                                                            <p class="text-[11px] font-bold truncate" x-text="getDocDetail(doc).fileName"></p>
                                                            <p class="text-[10px] text-emerald-600 font-semibold" x-text="getDocDetail(doc).fileSizeLabel"></p>
                                                        </div>
                                                        <button type="button" @click="clearDocFile(doc)" class="px-2.5 py-1 rounded-full bg-red-50 text-[#ED1B24] text-[10px] font-bold cursor-pointer">Hapus</button>
                                                    </div>
                                                </template>
                                            </div>
                                            <div>
                                                <label class="block text-[10px] font-extrabold text-[#B91C1C] dark:text-red-300 uppercase mb-1">Keterangan</label>
                                                <textarea rows="2"
                                                          :value="getDocDetail(doc).keterangan"
                                                          @input="updateDocDetail(doc, 'keterangan', $event.target.value)"
                                                          placeholder="Catatan / konfirmasi PIC / rencana penggantian..."
                                                          class="w-full rounded-xl border border-red-200 dark:border-red-800/60 bg-white dark:bg-[#14161A] px-2.5 py-1.5 text-[11px] focus:outline-none focus:border-[#ED1B24]"></textarea>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </template>
                            <div x-show="filteredMasterDocs.length === 0" class="px-3 py-5 text-center text-xs text-neutral-500">
                                Tidak ada dokumen IK pada sheet Master yang cocok untuk unit ini.
                            </div>
                        </div>

                        {{-- Selected / Editable Document Fields --}}
                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 pt-1">
                            <div class="sm:col-span-4">
                                <label class="block text-[10px] font-bold text-neutral-500 uppercase mb-1">No Dokumen</label>
                                <input type="text" x-model="addForm.no_dokumen" placeholder="PRD/PP-SKF/IK/..." class="spindo-input w-full rounded-xl bg-white dark:bg-[#14161A]">
                            </div>
                            <div class="sm:col-span-5">
                                <label class="block text-[10px] font-bold text-neutral-500 uppercase mb-1">Nama Dokumen *</label>
                                <input type="text" x-model="addForm.nama_dokumen" :required="selectedIkBatchCount === 0" placeholder="Nama IK / Dokumen" class="spindo-input w-full rounded-xl bg-white dark:bg-[#14161A]">
                            </div>
                            <div class="sm:col-span-3">
                                <label class="block text-[10px] font-bold text-neutral-500 uppercase mb-1">Jenis &amp; Rev</label>
                                <div class="flex gap-1.5">
                                    <select x-model="addForm.jenis_dokumen" class="spindo-input w-full rounded-xl bg-white dark:bg-[#14161A] px-2 text-[11px]">
                                        <option value="Instruksi Kerja">IK</option>
                                        <option value="Daily Check Sheet">Daily Check</option>
                                        <option value="Lampiran">Lampiran</option>
                                        <option value="Form / Dok lain-lain">Form</option>
                                        <option value="Prosedur">Prosedur</option>
                                    </select>
                                    <input type="text" x-model="addForm.rev_dok" placeholder="Rev" class="spindo-input w-14 rounded-xl bg-white dark:bg-[#14161A] px-2 text-center">
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Row 3: Status Pill Selector (synced with active IK row) --}}
                    <div>
                        <label class="block text-[11px] font-bold text-neutral-500 uppercase mb-2">Status Audit (IK Aktif) *</label>
                        <div class="grid grid-cols-3 gap-2">
                            <button type="button" @click="setActiveAddStatus('O')"
                                :class="addForm.status === 'O' ? 'bg-amber-500 text-white border-amber-500 shadow-sm' : 'bg-[#F8F9FA] dark:bg-white/5 border-black/8 dark:border-white/10 text-neutral-700 dark:text-neutral-300'"
                                class="py-2.5 px-3 rounded-2xl border text-xs font-extrabold transition cursor-pointer">
                                O • Temuan / Revisi
                            </button>
                            <button type="button" @click="setActiveAddStatus('X')"
                                :class="addForm.status === 'X' ? 'bg-[#ED1B24] text-white border-[#ED1B24] shadow-sm' : 'bg-[#F8F9FA] dark:bg-white/5 border-black/8 dark:border-white/10 text-neutral-700 dark:text-neutral-300'"
                                class="py-2.5 px-3 rounded-2xl border text-xs font-extrabold transition cursor-pointer">
                                X • Tidak Ada
                            </button>
                            <button type="button" @click="setActiveAddStatus('V')"
                                :class="addForm.status === 'V' ? 'bg-emerald-600 text-white border-emerald-600 shadow-sm' : 'bg-[#F8F9FA] dark:bg-white/5 border-black/8 dark:border-white/10 text-neutral-700 dark:text-neutral-300'"
                                class="py-2.5 px-3 rounded-2xl border text-xs font-extrabold transition cursor-pointer">
                                V • Sesuai
                            </button>
                        </div>
                    </div>

                    {{-- Row 4: Temuan & Catatan --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label class="block text-[11px] font-bold text-neutral-500 uppercase mb-1.5">Temuan</label>
                            <textarea x-model="addForm.temuan" rows="3" placeholder="Jelaskan temuan lapangan (mis. revisi belum update, IK kotor/hilang)..."
                                class="w-full rounded-2xl border border-black/10 dark:border-white/12 bg-[#F8F9FA] dark:bg-white/5 px-3.5 py-2.5 text-xs focus:outline-none focus:border-[#ED1B24]"></textarea>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-neutral-500 uppercase mb-1.5">Catatan / Keterangan</label>
                            <textarea x-model="addForm.keterangan" rows="3" placeholder="Tindak lanjut atau catatan tambahan..."
                                class="w-full rounded-2xl border border-black/10 dark:border-white/12 bg-[#F8F9FA] dark:bg-white/5 px-3.5 py-2.5 text-xs focus:outline-none focus:border-[#ED1B24]"></textarea>
                        </div>
                    </div>

                    {{-- Row 5: PIC, Auditor, Lokasi --}}
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-neutral-500 uppercase mb-1.5">PIC Dokumen</label>
                            <input type="text" list="spindo-pic-list" x-model="addForm.pic" placeholder="Nama PIC" class="spindo-input w-full rounded-2xl">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-neutral-500 uppercase mb-1.5">Auditor</label>
                            <input type="text" list="spindo-auditor-list" x-model="addForm.auditor" placeholder="Nama Auditor" class="spindo-input w-full rounded-2xl">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-neutral-500 uppercase mb-1.5">Lokasi Dokumen</label>
                            <input type="text" x-model="addForm.lokasi_dokumen" placeholder="Mis. panel forming / welding" class="spindo-input w-full rounded-2xl">
                        </div>
                    </div>

                    {{-- Row 6: Lampiran Foto Upload File --}}
                    <div class="rounded-2xl border-2 border-dashed border-black/12 dark:border-white/15 bg-[#F8F9FA] dark:bg-white/[0.02] p-4">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div>
                                <span class="block text-xs font-extrabold">Lampiran Foto Bukti (Upload File)</span>
                                <span class="block text-[11px] text-neutral-500 mt-0.5">JPG, PNG, WEBP, atau PDF (otomatis dikompres agar upload cepat ke Vercel Blob).</span>
                            </div>
                            <label class="inline-flex items-center gap-1.5 px-4 py-2 rounded-full bg-[#111111] dark:bg-white dark:text-[#111111] text-white text-xs font-bold hover:opacity-90 transition cursor-pointer shrink-0">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M12 4v12m0-12l-4 4m4-4l4 4"/></svg>
                                Pilih / Ambil Foto
                                <input type="file" accept="image/*,.pdf" class="hidden" @change="handleFileSelect($event, 'add')">
                            </label>
                        </div>

                        <template x-if="addModal.previewUrl">
                            <div class="mt-3 flex items-center gap-3 p-2.5 rounded-2xl bg-white dark:bg-[#14161A] border border-black/8 dark:border-white/10">
                                <img :src="addModal.previewUrl" alt="Preview" class="w-16 h-16 rounded-xl object-cover shrink-0">
                                <div class="min-w-0 flex-1">
                                    <p class="text-xs font-bold truncate" x-text="addModal.fileName"></p>
                                    <p class="text-[11px] text-emerald-600 font-semibold" x-text="addModal.fileSizeLabel"></p>
                                </div>
                                <button type="button" @click="clearFile('add')" class="px-3 py-1 rounded-full bg-red-50 text-[#ED1B24] text-[11px] font-bold cursor-pointer">Hapus</button>
                            </div>
                        </template>

                        <div class="mt-3 pt-2.5 border-t border-black/6 dark:border-white/8">
                            <input type="url" x-model="addForm.evidence_url" placeholder="Atau tempel link Google Drive (opsional jika tidak upload file)..."
                                class="spindo-input w-full rounded-xl bg-white dark:bg-[#14161A] text-[11px]">
                        </div>
                    </div>

                    <div x-show="addModal.error" x-cloak class="rounded-2xl bg-red-50 dark:bg-red-950/50 border border-red-200 dark:border-red-900 px-3.5 py-2.5 text-xs font-semibold text-[#B91C1C] dark:text-red-300" x-text="addModal.error"></div>

                    <div class="pt-3 border-t border-neutral-100 dark:border-white/10 flex items-center justify-end gap-2">
                        <button type="button" @click="closeAdd()" class="px-4 py-2 rounded-full bg-neutral-100 dark:bg-white/10 text-xs font-bold hover:bg-neutral-200 dark:hover:bg-white/20 transition cursor-pointer">Batal</button>
                        <button type="submit" :disabled="addModal.saving"
                            class="px-5 py-2 rounded-full spindo-red-gradient text-white text-xs font-extrabold shadow-sm hover:opacity-95 disabled:opacity-60 transition cursor-pointer">
                            <span x-text="addModal.saving ? 'Mengupload & Menyimpan...' : (selectedIkBatchCount > 1 ? ('Simpan ' + selectedIkBatchCount + ' Status IK') : 'Simpan Temuan Baru')"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- ==================== EDIT TEMUAN MODAL ==================== --}}
        <div x-show="editModal.open" x-cloak @keydown.escape.window="closeEdit()"
             class="no-print fixed inset-0 z-[95] flex items-center justify-center p-4">
            <div @click="closeEdit()" class="absolute inset-0 bg-black/55 backdrop-blur-xs"></div>
            <div @click.stop class="relative w-full max-w-2xl rounded-3xl bg-white dark:bg-[#14161A] border border-black/10 dark:border-white/10 shadow-2xl overflow-hidden max-h-[92vh] flex flex-col">
                {{-- Header --}}
                <div class="flex items-start justify-between gap-3 px-6 py-4 border-b border-neutral-100 dark:border-white/10">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="px-2 py-0.5 rounded-full bg-red-50 dark:bg-red-950/50 text-[#ED1B24] text-[10px] font-extrabold" x-text="editModal.unit"></span>
                            <span class="font-mono text-[11px] font-bold text-neutral-500" x-text="editModal.no_dok"></span>
                        </div>
                        <h3 class="text-base font-extrabold mt-1 truncate" x-text="editModal.nama_dok"></h3>
                        <p class="text-[11px] text-neutral-500 mt-0.5">Perubahan tersimpan permanen di Neon dan tidak tertimpa saat Google Sheets disinkronkan ulang.</p>
                    </div>
                    <button type="button" @click="closeEdit()" class="w-8 h-8 rounded-full bg-neutral-100 dark:bg-white/10 flex items-center justify-center hover:bg-neutral-200 dark:hover:bg-white/20 shrink-0 cursor-pointer">✕</button>
                </div>

                {{-- Body Form --}}
                <form @submit.prevent="saveEdit()" class="p-6 overflow-y-auto spindo-scroll space-y-4">
                    {{-- Nomor Dokumen IK Picker (Strictly constrained to Google Drive IK Folder List) --}}
                    <div id="editIkPickerBox" class="rounded-2xl bg-[#F8F9FA] dark:bg-white/[0.03] border border-black/8 dark:border-white/10 p-3.5 space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <label class="text-[11px] font-extrabold text-neutral-700 dark:text-neutral-200 uppercase">
                                Nomor Dokumen IK (List Google Drive IK)
                            </label>
                            <a :href="ikDriveFolderUrl || 'https://drive.google.com/drive/folders/16Uudl6SUY2v_p8WOCOLH3EUe8ZOtiioR'"
                               target="_blank" rel="noopener noreferrer"
                               class="text-[10.5px] font-bold text-[#ED1B24] hover:underline">
                                Buka Folder Drive IK (<span x-text="ikDriveOptions.length"></span> dok) ↗
                            </a>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-2xl bg-white dark:bg-[#14161A] border border-black/10 dark:border-white/12 px-3.5 py-2.5">
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="font-mono text-xs font-extrabold text-[#ED1B24]" x-text="form.no_dokumen || '—'"></span>
                                    <template x-if="selectedEditIkOption">
                                        <span class="px-1.5 py-0.5 rounded bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 text-[9.5px] font-extrabold">
                                            PDF Drive ✓
                                        </span>
                                    </template>
                                    <template x-if="!selectedEditIkOption">
                                        <span class="px-1.5 py-0.5 rounded bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 text-[9.5px] font-bold">
                                            Belum di List Drive IK
                                        </span>
                                    </template>
                                    <template x-if="selectedEditIkOption && selectedEditIkOption.folder">
                                        <span class="px-1.5 py-0.5 rounded bg-neutral-100 dark:bg-white/10 text-neutral-600 dark:text-neutral-300 text-[9.5px] font-bold" x-text="selectedEditIkOption.folder"></span>
                                    </template>
                                </div>
                                <p class="text-[11px] text-neutral-500 truncate mt-0.5"
                                   x-text="selectedEditIkOption ? selectedEditIkOption.title : 'Hanya dapat diubah dengan memilih Nomor Dokumen resmi dari list Google Drive IK.'"></p>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <button type="button"
                                    x-show="form.no_dokumen !== editModal.original_no_dok"
                                    @click="revertEditNoDok()"
                                    class="px-2.5 py-1.5 rounded-full bg-neutral-100 dark:bg-white/10 text-neutral-600 dark:text-neutral-300 hover:text-[#ED1B24] text-[10.5px] font-bold cursor-pointer transition">
                                    Batal Ubah
                                </button>
                                <button type="button"
                                    @click="toggleEditIkPicker()"
                                    class="px-3 py-1.5 rounded-full bg-[#111111] dark:bg-[#ED1B24] hover:opacity-90 text-white text-[11px] font-bold cursor-pointer transition"
                                    x-text="editIkPicker.open ? 'Tutup List' : 'Pilih No. Dok IK'">
                                </button>
                            </div>
                        </div>

                        <div x-show="editIkPicker.open" x-cloak class="space-y-2 pt-1">
                            <div class="relative">
                                <input type="text" x-ref="editIkSearchInput" x-model="editIkPicker.search"
                                    placeholder="Cari nomor dokumen IK, judul, atau subfolder (mis. 02-18, Welding, QCC, MTC)..."
                                    class="spindo-input w-full pl-9 rounded-2xl bg-white dark:bg-[#14161A]">
                                <svg class="w-4 h-4 text-neutral-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                            </div>

                            <div class="flex flex-wrap items-center gap-1">
                                <button type="button" @click="editIkPicker.folder = ''"
                                    :class="editIkPicker.folder === '' ? 'bg-[#111111] dark:bg-[#ED1B24] text-white' : 'bg-white dark:bg-white/10 text-neutral-600 dark:text-neutral-300'"
                                    class="px-2.5 py-1 rounded-full text-[10px] font-bold border border-black/5 dark:border-white/10 cursor-pointer transition">
                                    Semua (<span x-text="ikDriveOptions.length"></span>)
                                </button>
                                <template x-for="fl in editIkFolders" :key="fl">
                                    <button type="button" @click="editIkPicker.folder = fl"
                                        :class="editIkPicker.folder === fl ? 'bg-[#111111] dark:bg-[#ED1B24] text-white' : 'bg-white dark:bg-white/10 text-neutral-600 dark:text-neutral-300'"
                                        class="px-2.5 py-1 rounded-full text-[10px] font-bold border border-black/5 dark:border-white/10 cursor-pointer transition"
                                        x-text="fl"></button>
                                </template>
                            </div>

                            <div class="max-h-48 overflow-y-auto spindo-scroll rounded-xl border border-black/8 dark:border-white/10 bg-white dark:bg-[#14161A] divide-y divide-neutral-100 dark:divide-white/5">
                                <template x-for="opt in filteredEditIkOptions" :key="opt.id">
                                    <button type="button" @click="selectEditIkOption(opt)"
                                        :class="form.no_dokumen === opt.no_dok ? 'bg-red-50 dark:bg-red-950/40' : 'hover:bg-neutral-50 dark:hover:bg-white/[0.04]'"
                                        class="w-full text-left px-3 py-2 transition flex items-start justify-between gap-2 cursor-pointer">
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <span class="font-mono text-[11px] font-extrabold text-[#ED1B24]" x-text="opt.no_dok"></span>
                                                <span class="px-1.5 py-0.5 rounded bg-neutral-100 dark:bg-white/10 text-[9px] font-bold text-neutral-600 dark:text-neutral-300" x-text="opt.folder"></span>
                                            </div>
                                            <p class="text-[11px] font-semibold truncate mt-0.5 text-neutral-800 dark:text-neutral-200" x-text="opt.title"></p>
                                        </div>
                                        <span class="text-[10px] font-bold text-neutral-400 shrink-0" x-text="opt.rev !== '' ? ('Rev ' + opt.rev) : 'PDF'"></span>
                                    </button>
                                </template>
                                <div x-show="filteredEditIkOptions.length === 0" class="px-3 py-4 text-center text-xs text-neutral-500">
                                    Tidak ada dokumen IK di Google Drive yang cocok dengan kata kunci tersebut.
                                </div>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-neutral-500 uppercase mb-2">Status Audit</label>
                        <div class="grid grid-cols-3 gap-2">
                            <button type="button" @click="form.status = 'V'"
                                :class="form.status === 'V' ? 'bg-emerald-600 text-white border-emerald-600 shadow-sm' : 'bg-[#F8F9FA] dark:bg-white/5 border-black/8 dark:border-white/10 text-neutral-700 dark:text-neutral-300'"
                                class="py-2.5 px-3 rounded-2xl border text-xs font-extrabold transition cursor-pointer">
                                V • Sesuai (Closed)
                            </button>
                            <button type="button" @click="form.status = 'O'"
                                :class="form.status === 'O' ? 'bg-amber-500 text-white border-amber-500 shadow-sm' : 'bg-[#F8F9FA] dark:bg-white/5 border-black/8 dark:border-white/10 text-neutral-700 dark:text-neutral-300'"
                                class="py-2.5 px-3 rounded-2xl border text-xs font-extrabold transition cursor-pointer">
                                O • Temuan / Revisi
                            </button>
                            <button type="button" @click="form.status = 'X'"
                                :class="form.status === 'X' ? 'bg-[#ED1B24] text-white border-[#ED1B24] shadow-sm' : 'bg-[#F8F9FA] dark:bg-white/5 border-black/8 dark:border-white/10 text-neutral-700 dark:text-neutral-300'"
                                class="py-2.5 px-3 rounded-2xl border text-xs font-extrabold transition cursor-pointer">
                                X • Tidak Ada
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label class="block text-[11px] font-bold text-neutral-500 uppercase mb-1.5">Temuan</label>
                            <textarea x-model="form.temuan" rows="3" placeholder="Isi catatan temuan lapangan..."
                                class="w-full rounded-2xl border border-black/10 dark:border-white/12 bg-[#F8F9FA] dark:bg-white/5 px-3.5 py-2.5 text-xs focus:outline-none focus:border-[#ED1B24]"></textarea>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-neutral-500 uppercase mb-1.5">Keterangan / Tindak Lanjut</label>
                            <textarea x-model="form.keterangan" rows="3" placeholder="Misal: Sudah diganti Rev terbaru & dipasang..."
                                class="w-full rounded-2xl border border-black/10 dark:border-white/12 bg-[#F8F9FA] dark:bg-white/5 px-3.5 py-2.5 text-xs focus:outline-none focus:border-[#ED1B24]"></textarea>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-neutral-500 uppercase mb-1.5">Rev Dok</label>
                            <input type="text" x-model="form.rev_dok" placeholder="0 / 1 / 2" class="spindo-input w-full rounded-2xl">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-neutral-500 uppercase mb-1.5">PIC</label>
                            <input type="text" list="spindo-pic-list" x-model="form.pic" placeholder="Nama PIC" class="spindo-input w-full rounded-2xl">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-neutral-500 uppercase mb-1.5">Auditor</label>
                            <input type="text" list="spindo-auditor-list" x-model="form.auditor" placeholder="Nama Auditor" class="spindo-input w-full rounded-2xl">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-neutral-500 uppercase mb-1.5">Diupdate Oleh</label>
                            <input type="text" x-model="form.edited_by" placeholder="Nama Anda" class="spindo-input w-full rounded-2xl">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-neutral-500 uppercase mb-1.5">Lokasi Dokumen</label>
                            <input type="text" x-model="form.lokasi_dokumen" placeholder="Misal: area forming / panel welding" class="spindo-input w-full rounded-2xl">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-neutral-500 uppercase mb-1.5">Upload Foto Baru / Link Bukti</label>
                            <div class="flex items-center gap-2">
                                <input type="url" x-model="form.evidence_url" placeholder="https://..." class="spindo-input flex-1 rounded-2xl">
                                <label class="px-3 py-2 rounded-2xl bg-[#111111] dark:bg-white dark:text-[#111111] text-white text-[11px] font-bold cursor-pointer shrink-0">
                                    Upload
                                    <input type="file" accept="image/*,.pdf" class="hidden" @change="handleFileSelect($event, 'edit')">
                                </label>
                            </div>
                        </div>
                    </div>

                    <template x-if="editModal.previewUrl">
                        <div class="flex items-center gap-3 p-2.5 rounded-2xl bg-[#F8F9FA] dark:bg-white/5 border border-black/8 dark:border-white/10">
                            <img :src="editModal.previewUrl" alt="Preview" class="w-14 h-14 rounded-xl object-cover shrink-0">
                            <div class="min-w-0 flex-1">
                                <p class="text-xs font-bold truncate" x-text="editModal.fileName"></p>
                                <p class="text-[11px] text-emerald-600 font-semibold" x-text="editModal.fileSizeLabel"></p>
                            </div>
                            <button type="button" @click="clearFile('edit')" class="px-3 py-1 rounded-full bg-red-50 text-[#ED1B24] text-[11px] font-bold cursor-pointer">Batal Foto</button>
                        </div>
                    </template>

                    <div x-show="editModal.error" x-cloak class="rounded-2xl bg-red-50 dark:bg-red-950/50 border border-red-200 dark:border-red-900 px-3.5 py-2.5 text-xs font-semibold text-[#B91C1C] dark:text-red-300" x-text="editModal.error"></div>

                    <div class="pt-3 border-t border-neutral-100 dark:border-white/10 flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <button type="button" x-show="editModal.is_edited && !editModal.is_manual" @click="resetEdit()" :disabled="editModal.saving"
                                class="px-3.5 py-2 rounded-full bg-neutral-100 dark:bg-white/10 hover:bg-red-100 dark:hover:bg-red-950/50 text-neutral-600 dark:text-neutral-300 hover:text-[#ED1B24] text-xs font-bold transition cursor-pointer">
                                Reset ke Data Sheet
                            </button>
                            <button type="button" x-show="editModal.is_manual" @click="deleteManual()" :disabled="editModal.saving"
                                class="px-3.5 py-2 rounded-full bg-red-50 dark:bg-red-950/50 hover:bg-[#ED1B24] text-[#ED1B24] hover:text-white text-xs font-bold transition cursor-pointer">
                                Hapus Temuan Manual
                            </button>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" @click="closeEdit()"
                                class="px-4 py-2 rounded-full bg-neutral-100 dark:bg-white/10 text-xs font-bold hover:bg-neutral-200 dark:hover:bg-white/20 transition cursor-pointer">
                                Batal
                            </button>
                            <button type="submit" :disabled="editModal.saving"
                                class="px-5 py-2 rounded-full spindo-red-gradient text-white text-xs font-bold shadow-sm hover:opacity-95 disabled:opacity-60 transition cursor-pointer">
                                <span x-text="editModal.saving ? 'Menyimpan...' : 'Simpan Perubahan'"></span>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
// Client-side image compression so smartphone photos stay fast and well under 4.5 MB limit
async function compressImageIfNeeded(file) {
    if (!file || !file.type.startsWith('image/') || file.type === 'image/gif') {
        return file;
    }
    if (file.size <= 450 * 1024) {
        return file;
    }
    return new Promise((resolve) => {
        const img = new Image();
        const url = URL.createObjectURL(file);
        img.onload = () => {
            URL.revokeObjectURL(url);
            const maxDim = 1600;
            let { width, height } = img;
            if (width > maxDim || height > maxDim) {
                const ratio = Math.min(maxDim / width, maxDim / height);
                width = Math.round(width * ratio);
                height = Math.round(height * ratio);
            }
            const canvas = document.createElement('canvas');
            canvas.width = width;
            canvas.height = height;
            const ctx = canvas.getContext('2d');
            ctx.drawImage(img, 0, 0, width, height);
            canvas.toBlob((blob) => {
                if (!blob) return resolve(file);
                const name = file.name.replace(/\.[^.]+$/, '') + '.jpg';
                resolve(new File([blob], name, { type: 'image/jpeg' }));
            }, 'image/jpeg', 0.82);
        };
        img.onerror = () => {
            URL.revokeObjectURL(url);
            resolve(file);
        };
        img.src = url;
    });
}

window.temuanManager = function ({ rows, counts, formOptions, ikDriveOptions = [], ikDriveFolderUrl = '', autoEditId, csrfToken }) {
    const base = window.spindoTable({
        rows,
        searchKeys: ['audit_id','unit','kelompok','no_dok','nama_dok','pic','temuan','keterangan','auditor','lokasi'],
        filters: { unit: '', kelompok: '', has_ik_file: '' },
        defaultPerPage: 20,
    });

    return Object.defineProperties(base, Object.getOwnPropertyDescriptors({
        counts: { ...counts },
        formOptions,
        ikDriveOptions,
        ikDriveFolderUrl,
        csrfToken,
        toast: { show: false, type: 'success', message: '' },

        unitPicker: { open: false, search: '' },
        docPicker: { search: '', open: true },
        docStatusMap: {},
        docDetailsMap: {},
        editIkPicker: { open: false, search: '', folder: '' },

        addModal: {
            open: false,
            saving: false,
            error: '',
            file: null,
            previewUrl: '',
            fileName: '',
            fileSizeLabel: '',
        },
        addForm: {
            audit_day: String(new Date().getDate()).padStart(2, '0'),
            audit_month_num: String(new Date().getMonth() + 1).padStart(2, '0'),
            audit_year: String(new Date().getFullYear()),
            audit_date: `${new Date().getFullYear()}-${String(new Date().getMonth() + 1).padStart(2, '0')}-${String(new Date().getDate()).padStart(2, '0')}`,
            audit_month: formOptions.defaultMonth || `${new Date().getFullYear()}-${String(new Date().getMonth() + 1).padStart(2, '0')}`,
            unit_key: '',
            kelompok: '',
            unit_dashboard: '',
            mesin: '',
            selected_doc_id: null,
            jenis_dokumen: 'Instruksi Kerja',
            no_dokumen: '',
            nama_dokumen: '',
            rev_dok: '',
            status: 'O',
            temuan: '',
            keterangan: '',
            pic: '',
            auditor: localStorage.getItem('spindo-ik-editor') || '',
            lokasi_dokumen: '',
            evidence_url: '',
        },

        editModal: {
            open: false,
            saving: false,
            error: '',
            id: null,
            unit: '',
            no_dok: '',
            original_no_dok: '',
            nama_dok: '',
            is_edited: false,
            is_manual: false,
            prevStatus: '',
            prevHasEv: false,
            file: null,
            previewUrl: '',
            fileName: '',
            fileSizeLabel: '',
        },
        form: {
            no_dokumen: '',
            status: 'O',
            temuan: '',
            keterangan: '',
            rev_dok: '',
            pic: '',
            auditor: '',
            lokasi_dokumen: '',
            evidence_url: '',
            edited_by: localStorage.getItem('spindo-ik-editor') || '',
        },

        get editIkFolders() {
            const set = new Set();
            for (const o of (this.ikDriveOptions || [])) {
                if (o.folder) set.add(o.folder);
            }
            return Array.from(set).sort((a, b) => a.localeCompare(b, 'id'));
        },

        get selectedEditIkOption() {
            const norm = (s) => String(s || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
            const target = norm(this.form.no_dokumen);
            if (!target) return null;
            return (this.ikDriveOptions || []).find((o) => norm(o.no_dok) === target) || null;
        },

        get filteredEditIkOptions() {
            const needle = (this.editIkPicker.search || '').trim().toLowerCase();
            const fld = this.editIkPicker.folder || '';
            return (this.ikDriveOptions || [])
                .filter((o) => (!fld || o.folder === fld))
                .filter((o) => {
                    if (!needle) return true;
                    return (
                        String(o.no_dok || '').toLowerCase().includes(needle) ||
                        String(o.title || '').toLowerCase().includes(needle) ||
                        String(o.folder || '').toLowerCase().includes(needle) ||
                        String(o.file_name || '').toLowerCase().includes(needle)
                    );
                })
                .slice(0, 120);
        },

        toggleEditIkPicker() {
            this.editIkPicker.open = !this.editIkPicker.open;
            if (this.editIkPicker.open) {
                this.$nextTick(() => this.$refs.editIkSearchInput?.focus());
            }
        },

        selectEditIkOption(opt) {
            this.form.no_dokumen = opt.no_dok;
            this.editModal.no_dok = opt.no_dok;
            if ((!this.form.rev_dok || this.form.rev_dok === '-') && opt.rev !== '') {
                this.form.rev_dok = String(opt.rev);
            }
            this.editIkPicker.open = false;
            this.editIkPicker.search = '';
        },

        revertEditNoDok() {
            this.form.no_dokumen = this.editModal.original_no_dok;
            this.editModal.no_dok = this.editModal.original_no_dok || '—';
        },

        init() {
            this.$watch('q', () => { this.page = 1; });
            if (autoEditId) {
                const target = this.rows.find(r => Number(r.id) === Number(autoEditId));
                if (target) {
                    this.$nextTick(() => this.openEdit(target));
                }
            }
        },

        get unitPickerLabel() {
            if (this.filters.unit) return this.filters.unit;
            if (this.filters.kelompok) return this.filters.kelompok;
            return 'Semua Unit / Area';
        },

        get filteredUnitGroups() {
            const needle = (this.unitPicker.search || '').trim().toLowerCase();
            const kelMap = new Map();
            const unitMap = new Map();

            for (const r of this.rows) {
                const kel = String(r.kelompok || '').trim();
                const unit = String(r.unit || '').trim();
                if (kel) {
                    kelMap.set(kel, (kelMap.get(kel) || 0) + 1);
                }
                if (unit) {
                    if (!unitMap.has(unit)) {
                        unitMap.set(unit, { name: unit, kelompok: kel, count: 0 });
                    }
                    unitMap.get(unit).count++;
                }
            }

            let kelompoks = Array.from(kelMap.entries())
                .map(([name, count]) => ({ name, count }))
                .sort((a, b) => a.name.localeCompare(b.name, 'id', { numeric: true }));

            let units = Array.from(unitMap.values())
                .sort((a, b) => a.name.localeCompare(b.name, 'id', { numeric: true }));

            if (needle) {
                kelompoks = kelompoks.filter(g => g.name.toLowerCase().includes(needle));
                units = units.filter(u =>
                    u.name.toLowerCase().includes(needle) ||
                    u.kelompok.toLowerCase().includes(needle)
                );
            }

            return { kelompoks, units };
        },

        toggleUnitPicker() {
            this.unitPicker.open = !this.unitPicker.open;
            if (this.unitPicker.open) {
                this.$nextTick(() => {
                    this.$refs.unitSearchInput?.focus();
                });
            }
        },

        applyUnitFilter(unitName) {
            this.filters.kelompok = '';
            this.filters.unit = unitName;
            this.page = 1;
            this.unitPicker.open = false;
            this.unitPicker.search = '';
        },

        applyAreaFilter(areaName) {
            this.filters.unit = '';
            this.filters.kelompok = areaName;
            this.page = 1;
            this.unitPicker.open = false;
            this.unitPicker.search = '';
        },

        clearUnitFilter() {
            this.filters.unit = '';
            this.filters.kelompok = '';
            this.page = 1;
            this.unitPicker.open = false;
            this.unitPicker.search = '';
        },

        selectFirstUnitMatch() {
            const g = this.filteredUnitGroups;
            if (g.units.length > 0) {
                this.applyUnitFilter(g.units[0].name);
            } else if (g.kelompoks.length > 0) {
                this.applyAreaFilter(g.kelompoks[0].name);
            }
        },

        get unitMasterDocs() {
            const selUnit = (this.addForm.unit_dashboard || '').trim().toLowerCase();
            const selMesin = (this.addForm.mesin || '').trim().toLowerCase();
            if (!selUnit && !selMesin) {
                return [];
            }
            const list = this.formOptions.masterDocs || [];
            // Strict match against selected Mesin (Col B in sheet Master) first, then Unit Dashboard
            if (selMesin) {
                const exactMesin = list.filter((d) => String(d.mesin || '').trim().toLowerCase() === selMesin);
                if (exactMesin.length > 0) {
                    return exactMesin;
                }
            }
            return list.filter((d) => String(d.unit || '').trim().toLowerCase() === selUnit);
        },

        get filteredMasterDocs() {
            const needle = (this.docPicker.search || '').trim().toLowerCase();
            let list = this.unitMasterDocs;
            if (needle) {
                list = list.filter((d) =>
                    String(d.no_dok || '').toLowerCase().includes(needle) ||
                    String(d.nama_dok || '').toLowerCase().includes(needle) ||
                    String(d.jenis || '').toLowerCase().includes(needle) ||
                    String(d.mesin || d.unit || '').toLowerCase().includes(needle)
                );
            }
            return list;
        },

        get selectedIkBatchCount() {
            return Object.values(this.docStatusMap || {}).filter((s) => ['O', 'X', 'V'].includes(s)).length;
        },

        get selectedIkStatusSummary() {
            const sum = { o: 0, x: 0, v: 0 };
            Object.values(this.docStatusMap || {}).forEach((s) => {
                if (s === 'O') sum.o++;
                else if (s === 'X') sum.x++;
                else if (s === 'V') sum.v++;
            });
            return sum;
        },

        getDocDetail(doc) {
            const key = String(doc.id);
            if (!this.docDetailsMap[key]) {
                return {
                    temuan: '',
                    keterangan: '',
                    lokasi_dokumen: (doc.lokasi && doc.lokasi !== '-') ? doc.lokasi : '',
                    file: null,
                    previewUrl: '',
                    fileName: '',
                    fileSizeLabel: '',
                };
            }
            return this.docDetailsMap[key];
        },

        ensureDocDetail(doc) {
            const key = String(doc.id);
            if (!this.docDetailsMap[key]) {
                this.docDetailsMap = {
                    ...this.docDetailsMap,
                    [key]: {
                        temuan: '',
                        keterangan: '',
                        lokasi_dokumen: (doc.lokasi && doc.lokasi !== '-') ? doc.lokasi : '',
                        file: null,
                        previewUrl: '',
                        fileName: '',
                        fileSizeLabel: '',
                    },
                };
            }
            return this.docDetailsMap[key];
        },

        updateDocDetail(doc, field, value) {
            const key = String(doc.id);
            const cur = this.ensureDocDetail(doc);
            this.docDetailsMap = {
                ...this.docDetailsMap,
                [key]: { ...cur, [field]: value },
            };
            if (String(this.addForm.selected_doc_id) === key && ['temuan', 'keterangan', 'lokasi_dokumen'].includes(field)) {
                this.addForm[field] = value;
            }
        },

        async handleDocFileSelect(event, doc) {
            const raw = event.target.files?.[0];
            if (!raw) return;
            const processed = await compressImageIfNeeded(raw);
            const key = String(doc.id);
            const cur = this.ensureDocDetail(doc);
            if (cur.previewUrl) URL.revokeObjectURL(cur.previewUrl);
            this.docDetailsMap = {
                ...this.docDetailsMap,
                [key]: {
                    ...cur,
                    file: processed,
                    fileName: processed.name,
                    fileSizeLabel: (processed.size / 1024).toFixed(0) + ' KB • Siap diupload',
                    previewUrl: processed.type.startsWith('image/') ? URL.createObjectURL(processed) : '',
                },
            };
            event.target.value = '';
        },

        clearDocFile(doc) {
            const key = String(doc.id);
            const cur = this.docDetailsMap[key];
            if (!cur) return;
            if (cur.previewUrl) URL.revokeObjectURL(cur.previewUrl);
            this.docDetailsMap = {
                ...this.docDetailsMap,
                [key]: { ...cur, file: null, previewUrl: '', fileName: '', fileSizeLabel: '' },
            };
        },

        clearAllDocFiles() {
            Object.values(this.docDetailsMap || {}).forEach((d) => {
                if (d?.previewUrl) URL.revokeObjectURL(d.previewUrl);
            });
            this.docDetailsMap = {};
        },

        setDocStatus(doc, status) {
            const next = { ...(this.docStatusMap || {}) };
            if (next[doc.id] === status) {
                delete next[doc.id];
                this.docStatusMap = next;
                return;
            }
            next[doc.id] = status;
            this.docStatusMap = next;
            this.ensureDocDetail(doc);
            this.selectMasterDoc(doc, status);
        },

        setActiveAddStatus(status) {
            this.addForm.status = status;
            if (this.addForm.selected_doc_id) {
                this.docStatusMap = { ...(this.docStatusMap || {}), [this.addForm.selected_doc_id]: status };
            }
        },

        clearBatchStatusSelection() {
            this.docStatusMap = {};
            this.clearAllDocFiles();
        },

        showToast(message, type = 'success') {
            this.toast = { show: true, type, message };
            setTimeout(() => { this.toast.show = false; }, 5500);
        },

        openAdd() {
            this.clearFile('add');
            this.clearAllDocFiles();
            this.docPicker.search = '';
            this.docStatusMap = {};
            this.addModal.error = '';
            this.addModal.saving = false;
            const now = new Date();
            const defYear = String(now.getFullYear());
            const defMonth = String(now.getMonth() + 1).padStart(2, '0');
            const defDay = String(now.getDate()).padStart(2, '0');
            this.addForm = {
                audit_day: defDay,
                audit_month_num: defMonth,
                audit_year: defYear,
                audit_date: `${defYear}-${defMonth}-${defDay}`,
                audit_month: `${defYear}-${defMonth}`,
                unit_key: '',
                kelompok: '',
                unit_dashboard: '',
                mesin: '',
                selected_doc_id: null,
                jenis_dokumen: 'Instruksi Kerja',
                no_dokumen: '',
                nama_dokumen: '',
                rev_dok: '',
                status: 'O',
                temuan: '',
                keterangan: '',
                pic: '',
                auditor: localStorage.getItem('spindo-ik-editor') || '',
                lokasi_dokumen: '',
                evidence_url: '',
            };
            this.addModal.open = true;
        },

        get addAuditYears() {
            const cur = new Date().getFullYear();
            const years = [];
            for (let y = Math.min(2024, cur - 2); y <= Math.max(2030, cur + 2); y++) {
                years.push(String(y));
            }
            return years;
        },

        get addAuditDays() {
            const y = parseInt(this.addForm.audit_year, 10) || new Date().getFullYear();
            const m = parseInt(this.addForm.audit_month_num, 10) || 1;
            const maxDay = new Date(y, m, 0).getDate();
            const list = [];
            for (let d = 1; d <= maxDay; d++) {
                list.push(String(d).padStart(2, '0'));
            }
            return list;
        },

        syncAddAuditDate() {
            const y = parseInt(this.addForm.audit_year, 10) || new Date().getFullYear();
            const m = parseInt(this.addForm.audit_month_num, 10) || 1;
            const maxDay = new Date(y, m, 0).getDate();
            let d = parseInt(this.addForm.audit_day, 10) || 1;
            if (d > maxDay) {
                d = maxDay;
                this.addForm.audit_day = String(d).padStart(2, '0');
            }
            const mm = String(m).padStart(2, '0');
            const dd = String(d).padStart(2, '0');
            this.addForm.audit_month = `${y}-${mm}`;
            this.addForm.audit_date = `${y}-${mm}-${dd}`;
        },

        closeAdd() {
            if (!this.addModal.saving) {
                this.addModal.open = false;
            }
        },

        onUnitChange() {
            const parts = (this.addForm.unit_key || '').split('||');
            this.addForm.kelompok = parts[0] || '';
            this.addForm.unit_dashboard = parts[1] || '';
            this.addForm.mesin = parts[2] || parts[1] || '';
            this.docPicker.search = '';
            this.docStatusMap = {};
            this.clearAllDocFiles();
            this.addForm.selected_doc_id = null;
            this.addForm.no_dokumen = '';
            this.addForm.nama_dokumen = '';
            this.addForm.rev_dok = '';
        },

        selectMasterDoc(doc, forcedStatus = null) {
            this.addForm.selected_doc_id = doc.id;
            this.addForm.no_dokumen = doc.no_dok || '';
            this.addForm.nama_dokumen = doc.nama_dok || '';
            this.addForm.jenis_dokumen = doc.jenis || 'Instruksi Kerja';
            this.addForm.rev_dok = doc.rev && doc.rev !== '-' ? doc.rev : '';
            if (forcedStatus && ['O', 'X', 'V'].includes(forcedStatus)) {
                this.addForm.status = forcedStatus;
            } else if (this.docStatusMap[doc.id]) {
                this.addForm.status = this.docStatusMap[doc.id];
            } else if (doc.latest_status && ['O', 'X', 'V'].includes(doc.latest_status)) {
                this.addForm.status = doc.latest_status;
            }
            if (doc.pic && doc.pic !== '-') this.addForm.pic = doc.pic;
            if (doc.lokasi && doc.lokasi !== '-') this.addForm.lokasi_dokumen = doc.lokasi;
        },

        async handleFileSelect(event, target) {
            const raw = event.target.files?.[0];
            if (!raw) return;
            const processed = await compressImageIfNeeded(raw);
            const modal = target === 'add' ? this.addModal : this.editModal;
            if (modal.previewUrl) URL.revokeObjectURL(modal.previewUrl);
            modal.file = processed;
            modal.fileName = processed.name;
            modal.fileSizeLabel = (processed.size / 1024).toFixed(0) + ' KB • Siap diupload';
            modal.previewUrl = processed.type.startsWith('image/') ? URL.createObjectURL(processed) : '';
            event.target.value = '';
        },

        clearFile(target) {
            const modal = target === 'add' ? this.addModal : this.editModal;
            if (modal.previewUrl) URL.revokeObjectURL(modal.previewUrl);
            modal.file = null;
            modal.previewUrl = '';
            modal.fileName = '';
            modal.fileSizeLabel = '';
        },

        async saveAdd() {
            if (!this.addForm.unit_dashboard) {
                this.addModal.error = 'Silakan pilih Unit / Mesin terlebih dahulu.';
                return;
            }
            const batchEntries = Object.entries(this.docStatusMap || {})
                .filter(([, st]) => ['O', 'X', 'V'].includes(st));
            if (batchEntries.length === 0 && !this.addForm.nama_dokumen.trim()) {
                this.addModal.error = 'Silakan pilih minimal satu Dokumen IK dari list Master atau isi Nama Dokumen.';
                return;
            }
            this.addModal.saving = true;
            this.addModal.error = '';
            if (this.addForm.auditor.trim()) {
                localStorage.setItem('spindo-ik-editor', this.addForm.auditor.trim());
            }

            try {
                const fd = new FormData();
                this.syncAddAuditDate();
                Object.entries(this.addForm).forEach(([k, v]) => {
                    if (!['unit_key', 'selected_doc_id', 'audit_day', 'audit_month_num', 'audit_year'].includes(k) && v !== null && v !== undefined) {
                        fd.append(k, String(v));
                    }
                });

                if (batchEntries.length >= 1) {
                    const docsById = new Map((this.unitMasterDocs || []).map((d) => [String(d.id), d]));
                    const itemsPayload = batchEntries.map(([docId, st], idx) => {
                        const doc = docsById.get(String(docId));
                        const det = this.docDetailsMap[String(docId)] || {};
                        const isPrimary = String(docId) === String(this.addForm.selected_doc_id);
                        const fileKey = String(idx);
                        if (det.file) {
                            fd.append(`evidence_files[${fileKey}]`, det.file, det.file.name);
                        }
                        return {
                            file_key: fileKey,
                            no_dokumen: isPrimary ? (this.addForm.no_dokumen || doc?.no_dok || '') : (doc?.no_dok || ''),
                            nama_dokumen: isPrimary ? (this.addForm.nama_dokumen || doc?.nama_dok || '') : (doc?.nama_dok || ''),
                            jenis_dokumen: isPrimary ? (this.addForm.jenis_dokumen || doc?.jenis || 'Instruksi Kerja') : (doc?.jenis || 'Instruksi Kerja'),
                            rev_dok: isPrimary ? (this.addForm.rev_dok || (doc?.rev !== '-' ? doc?.rev : '')) : (doc?.rev && doc.rev !== '-' ? doc.rev : ''),
                            status: st,
                            pic: isPrimary ? (this.addForm.pic || (doc?.pic !== '-' ? doc?.pic : '')) : (doc?.pic && doc.pic !== '-' ? doc.pic : ''),
                            lokasi_dokumen: (det.lokasi_dokumen !== undefined && det.lokasi_dokumen !== '') ? det.lokasi_dokumen : (isPrimary ? (this.addForm.lokasi_dokumen || '') : ((doc?.lokasi && doc.lokasi !== '-') ? doc.lokasi : '')),
                            temuan: (det.temuan !== undefined && det.temuan !== '') ? det.temuan : (isPrimary ? (this.addForm.temuan || '') : ''),
                            keterangan: (det.keterangan !== undefined && det.keterangan !== '') ? det.keterangan : (isPrimary ? (this.addForm.keterangan || '') : ''),
                            is_primary: isPrimary,
                        };
                    }).filter((it) => it.nama_dokumen.trim() !== '');
                    fd.append('items_json', JSON.stringify(itemsPayload));
                }

                if (this.addModal.file) {
                    fd.append('evidence_file', this.addModal.file, this.addModal.file.name);
                }

                const resp = await fetch('/temuan', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: fd,
                });
                const data = await resp.json();
                if (!resp.ok || !data.ok) {
                    this.addModal.error = data.message || 'Gagal menyimpan temuan baru.';
                    return;
                }

                const createdList = Array.isArray(data.records) && data.records.length ? data.records : [data.record];
                for (const rec of [...createdList].reverse()) {
                    if (!rec) continue;
                    this.rows.unshift(rec);
                    this.adjustCounts('', rec.status_raw, false, Boolean(rec.evidence_url));
                }
                this.page = 1;
                this.clearFile('add');
                this.clearAllDocFiles();
                this.docStatusMap = {};
                this.addModal.open = false;
                this.showToast(data.message || 'Temuan baru berhasil ditambahkan.', 'success');
            } catch (err) {
                this.addModal.error = 'Koneksi gagal: ' + err.message;
            } finally {
                this.addModal.saving = false;
            }
        },

        openEdit(row) {
            this.clearFile('edit');
            const cleanNoDok = (row.no_dok && row.no_dok !== '—') ? String(row.no_dok) : '';
            this.editIkPicker = { open: false, search: '', folder: '' };
            this.editModal = {
                open: true,
                saving: false,
                error: '',
                id: row.id,
                unit: row.unit + ' • ' + row.kelompok,
                no_dok: row.no_dok,
                original_no_dok: cleanNoDok,
                nama_dok: row.nama_dok,
                is_edited: Boolean(row.is_edited),
                is_manual: Boolean(row.is_manual),
                prevStatus: row.status_raw || (row.status !== '-' ? row.status : ''),
                prevHasEv: Boolean(row.evidence_url),
                file: null,
                previewUrl: '',
                fileName: '',
                fileSizeLabel: '',
            };
            this.form = {
                no_dokumen: cleanNoDok,
                status: ['V', 'O', 'X'].includes(row.status) ? row.status : 'O',
                temuan: row.temuan || '',
                keterangan: row.keterangan || '',
                rev_dok: row.rev_raw !== undefined ? row.rev_raw : (row.rev === '-' ? '' : row.rev),
                pic: row.pic_raw !== undefined ? row.pic_raw : (row.pic === '-' ? '' : row.pic),
                auditor: row.auditor_raw !== undefined ? row.auditor_raw : (row.auditor === '-' ? '' : row.auditor),
                lokasi_dokumen: row.lokasi_raw !== undefined ? row.lokasi_raw : (row.lokasi === '-' ? '' : row.lokasi),
                evidence_url: row.evidence_url || '',
                edited_by: row.edited_by || localStorage.getItem('spindo-ik-editor') || '',
            };
        },

        closeEdit() {
            if (!this.editModal.saving) {
                this.editModal.open = false;
            }
        },

        adjustCounts(oldStatus, newStatus, oldEv, newEv) {
            const dec = (s) => {
                if (s === 'V') this.counts.v = Math.max(0, this.counts.v - 1);
                else if (s === 'O') this.counts.o = Math.max(0, this.counts.o - 1);
                else if (s === 'X') this.counts.x = Math.max(0, this.counts.x - 1);
            };
            const inc = (s) => {
                if (s === 'V') this.counts.v++;
                else if (s === 'O') this.counts.o++;
                else if (s === 'X') this.counts.x++;
            };
            if (oldStatus !== newStatus) {
                dec(oldStatus);
                inc(newStatus);
            }
            if (!oldEv && newEv) this.counts.ev++;
            if (oldEv && !newEv) this.counts.ev = Math.max(0, this.counts.ev - 1);
        },

        async saveEdit() {
            this.editModal.saving = true;
            this.editModal.error = '';
            if (this.form.edited_by.trim()) {
                localStorage.setItem('spindo-ik-editor', this.form.edited_by.trim());
            }

            try {
                const fd = new FormData();
                Object.entries(this.form).forEach(([k, v]) => {
                    fd.append(k, v != null ? String(v) : '');
                });
                if (this.editModal.file) {
                    fd.append('evidence_file', this.editModal.file, this.editModal.file.name);
                }

                const resp = await fetch(`/temuan/${this.editModal.id}`, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: fd,
                });
                const data = await resp.json();
                if (!resp.ok || !data.ok) {
                    this.editModal.error = data.message || 'Gagal menyimpan perubahan.';
                    return;
                }

                const idx = this.rows.findIndex(r => Number(r.id) === Number(this.editModal.id));
                if (idx !== -1) {
                    const updated = { ...this.rows[idx], ...data.record };
                    this.rows.splice(idx, 1, updated);
                    this.adjustCounts(
                        this.editModal.prevStatus,
                        data.record.status_raw,
                        this.editModal.prevHasEv,
                        Boolean(data.record.evidence_url)
                    );
                }

                this.clearFile('edit');
                this.editModal.open = false;
                this.showToast(data.message || 'Temuan berhasil diperbarui.', 'success');
            } catch (err) {
                this.editModal.error = 'Koneksi gagal: ' + err.message;
            } finally {
                this.editModal.saving = false;
            }
        },

        async resetEdit() {
            this.editModal.saving = true;
            this.editModal.error = '';
            try {
                const resp = await fetch(`/temuan/${this.editModal.id}/reset`, {
                    method: 'DELETE',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken },
                });
                const data = await resp.json();
                if (!resp.ok || !data.ok) {
                    this.editModal.error = data.message || 'Gagal mereset data.';
                    return;
                }
                window.location.reload();
            } catch (err) {
                this.editModal.error = 'Koneksi gagal: ' + err.message;
            } finally {
                this.editModal.saving = false;
            }
        },

        async deleteManual() {
            this.editModal.saving = true;
            this.editModal.error = '';
            try {
                const resp = await fetch(`/temuan/${this.editModal.id}`, {
                    method: 'DELETE',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken },
                });
                const data = await resp.json();
                if (!resp.ok || !data.ok) {
                    this.editModal.error = data.message || 'Gagal menghapus temuan.';
                    return;
                }
                const idx = this.rows.findIndex(r => Number(r.id) === Number(this.editModal.id));
                if (idx !== -1) {
                    this.rows.splice(idx, 1);
                    this.adjustCounts(this.editModal.prevStatus, '', this.editModal.prevHasEv, false);
                }
                this.editModal.open = false;
                this.showToast(data.message || 'Temuan manual dihapus.', 'success');
            } catch (err) {
                this.editModal.error = 'Koneksi gagal: ' + err.message;
            } finally {
                this.editModal.saving = false;
            }
        },
    }));
};
</script>
@endpush
