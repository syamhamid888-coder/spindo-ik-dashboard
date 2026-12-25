@extends('layouts.app')

@section('title', 'Audit & Temuan Lapangan')

@section('content')
    <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3 mb-5">
        <div>
            <span class="text-[11px] font-bold text-[#ED1B24] uppercase tracking-wider">Field Audit Log • Editable</span>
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

    <div x-data="temuanManager({
            rows: @js($rows),
            counts: @js($counts),
            autoEditId: @js((int) request()->query('edit', 0)),
            csrfToken: @js(csrf_token()),
         })">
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
                <span class="text-[11px] font-bold text-neutral-500">FOTO BUKTI DRIVE</span>
                <p class="text-2xl font-extrabold mt-1" x-text="Number(counts.ev).toLocaleString('id-ID')"></p>
            </div>
        </div>

        {{-- Searchable DataTable --}}
        <div class="bento-card p-5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
                <div class="relative flex-1 max-w-md">
                    <input type="text" x-model="q" placeholder="Cari No Dokumen, Nama IK, Temuan, PIC, Auditor..."
                           class="spindo-input w-full pl-9">
                    <svg class="w-4 h-4 text-neutral-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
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
                            <th class="py-2.5 px-3 text-right">Bukti &amp; Aksi</th>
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
                                        <span class="font-mono text-[11px] font-bold text-[#ED1B24]" x-text="r.no_dok"></span>
                                        <span class="px-1.5 py-0.5 rounded bg-neutral-100 dark:bg-white/10 text-[9px] font-bold" x-text="'Rev ' + r.rev"></span>
                                        <span x-show="r.is_edited" :title="r.direvisi"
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
                                    <p class="text-[10px] text-blue-600 dark:text-blue-400 mt-0.5" x-show="r.is_edited && r.direvisi" x-text="r.direvisi"></p>
                                </td>
                                <td class="py-3 px-3 whitespace-nowrap text-[11px] text-neutral-500">
                                    <div>PIC: <strong class="text-neutral-700 dark:text-neutral-300" x-text="r.pic"></strong></div>
                                    <div>Aud: <span x-text="r.auditor"></span></div>
                                </td>
                                <td class="py-3 px-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5">
                                        <template x-if="r.evidence_url">
                                            <button type="button"
                                                @click="window.openEvidenceModal(r.evidence_url, r.evidence_file_id, r.no_dok + ' — ' + r.unit, r.temuan)"
                                                class="px-3 py-1.5 rounded-full bg-red-50 dark:bg-red-950/50 text-[#ED1B24] hover:bg-[#ED1B24] hover:text-white text-[11px] font-bold transition cursor-pointer">
                                                Lihat Foto
                                            </button>
                                        </template>
                                        <button type="button" @click="openEdit(r)"
                                            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-full bg-neutral-100 dark:bg-white/10 text-neutral-800 dark:text-neutral-200 hover:bg-[#111111] hover:text-white dark:hover:bg-[#ED1B24] text-[11px] font-bold transition cursor-pointer">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path stroke-linecap="round" stroke-linejoin="round" d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                                            Edit
                                        </button>
                                    </div>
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

        {{-- Edit Temuan Modal --}}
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
                    {{-- Status Pill Selector --}}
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

                    {{-- Temuan & Keterangan --}}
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

                    {{-- Metadata Grid --}}
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-neutral-500 uppercase mb-1.5">Rev Dok</label>
                            <input type="text" x-model="form.rev_dok" placeholder="0 / 1 / 2" class="spindo-input w-full rounded-2xl">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-neutral-500 uppercase mb-1.5">PIC</label>
                            <input type="text" x-model="form.pic" placeholder="Nama PIC" class="spindo-input w-full rounded-2xl">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-neutral-500 uppercase mb-1.5">Auditor</label>
                            <input type="text" x-model="form.auditor" placeholder="Nama Auditor" class="spindo-input w-full rounded-2xl">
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
                            <label class="block text-[11px] font-bold text-neutral-500 uppercase mb-1.5">Link Bukti Foto (Google Drive)</label>
                            <input type="url" x-model="form.evidence_url" placeholder="https://drive.google.com/file/d/..." class="spindo-input w-full rounded-2xl">
                        </div>
                    </div>

                    {{-- Error box --}}
                    <div x-show="editModal.error" x-cloak class="rounded-2xl bg-red-50 dark:bg-red-950/50 border border-red-200 dark:border-red-900 px-3.5 py-2.5 text-xs font-semibold text-[#B91C1C] dark:text-red-300" x-text="editModal.error"></div>

                    {{-- Footer Actions --}}
                    <div class="pt-3 border-t border-neutral-100 dark:border-white/10 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <button type="button" x-show="editModal.is_edited" @click="resetEdit()" :disabled="editModal.saving"
                                class="px-3.5 py-2 rounded-full bg-neutral-100 dark:bg-white/10 hover:bg-red-100 dark:hover:bg-red-950/50 text-neutral-600 dark:text-neutral-300 hover:text-[#ED1B24] text-xs font-bold transition cursor-pointer">
                                Reset ke Data Sheet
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
window.temuanManager = function ({ rows, counts, autoEditId, csrfToken }) {
    const base = window.spindoTable({
        rows,
        searchKeys: ['audit_id','unit','kelompok','no_dok','nama_dok','pic','temuan','keterangan','auditor','lokasi'],
        defaultPerPage: 20,
    });

    return Object.defineProperties(base, Object.getOwnPropertyDescriptors({
        counts: { ...counts },
        csrfToken,
        toast: { show: false, type: 'success', message: '' },
        editModal: {
            open: false,
            saving: false,
            error: '',
            id: null,
            unit: '',
            no_dok: '',
            nama_dok: '',
            is_edited: false,
            prevStatus: '',
            prevHasEv: false,
        },
        form: {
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

        init() {
            this.$watch('q', () => { this.page = 1; });
            if (autoEditId) {
                const target = this.rows.find(r => Number(r.id) === Number(autoEditId));
                if (target) {
                    this.$nextTick(() => this.openEdit(target));
                }
            }
        },

        showToast(message, type = 'success') {
            this.toast = { show: true, type, message };
            setTimeout(() => { this.toast.show = false; }, 5000);
        },

        openEdit(row) {
            this.editModal = {
                open: true,
                saving: false,
                error: '',
                id: row.id,
                unit: row.unit + ' • ' + row.kelompok,
                no_dok: row.no_dok,
                nama_dok: row.nama_dok,
                is_edited: Boolean(row.is_edited),
                prevStatus: row.status_raw || (row.status !== '-' ? row.status : ''),
                prevHasEv: Boolean(row.evidence_url),
            };
            this.form = {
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
                const resp = await fetch(`/temuan/${this.editModal.id}`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: JSON.stringify(this.form),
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
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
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
    }));
};
</script>
@endpush
