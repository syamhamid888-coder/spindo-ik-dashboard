@extends('layouts.app')

@section('title', 'Print IK — Google Drive Library')

@section('content')
    <div x-data="printIkManager({
            files: @js($files),
         })">
        {{-- Top Header --}}
        <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3 mb-5">
            <div>
                <div class="flex items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-red-50 dark:bg-red-950/50 text-[#ED1B24] text-[10px] font-extrabold">
                        GOOGLE DRIVE IK LIBRARY
                    </span>
                    <span class="text-[11px] text-neutral-500">Diambil live: {{ $fetchedAt }}</span>
                </div>
                <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight mt-1">Print Instruksi Kerja (IK)</h1>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('print-ik', ['refresh' => 1]) }}"
                   class="inline-flex items-center gap-1.5 px-4 py-2 rounded-full bg-white dark:bg-[#14161A] border border-black/8 dark:border-white/10 text-xs font-bold hover:border-[#ED1B24]/50 transition shadow-xs">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 00-9-9 9.75 9.75 0 00-6.74 2.74L3 8m0-5v5h5M3 12a9 9 0 009 9 9.75 9.75 0 006.74-2.74L21 16m-5 0h5v5"/></svg>
                    Refresh Folder Drive
                </a>
                <a href="{{ $folderUrl }}" target="_blank" rel="noopener"
                   class="inline-flex items-center gap-1.5 px-4 py-2 rounded-full bg-[#111111] dark:bg-white dark:text-[#111111] text-white text-xs font-bold hover:opacity-90 transition">
                    Buka Folder Google Drive ↗
                </a>
            </div>
        </div>

        @if ($error)
            <div class="mb-5 rounded-2xl bg-red-50 dark:bg-red-950/50 border border-red-200 dark:border-red-900 px-4 py-3 text-xs font-semibold text-[#B91C1C] dark:text-red-300">
                {{ $error }}
            </div>
        @endif

        {{-- Summary Strip --}}
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-5">
            <div class="rounded-3xl spindo-red-gradient text-white p-4 shadow-md">
                <span class="text-[11px] font-semibold text-white/85">TOTAL FILE IK (PDF)</span>
                <p class="text-2xl font-extrabold mt-1">{{ count($files) }}</p>
                <span class="text-[10px] text-white/75">Siap cetak langsung dari Drive</span>
            </div>
            <div class="bento-card p-4">
                <span class="text-[11px] font-bold text-[#ED1B24]">IK AREA TUBING</span>
                <p class="text-2xl font-extrabold mt-1" x-text="tubingCount"></p>
                <span class="text-[10px] text-neutral-500">Tubing Eksisting &amp; Ekspansi</span>
            </div>
            <div class="bento-card p-4">
                <span class="text-[11px] font-bold text-neutral-500">UNIT MESIN TERHUBUNG</span>
                <p class="text-2xl font-extrabold mt-1">{{ count($unitList) }}</p>
                <span class="text-[10px] text-neutral-500">Auto-match dari Master IK</span>
            </div>
            <div class="bento-card p-4">
                <span class="text-[11px] font-bold text-emerald-600">HASIL FILTER SAAT INI</span>
                <p class="text-2xl font-extrabold mt-1" x-text="filteredFiles.length"></p>
                <span class="text-[10px] text-neutral-500">Klik Print IK untuk cetak</span>
            </div>
        </div>

        {{-- Search, Filters & Table --}}
        <div class="bento-card p-5">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 mb-4">
                <div class="relative flex-1 max-w-md">
                    <input type="text" x-model="search" placeholder="Cari No Dokumen, Nama IK, Mesin (mis. 02-15, Welding, Mill 507)..."
                           class="spindo-input w-full pl-9">
                    <svg class="w-4 h-4 text-neutral-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <select x-model="kelompokFilter" @change="page = 1" class="spindo-input font-semibold cursor-pointer">
                        <option value="all">Semua Kelompok</option>
                        <option value="tubing">Tubing Focus</option>
                        @foreach ($kelompokList as $k)
                            <option value="{{ $k }}">{{ $k }}</option>
                        @endforeach
                    </select>

                    <select x-model="unitFilter" @change="page = 1" class="spindo-input font-semibold cursor-pointer">
                        <option value="">Semua Mesin / Unit</option>
                        @foreach ($unitList as $u)
                            <option value="{{ $u }}">{{ $u }}</option>
                        @endforeach
                    </select>

                    <select x-model="prefixFilter" @change="page = 1" class="spindo-input font-semibold cursor-pointer">
                        <option value="">Semua Kode</option>
                        @foreach ($prefixList as $p)
                            <option value="{{ $p }}">{{ $p }}</option>
                        @endforeach
                    </select>

                    <button type="button" x-show="search || kelompokFilter !== 'all' || unitFilter || prefixFilter"
                            @click="resetFilters()"
                            class="px-3 py-2 rounded-full bg-neutral-100 dark:bg-white/10 text-xs font-bold hover:bg-[#ED1B24] hover:text-white transition cursor-pointer">
                        Reset
                    </button>
                </div>
            </div>

            <div class="overflow-x-auto spindo-scroll">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-neutral-100 dark:border-white/10 text-[11px] text-neutral-500 uppercase">
                            <th class="py-2.5 px-3">No Dokumen</th>
                            <th class="py-2.5 px-3">Nama Instruksi Kerja (File Drive)</th>
                            <th class="py-2.5 px-3">Mesin / Kelompok Terkait</th>
                            <th class="py-2.5 px-3">Rev</th>
                            <th class="py-2.5 px-3 text-right">Aksi Cetak</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral-100 dark:divide-white/5">
                        <template x-for="f in pageItems" :key="f.id">
                            <tr class="hover:bg-neutral-50 dark:hover:bg-white/[0.02] transition">
                                <td class="py-3 px-3 whitespace-nowrap">
                                    <span class="font-mono text-[11px] font-bold text-[#ED1B24]" x-text="f.no_dok"></span>
                                    <span class="block text-[10px] text-neutral-500 mt-0.5" x-text="f.prefix + ' • ' + f.ext"></span>
                                </td>
                                <td class="py-3 px-3 max-w-md">
                                    <span class="font-bold text-neutral-900 dark:text-white block" x-text="f.title"></span>
                                    <span class="text-[10px] text-neutral-500 block truncate" :title="f.file_name" x-text="f.file_name"></span>
                                </td>
                                <td class="py-3 px-3 max-w-xs">
                                    <template x-if="f.units.length > 0">
                                        <div class="flex flex-wrap gap-1">
                                            <template x-for="u in f.units.slice(0, 5)" :key="u">
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                                      :class="f.is_tubing ? 'bg-red-50 dark:bg-red-950/50 text-[#ED1B24]' : 'bg-neutral-100 dark:bg-white/10 text-neutral-700 dark:text-neutral-300'"
                                                      x-text="u"></span>
                                            </template>
                                            <span x-show="f.units.length > 5" class="px-2 py-0.5 rounded-full bg-neutral-100 dark:bg-white/10 text-[10px] font-bold text-neutral-500"
                                                  x-text="'+' + (f.units.length - 5)"></span>
                                        </div>
                                    </template>
                                    <template x-if="f.units.length === 0">
                                        <span class="text-[11px] text-neutral-400">Umum / Plant</span>
                                    </template>
                                </td>
                                <td class="py-3 px-3 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded-full bg-neutral-100 dark:bg-white/10 text-[10px] font-bold"
                                          x-text="f.rev !== '' ? ('Rev ' + f.rev) : '—'"></span>
                                </td>
                                <td class="py-3 px-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button type="button" @click="quickPrint(f)" :disabled="printingId === f.id"
                                            class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full spindo-red-gradient text-white text-[11px] font-extrabold shadow-xs hover:opacity-95 disabled:opacity-60 transition cursor-pointer">
                                            <svg class="w-3.5 h-3.5" :class="printingId === f.id && 'animate-spin'" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6z"/>
                                            </svg>
                                            <span x-text="printingId === f.id ? 'Memuat...' : 'Print IK'"></span>
                                        </button>
                                        <button type="button" @click="openPreview(f)"
                                            class="px-3 py-1.5 rounded-full bg-neutral-100 dark:bg-white/10 text-neutral-800 dark:text-neutral-200 hover:bg-[#111111] hover:text-white text-[11px] font-bold transition cursor-pointer">
                                            Preview
                                        </button>
                                        <a :href="f.proxy_download_url" title="Download PDF"
                                           class="w-8 h-8 rounded-full bg-neutral-100 dark:bg-white/10 text-neutral-600 dark:text-neutral-300 hover:bg-emerald-600 hover:text-white inline-flex items-center justify-center transition">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3"/></svg>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        </template>
                        <tr x-show="pageItems.length === 0">
                            <td colspan="5" class="py-10 text-center text-neutral-500">Tidak ada file IK yang cocok dengan filter pencarian.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            {{-- Pagination --}}
            <div class="mt-4 pt-4 border-t border-neutral-100 dark:border-white/10 flex flex-wrap items-center justify-between gap-3 text-xs">
                <span class="text-neutral-500">Menampilkan <strong x-text="startIdx + '–' + endIdx"></strong> dari <strong x-text="filteredFiles.length"></strong> dokumen IK</span>
                <div class="flex items-center gap-1">
                    <button type="button" @click="if (page > 1) page--" :disabled="page <= 1"
                            class="px-3 py-1.5 rounded-full bg-neutral-100 dark:bg-white/10 font-bold disabled:opacity-40 cursor-pointer">Prev</button>
                    <span class="px-3 py-1.5 font-bold" x-text="page + ' / ' + totalPages"></span>
                    <button type="button" @click="if (page < totalPages) page++" :disabled="page >= totalPages"
                            class="px-3 py-1.5 rounded-full bg-neutral-100 dark:bg-white/10 font-bold disabled:opacity-40 cursor-pointer">Next</button>
                </div>
            </div>
        </div>

        {{-- Hidden Same-Origin Print Iframe --}}
        <iframe x-ref="printFrame" class="fixed -left-[9999px] -top-[9999px] w-px h-px border-0" title="Print IK Frame"></iframe>

        {{-- Fullscreen PDF Preview & Print Modal --}}
        <div x-show="preview.open" x-cloak @keydown.escape.window="preview.open = false"
             class="no-print fixed inset-0 z-[95] flex items-center justify-center p-3 sm:p-5">
            <div @click="preview.open = false" class="absolute inset-0 bg-black/65 backdrop-blur-xs"></div>
            <div @click.stop class="relative w-full max-w-5xl h-[90vh] rounded-3xl bg-white dark:bg-[#14161A] border border-black/10 dark:border-white/10 shadow-2xl overflow-hidden flex flex-col">
                <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5 border-b border-neutral-100 dark:border-white/10">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="font-mono text-xs font-extrabold text-[#ED1B24]" x-text="preview.file?.no_dok"></span>
                            <span x-show="preview.file?.rev" class="px-2 py-0.5 rounded-full bg-neutral-100 dark:bg-white/10 text-[10px] font-bold" x-text="'Rev ' + preview.file?.rev"></span>
                        </div>
                        <h3 class="text-sm font-extrabold truncate mt-0.5" x-text="preview.file?.title"></h3>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <button type="button" @click="printPreviewFrame()"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-full spindo-red-gradient text-white text-xs font-extrabold shadow-xs hover:opacity-95 transition cursor-pointer">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6z"/></svg>
                            Print Sekarang
                        </button>
                        <a :href="preview.file?.proxy_download_url"
                           class="px-3.5 py-2 rounded-full bg-neutral-100 dark:bg-white/10 text-xs font-bold hover:bg-emerald-600 hover:text-white transition">
                            Download PDF ↓
                        </a>
                        <a :href="preview.file?.drive_view_url" target="_blank" rel="noopener"
                           class="px-3.5 py-2 rounded-full bg-neutral-100 dark:bg-white/10 text-xs font-bold hover:bg-[#111111] hover:text-white transition">
                            Drive ↗
                        </a>
                        <button type="button" @click="preview.open = false"
                                class="w-8 h-8 rounded-full bg-neutral-100 dark:bg-white/10 flex items-center justify-center hover:bg-neutral-200 dark:hover:bg-white/20 cursor-pointer">✕</button>
                    </div>
                </div>
                <div class="flex-1 bg-neutral-900 relative">
                    <template x-if="preview.open && preview.file">
                        <iframe x-ref="previewFrame" :src="preview.file.proxy_inline_url" class="w-full h-full border-0 bg-white"></iframe>
                    </template>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
window.printIkManager = function ({ files }) {
    return {
        files: Array.isArray(files) ? files : [],
        search: '',
        kelompokFilter: 'all',
        unitFilter: '',
        prefixFilter: '',
        page: 1,
        perPage: 20,
        printingId: null,
        preview: { open: false, file: null },

        init() {
            this.$watch('search', () => { this.page = 1; });
        },

        get tubingCount() {
            return this.files.filter(f => f.is_tubing).length;
        },

        get filteredFiles() {
            const q = (this.search || '').trim().toLowerCase();
            return this.files.filter(f => {
                if (this.kelompokFilter === 'tubing' && !f.is_tubing) return false;
                if (this.kelompokFilter !== 'all' && this.kelompokFilter !== 'tubing') {
                    if (!f.kelompoks.includes(this.kelompokFilter)) return false;
                }
                if (this.unitFilter && !f.units.includes(this.unitFilter)) return false;
                if (this.prefixFilter && f.prefix !== this.prefixFilter) return false;
                if (!q) return true;
                return (
                    String(f.no_dok || '').toLowerCase().includes(q) ||
                    String(f.title || '').toLowerCase().includes(q) ||
                    String(f.file_name || '').toLowerCase().includes(q) ||
                    String(f.units_text || '').toLowerCase().includes(q) ||
                    String(f.kelompok_text || '').toLowerCase().includes(q)
                );
            });
        },

        get totalPages() {
            return Math.max(1, Math.ceil(this.filteredFiles.length / this.perPage));
        },

        get pageItems() {
            const p = Math.min(Math.max(1, this.page), this.totalPages);
            const start = (p - 1) * this.perPage;
            return this.filteredFiles.slice(start, start + this.perPage);
        },

        get startIdx() {
            if (this.filteredFiles.length === 0) return 0;
            return (Math.min(this.page, this.totalPages) - 1) * this.perPage + 1;
        },

        get endIdx() {
            return Math.min(this.filteredFiles.length, Math.min(this.page, this.totalPages) * this.perPage);
        },

        resetFilters() {
            this.search = '';
            this.kelompokFilter = 'all';
            this.unitFilter = '';
            this.prefixFilter = '';
            this.page = 1;
        },

        openPreview(file) {
            this.preview = { open: true, file };
        },

        printPreviewFrame() {
            const frame = this.$refs.previewFrame;
            if (!frame) return;
            try {
                frame.contentWindow.focus();
                frame.contentWindow.print();
            } catch (e) {
                if (this.preview.file?.proxy_inline_url) {
                    window.open(this.preview.file.proxy_inline_url, '_blank');
                }
            }
        },

        quickPrint(file) {
            this.printingId = file.id;
            const frame = this.$refs.printFrame;
            if (!frame) {
                this.printingId = null;
                window.open(file.proxy_inline_url, '_blank');
                return;
            }

            const onLoad = () => {
                frame.removeEventListener('load', onLoad);
                setTimeout(() => {
                    this.printingId = null;
                    try {
                        frame.contentWindow.focus();
                        frame.contentWindow.print();
                    } catch (e) {
                        this.openPreview(file);
                    }
                }, 400);
            };

            frame.addEventListener('load', onLoad);
            frame.src = file.proxy_inline_url + (file.proxy_inline_url.includes('?') ? '&' : '?') + '_t=' + Date.now();

            // Safety timeout reset
            setTimeout(() => {
                if (this.printingId === file.id) {
                    this.printingId = null;
                }
            }, 15000);
        },
    };
};
</script>
@endpush
