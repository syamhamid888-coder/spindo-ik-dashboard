<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class IkDashboardService
{
    public const TUBING_KELOMPOK = ['Tubing Eksisting', 'Tubing Ekspansi'];

    public const ALL_KELOMPOK_ORDER = [
        'Tubing Eksisting',
        'Tubing Ekspansi',
        'Repro Area 1',
        'Repro Area 2',
        'Repro Area 3',
        'Workshop',
        'Quality',
    ];

    public function hasTables(): bool
    {
        try {
            return Schema::hasTable('ik_audit_records') && Schema::hasTable('ik_master_documents');
        } catch (Throwable) {
            return false;
        }
    }

    public function getLastSync(): ?object
    {
        if (! Schema::hasTable('ik_sync_logs')) {
            return null;
        }

        return DB::table('ik_sync_logs')
            ->whereIn('status', ['success', 'skipped'])
            ->orderByDesc('id')
            ->first();
    }

    public function getAvailableMonths(): array
    {
        if (! $this->hasTables()) {
            return [];
        }

        $auditMonths = DB::table('ik_audit_records')
            ->where('audit_month', '!=', '')
            ->distinct()
            ->pluck('audit_month')
            ->toArray();

        $overrideMonths = Schema::hasTable('ik_monthly_overrides')
            ? DB::table('ik_monthly_overrides')->distinct()->pluck('bulan')->toArray()
            : [];

        $months = array_values(array_unique(array_merge($auditMonths, $overrideMonths)));
        rsort($months);

        return $months;
    }

    public function getKelompokList(): array
    {
        if (! Schema::hasTable('ik_kelompok_units')) {
            return self::ALL_KELOMPOK_ORDER;
        }

        $fromDb = DB::table('ik_kelompok_units')
            ->select('kelompok', DB::raw('MIN(sort_order) as min_order'))
            ->groupBy('kelompok')
            ->orderBy('min_order')
            ->pluck('kelompok')
            ->toArray();

        return ! empty($fromDb) ? $fromDb : self::ALL_KELOMPOK_ORDER;
    }

    public function resolveScopeKelompoks(string $scope): array
    {
        if ($scope === 'tubing') {
            return self::TUBING_KELOMPOK;
        }
        if ($scope === 'all' || $scope === '') {
            return $this->getKelompokList();
        }

        return [$scope];
    }

    public function getOverviewData(string $scope = 'tubing', string $month = 'latest', string $kategori = 'all', string $mode = 'effective'): array
    {
        $months = $this->getAvailableMonths();
        $kelompokList = $this->getKelompokList();
        $lastSync = $this->getLastSync();

        if (! $this->hasTables() || empty($months)) {
            return [
                'empty' => true,
                'scope' => $scope,
                'month' => $month,
                'selectedMonth' => '',
                'kategori' => $kategori,
                'mode' => $mode,
                'months' => [],
                'kelompokList' => $kelompokList,
                'lastSync' => $lastSync,
                'kpi' => $this->emptyKpi(),
                'unitBreakdown' => [],
                'kelompokSummary' => [],
                'monthlyTrend' => [],
                'recentFindings' => [],
                'masterStats' => ['total' => 0, 'ik' => 0, 'daily' => 0, 'lampiran' => 0, 'form' => 0],
            ];
        }

        $selectedMonth = $month === 'latest' ? $this->pickDefaultMonth($months, $scope) : $month;
        $targetKelompoks = $this->resolveScopeKelompoks($scope);

        // 1. Unit-level & KPI calculation
        $unitBreakdown = $this->computeUnitBreakdown($targetKelompoks, $selectedMonth, $kategori, $mode);

        $totalAudited = array_sum(array_column($unitBreakdown, 'diaudit'));
        $totalV = array_sum(array_column($unitBreakdown, 'sesuai_v'));
        $totalO = array_sum(array_column($unitBreakdown, 'temuan_o'));
        $totalX = array_sum(array_column($unitBreakdown, 'hilang_x'));

        // Category split (Dokumen Kerja vs Daily Check)
        $dokKerjaBreakdown = $this->computeCategoryAggregate($targetKelompoks, $selectedMonth, 'Dokumen Kerja', $mode);
        $dailyCheckBreakdown = $this->computeCategoryAggregate($targetKelompoks, $selectedMonth, 'Daily Check', $mode);

        $compliancePct = $totalAudited > 0 ? round(($totalV / $totalAudited) * 100, 1) : 0.0;
        $dokKerjaPct = $dokKerjaBreakdown['diaudit'] > 0 ? round(($dokKerjaBreakdown['sesuai_v'] / $dokKerjaBreakdown['diaudit']) * 100, 1) : 0.0;
        $dailyCheckPct = $dailyCheckBreakdown['diaudit'] > 0 ? round(($dailyCheckBreakdown['sesuai_v'] / $dailyCheckBreakdown['diaudit']) * 100, 1) : 0.0;

        // 2. Kelompok summary across ALL kelompoks (for comparison strip)
        $kelompokSummary = [];
        foreach ($kelompokList as $kel) {
            $dk = $this->computeCategoryAggregate([$kel], $selectedMonth, 'Dokumen Kerja', $mode);
            $dc = $this->computeCategoryAggregate([$kel], $selectedMonth, 'Daily Check', $mode);
            $aud = $kategori === 'Dokumen Kerja' ? $dk['diaudit'] : ($kategori === 'Daily Check' ? $dc['diaudit'] : ($dk['diaudit'] + $dc['diaudit']));
            $ses = $kategori === 'Dokumen Kerja' ? $dk['sesuai_v'] : ($kategori === 'Daily Check' ? $dc['sesuai_v'] : ($dk['sesuai_v'] + $dc['sesuai_v']));
            $oCnt = $kategori === 'Dokumen Kerja' ? $dk['temuan_o'] : ($kategori === 'Daily Check' ? $dc['temuan_o'] : ($dk['temuan_o'] + $dc['temuan_o']));
            $xCnt = $kategori === 'Dokumen Kerja' ? $dk['hilang_x'] : ($kategori === 'Daily Check' ? $dc['hilang_x'] : ($dk['hilang_x'] + $dc['hilang_x']));

            $kelompokSummary[] = [
                'kelompok' => $kel,
                'is_tubing' => in_array($kel, self::TUBING_KELOMPOK, true),
                'diaudit' => $aud,
                'sesuai_v' => $ses,
                'temuan_o' => $oCnt,
                'hilang_x' => $xCnt,
                'compliance_pct' => $aud > 0 ? round(($ses / $aud) * 100, 1) : 0.0,
                'dok_kerja_pct' => $dk['diaudit'] > 0 ? round(($dk['sesuai_v'] / $dk['diaudit']) * 100, 1) : 0.0,
                'daily_check_pct' => $dc['diaudit'] > 0 ? round(($dc['sesuai_v'] / $dc['diaudit']) * 100, 1) : 0.0,
            ];
        }

        // 3. Monthly trend (oldest -> newest)
        $chronologicalMonths = array_reverse($months);
        $monthlyTrend = [];
        foreach ($chronologicalMonths as $m) {
            $dk = $this->computeCategoryAggregate($targetKelompoks, $m, 'Dokumen Kerja', $mode);
            $dc = $this->computeCategoryAggregate($targetKelompoks, $m, 'Daily Check', $mode);
            $totA = $dk['diaudit'] + $dc['diaudit'];
            $totV = $dk['sesuai_v'] + $dc['sesuai_v'];
            $monthlyTrend[] = [
                'bulan' => $m,
                'label' => $this->formatMonthLabel($m),
                'dok_kerja_pct' => $dk['diaudit'] > 0 ? round(($dk['sesuai_v'] / $dk['diaudit']) * 100, 1) : null,
                'daily_check_pct' => $dc['diaudit'] > 0 ? round(($dc['sesuai_v'] / $dc['diaudit']) * 100, 1) : null,
                'overall_pct' => $totA > 0 ? round(($totV / $totA) * 100, 1) : null,
                'diaudit' => $totA,
                'sesuai_v' => $totV,
                'temuan_total' => ($dk['temuan_o'] + $dk['hilang_x'] + $dc['temuan_o'] + $dc['hilang_x']),
            ];
        }

        // 4. Recent Findings (O & X)
        $findingsQuery = DB::table('ik_audit_records')
            ->whereIn('kelompok', $targetKelompoks)
            ->whereIn('status', ['O', 'X']);
        if ($selectedMonth !== 'all' && $selectedMonth !== '') {
            $findingsQuery->where('audit_month', $selectedMonth);
        }
        if ($kategori !== 'all') {
            $findingsQuery->where('kategori_utama', $kategori);
        }
        $recentFindings = $findingsQuery
            ->orderByDesc('audit_month')
            ->orderByDesc('id')
            ->limit(15)
            ->get()
            ->toArray();

        // If selected month had override-only and 0 raw findings, fallback to latest raw findings in scope
        if (empty($recentFindings) && $selectedMonth !== 'all') {
            $recentFindings = DB::table('ik_audit_records')
                ->whereIn('kelompok', $targetKelompoks)
                ->whereIn('status', ['O', 'X'])
                ->orderByDesc('audit_month')
                ->orderByDesc('id')
                ->limit(12)
                ->get()
                ->toArray();
        }

        // 5. Master document statistics for selected scope
        $masterCounts = DB::table('ik_master_documents')
            ->whereIn('kelompok', $targetKelompoks)
            ->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN jenis_dokumen = 'Instruksi Kerja' THEN 1 ELSE 0 END) as ik,
                SUM(CASE WHEN kategori_utama = 'Daily Check' THEN 1 ELSE 0 END) as daily,
                SUM(CASE WHEN jenis_dokumen = 'Lampiran' THEN 1 ELSE 0 END) as lampiran,
                SUM(CASE WHEN jenis_dokumen LIKE 'Form%' OR jenis_dokumen = 'Prosedur' THEN 1 ELSE 0 END) as form
            ")
            ->first();

        $draftCount = Schema::hasTable('ik_audit_drafts')
            ? DB::table('ik_audit_drafts')->whereIn('kelompok', $targetKelompoks)->count()
            : 0;

        $evidenceCount = DB::table('ik_audit_records')
            ->whereIn('kelompok', $targetKelompoks)
            ->when($selectedMonth !== 'all' && $selectedMonth !== '', fn ($q) => $q->where('audit_month', $selectedMonth))
            ->where('evidence_url', '!=', '')
            ->count();

        return [
            'empty' => false,
            'scope' => $scope,
            'month' => $month,
            'selectedMonth' => $selectedMonth,
            'selectedMonthLabel' => $selectedMonth === 'all' ? 'Semua Bulan' : $this->formatMonthLabel($selectedMonth),
            'kategori' => $kategori,
            'mode' => $mode,
            'months' => $months,
            'kelompokList' => $kelompokList,
            'lastSync' => $lastSync,
            'kpi' => [
                'compliance_pct' => $compliancePct,
                'diaudit' => $totalAudited,
                'sesuai_v' => $totalV,
                'temuan_o' => $totalO,
                'hilang_x' => $totalX,
                'non_compliant' => max(0, $totalAudited - $totalV),
                'dok_kerja_pct' => $dokKerjaPct,
                'dok_kerja_diaudit' => $dokKerjaBreakdown['diaudit'],
                'dok_kerja_sesuai' => $dokKerjaBreakdown['sesuai_v'],
                'daily_check_pct' => $dailyCheckPct,
                'daily_check_diaudit' => $dailyCheckBreakdown['diaudit'],
                'daily_check_sesuai' => $dailyCheckBreakdown['sesuai_v'],
                'draft_count' => $draftCount,
                'evidence_count' => $evidenceCount,
                'units_count' => count($unitBreakdown),
            ],
            'unitBreakdown' => $unitBreakdown,
            'kelompokSummary' => $kelompokSummary,
            'monthlyTrend' => $monthlyTrend,
            'recentFindings' => $recentFindings,
            'masterStats' => [
                'total' => (int) ($masterCounts->total ?? 0),
                'ik' => (int) ($masterCounts->ik ?? 0),
                'daily' => (int) ($masterCounts->daily ?? 0),
                'lampiran' => (int) ($masterCounts->lampiran ?? 0),
                'form' => (int) ($masterCounts->form ?? 0),
            ],
        ];
    }

    private function pickDefaultMonth(array $months, string $scope): string
    {
        $targetKelompoks = $this->resolveScopeKelompoks($scope);
        // Prefer latest month with broad unit coverage (>= 4 distinct units audited or >= 200 rows)
        foreach ($months as $m) {
            $stats = DB::table('ik_audit_records')
                ->where('audit_month', $m)
                ->whereIn('kelompok', $targetKelompoks)
                ->whereIn('status', ['V', 'O', 'X'])
                ->selectRaw('COUNT(*) as cnt, COUNT(DISTINCT unit_dashboard) as unit_cnt')
                ->first();
            if ((int) ($stats->unit_cnt ?? 0) >= 4 || (int) ($stats->cnt ?? 0) >= 200) {
                return $m;
            }
        }

        return $months[0] ?? 'all';
    }

    private function computeCategoryAggregate(array $kelompoks, string $month, string $kategori, string $mode): array
    {
        $rawQuery = DB::table('ik_audit_records')
            ->whereIn('kelompok', $kelompoks)
            ->where('kategori_utama', $kategori)
            ->whereIn('status', ['V', 'O', 'X']);

        if ($month !== 'all' && $month !== '') {
            $rawQuery->where('audit_month', $month);
        }

        $raw = $rawQuery->selectRaw("
            COUNT(*) as diaudit,
            SUM(CASE WHEN status = 'V' THEN 1 ELSE 0 END) as sesuai_v,
            SUM(CASE WHEN status = 'O' THEN 1 ELSE 0 END) as temuan_o,
            SUM(CASE WHEN status = 'X' THEN 1 ELSE 0 END) as hilang_x
        ")->first();

        $rawDiaudit = (int) ($raw->diaudit ?? 0);
        $rawV = (int) ($raw->sesuai_v ?? 0);
        $rawO = (int) ($raw->temuan_o ?? 0);
        $rawX = (int) ($raw->hilang_x ?? 0);

        if ($mode === 'effective' && $month !== 'all' && $month !== '' && Schema::hasTable('ik_monthly_overrides')) {
            $ov = DB::table('ik_monthly_overrides')
                ->where('bulan', $month)
                ->where('kategori', $kategori)
                ->whereIn('kelompok', $kelompoks)
                ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(diaudit),0) as diaudit, COALESCE(SUM(sesuai_v),0) as sesuai_v')
                ->first();

            if ((int) ($ov->cnt ?? 0) > 0) {
                $ovAud = (int) $ov->diaudit;
                $ovV = (int) $ov->sesuai_v;
                $diff = max(0, $ovAud - $ovV);

                return [
                    'diaudit' => $ovAud,
                    'sesuai_v' => $ovV,
                    'temuan_o' => $rawO > 0 ? $rawO : $diff,
                    'hilang_x' => $rawX,
                    'source' => 'override',
                ];
            }
        }

        return [
            'diaudit' => $rawDiaudit,
            'sesuai_v' => $rawV,
            'temuan_o' => $rawO,
            'hilang_x' => $rawX,
            'source' => 'audit',
        ];
    }

    public function computeUnitBreakdown(array $kelompoks, string $month, string $kategori, string $mode): array
    {
        $units = DB::table('ik_kelompok_units')
            ->whereIn('kelompok', $kelompoks)
            ->select('kelompok', 'unit_dashboard', DB::raw('MIN(sort_order) as sort_order'))
            ->groupBy('kelompok', 'unit_dashboard')
            ->orderBy('sort_order')
            ->get();

        // Master counts per unit
        $masterByUnit = DB::table('ik_master_documents')
            ->whereIn('kelompok', $kelompoks)
            ->when($kategori !== 'all', fn ($q) => $q->where('kategori_utama', $kategori))
            ->select('kelompok', 'unit_dashboard', DB::raw('COUNT(*) as master_cnt'))
            ->groupBy('kelompok', 'unit_dashboard')
            ->get()
            ->keyBy(fn ($r) => $r->kelompok.'||'.$r->unit_dashboard);

        // Raw audit stats per unit
        $rawAudit = DB::table('ik_audit_records')
            ->whereIn('kelompok', $kelompoks)
            ->whereIn('status', ['V', 'O', 'X'])
            ->when($month !== 'all' && $month !== '', fn ($q) => $q->where('audit_month', $month))
            ->when($kategori !== 'all', fn ($q) => $q->where('kategori_utama', $kategori))
            ->selectRaw("
                kelompok, unit_dashboard,
                COUNT(*) as diaudit,
                SUM(CASE WHEN status = 'V' THEN 1 ELSE 0 END) as sesuai_v,
                SUM(CASE WHEN status = 'O' THEN 1 ELSE 0 END) as temuan_o,
                SUM(CASE WHEN status = 'X' THEN 1 ELSE 0 END) as hilang_x
            ")
            ->groupBy('kelompok', 'unit_dashboard')
            ->get()
            ->keyBy(fn ($r) => $r->kelompok.'||'.$r->unit_dashboard);

        // Unit-level overrides if effective mode + single month
        $overridesByUnit = collect();
        if ($mode === 'effective' && $month !== 'all' && $month !== '' && Schema::hasTable('ik_monthly_overrides')) {
            $ovRows = DB::table('ik_monthly_overrides')
                ->where('bulan', $month)
                ->whereIn('kelompok', $kelompoks)
                ->where('unit', '!=', '')
                ->when($kategori !== 'all', fn ($q) => $q->where('kategori', $kategori))
                ->selectRaw('kelompok, unit, SUM(diaudit) as diaudit, SUM(sesuai_v) as sesuai_v')
                ->groupBy('kelompok', 'unit')
                ->get();
            $overridesByUnit = $ovRows->keyBy(fn ($r) => $r->kelompok.'||'.$r->unit);
        }

        $result = [];
        foreach ($units as $u) {
            $key = $u->kelompok.'||'.$u->unit_dashboard;
            $raw = $rawAudit->get($key);
            $ov = $overridesByUnit->get($key);
            $masterCnt = (int) ($masterByUnit->get($key)->master_cnt ?? 0);

            $diaudit = $ov ? (int) $ov->diaudit : (int) ($raw->diaudit ?? 0);
            $sesuaiV = $ov ? (int) $ov->sesuai_v : (int) ($raw->sesuai_v ?? 0);
            $temuanO = (int) ($raw->temuan_o ?? 0);
            $hilangX = (int) ($raw->hilang_x ?? 0);

            if ($ov && ($temuanO + $hilangX) === 0 && $diaudit > $sesuaiV) {
                $temuanO = $diaudit - $sesuaiV;
            }

            $pct = $diaudit > 0 ? round(($sesuaiV / $diaudit) * 100, 1) : 0.0;

            $result[] = [
                'kelompok' => $u->kelompok,
                'unit' => $u->unit_dashboard,
                'master_count' => $masterCnt,
                'diaudit' => $diaudit,
                'sesuai_v' => $sesuaiV,
                'temuan_o' => $temuanO,
                'hilang_x' => $hilangX,
                'compliance_pct' => $pct,
                'source' => $ov ? 'override' : 'audit',
            ];
        }

        return $result;
    }

    public function getMesinDetailData(string $scope = 'tubing', string $month = 'latest', string $kategori = 'all', string $mode = 'effective'): array
    {
        $months = $this->getAvailableMonths();
        $kelompokList = $this->getKelompokList();
        $selectedMonth = $month === 'latest' ? $this->pickDefaultMonth($months, $scope) : $month;
        $targetKelompoks = $this->resolveScopeKelompoks($scope);

        $units = $this->computeUnitBreakdown($targetKelompoks, $selectedMonth, $kategori, $mode);

        // Group by kelompok
        $grouped = [];
        foreach ($units as $u) {
            $grouped[$u['kelompok']][] = $u;
        }

        return [
            'scope' => $scope,
            'month' => $month,
            'selectedMonth' => $selectedMonth,
            'selectedMonthLabel' => $selectedMonth === 'all' ? 'Semua Bulan' : $this->formatMonthLabel($selectedMonth),
            'kategori' => $kategori,
            'mode' => $mode,
            'months' => $months,
            'kelompokList' => $kelompokList,
            'groupedUnits' => $grouped,
            'lastSync' => $this->getLastSync(),
        ];
    }

    public function getAuditRecords(string $scope = 'tubing', string $month = 'all', string $status = 'findings', string $unit = '', string $kategori = 'all'): array
    {
        $months = $this->getAvailableMonths();
        $kelompokList = $this->getKelompokList();
        $targetKelompoks = $this->resolveScopeKelompoks($scope);

        $q = DB::table('ik_audit_records')->whereIn('kelompok', $targetKelompoks);
        if ($month !== 'all' && $month !== '') {
            $q->where('audit_month', $month);
        }
        if ($status === 'findings') {
            $q->whereIn('status', ['O', 'X']);
        } elseif (in_array($status, ['V', 'O', 'X'], true)) {
            $q->where('status', $status);
        }
        if ($unit !== '') {
            $q->where('unit_dashboard', $unit);
        }
        if ($kategori !== 'all' && $kategori !== '') {
            $q->where('kategori_utama', $kategori);
        }

        $editedKeys = Schema::hasTable('ik_audit_edits')
            ? DB::table('ik_audit_edits')->pluck('edited_by', 'record_key')->toArray()
            : [];

        $rows = $q->orderByDesc('audit_month')
            ->orderByDesc('id')
            ->limit(2500)
            ->get()
            ->map(function ($r) use ($editedKeys) {
                $recKey = $r->audit_id.'|'.$r->row_index;

                return [
                    'id' => $r->id,
                    'row_index' => (int) $r->row_index,
                    'audit_id' => $r->audit_id,
                    'bulan' => $r->audit_month,
                    'kelompok' => $r->kelompok,
                    'unit' => $r->unit_dashboard,
                    'mesin' => $r->mesin,
                    'jenis' => $r->jenis_dokumen,
                    'kategori' => $r->kategori_utama,
                    'no_dok' => $r->no_dokumen ?: '—',
                    'nama_dok' => $r->nama_dokumen,
                    'rev' => $r->rev_dok !== '' ? $r->rev_dok : '-',
                    'rev_raw' => $r->rev_dok,
                    'pic' => $r->pic !== '' ? $r->pic : '-',
                    'pic_raw' => $r->pic,
                    'lokasi' => $r->lokasi_dokumen !== '' ? $r->lokasi_dokumen : '-',
                    'lokasi_raw' => $r->lokasi_dokumen,
                    'status' => $r->status ?: '-',
                    'status_raw' => $r->status,
                    'temuan' => $r->temuan,
                    'keterangan' => $r->keterangan,
                    'auditor' => $r->auditor !== '' ? $r->auditor : '-',
                    'auditor_raw' => $r->auditor,
                    'direvisi' => $r->direvisi,
                    'is_edited' => array_key_exists($recKey, $editedKeys),
                    'is_manual' => ((int) $r->row_index) < 0,
                    'edited_by' => $editedKeys[$recKey] ?? '',
                    'waktu' => $r->waktu_cek ?: $r->tanggal_audit_raw,
                    'evidence_url' => $r->evidence_url,
                    'evidence_file_id' => $r->evidence_file_id,
                ];
            })
            ->values()
            ->toArray();

        $units = DB::table('ik_kelompok_units')
            ->whereIn('kelompok', $targetKelompoks)
            ->distinct()
            ->pluck('unit_dashboard')
            ->toArray();

        $counts = DB::table('ik_audit_records')
            ->whereIn('kelompok', $targetKelompoks)
            ->when($month !== 'all' && $month !== '', fn ($qr) => $qr->where('audit_month', $month))
            ->when($unit !== '', fn ($qr) => $qr->where('unit_dashboard', $unit))
            ->selectRaw("
                SUM(CASE WHEN status = 'V' THEN 1 ELSE 0 END) as v,
                SUM(CASE WHEN status = 'O' THEN 1 ELSE 0 END) as o,
                SUM(CASE WHEN status = 'X' THEN 1 ELSE 0 END) as x,
                SUM(CASE WHEN evidence_url != '' THEN 1 ELSE 0 END) as ev
            ")
            ->first();

        return [
            'scope' => $scope,
            'month' => $month,
            'status' => $status,
            'unit' => $unit,
            'kategori' => $kategori,
            'months' => $months,
            'kelompokList' => $kelompokList,
            'units' => $units,
            'rows' => $rows,
            'counts' => [
                'v' => (int) ($counts->v ?? 0),
                'o' => (int) ($counts->o ?? 0),
                'x' => (int) ($counts->x ?? 0),
                'ev' => (int) ($counts->ev ?? 0),
            ],
            'formOptions' => $this->getFindingFormOptions($months),
            'lastSync' => $this->getLastSync(),
        ];
    }

    public function getFindingFormOptions(array $existingMonths = []): array
    {
        // All units / machines across ALL kelompoks (1:1 with sheet Master)
        $unitRows = Schema::hasTable('ik_kelompok_units')
            ? DB::table('ik_kelompok_units')
                ->select('kelompok', 'unit_dashboard', 'mesin_master', DB::raw('MIN(sort_order) as sort_order'))
                ->groupBy('kelompok', 'unit_dashboard', 'mesin_master')
                ->orderBy('sort_order')
                ->get()
            : collect();

        $allUnitsGrouped = [];
        $unitLookup = [];
        foreach ($unitRows as $u) {
            $mesinMaster = trim((string) ($u->mesin_master ?: $u->unit_dashboard));
            $dedupKey = strtolower($u->kelompok.'||'.$u->unit_dashboard.'||'.$mesinMaster);
            if (! isset($unitLookup[$dedupKey])) {
                $unitLookup[$dedupKey] = true;
                $label = strcasecmp($u->unit_dashboard, $mesinMaster) === 0
                    ? $u->unit_dashboard
                    : ($u->unit_dashboard.' — '.$mesinMaster);
                $allUnitsGrouped[$u->kelompok][] = [
                    'kelompok' => $u->kelompok,
                    'unit' => $u->unit_dashboard,
                    'mesin' => $mesinMaster,
                    'label' => $label,
                ];
            }
        }

        // Latest audit status per (unit/mesin, no_dokumen / nama_dokumen) so each Master IK shows its latest status
        $latestStatusByCode = [];
        $latestStatusByName = [];
        if (Schema::hasTable('ik_audit_records')) {
            $auditStatusRows = DB::table('ik_audit_records')
                ->select('unit_dashboard', 'mesin', 'no_dokumen', 'nama_dokumen', 'status', 'audit_month')
                ->whereIn('status', ['V', 'O', 'X'])
                ->orderByDesc('audit_month')
                ->orderByDesc('id')
                ->get();

            foreach ($auditStatusRows as $ar) {
                $uKey = strtolower(trim((string) $ar->unit_dashboard));
                $mKey = strtolower(trim((string) ($ar->mesin ?: $ar->unit_dashboard)));
                $noKey = strtolower(trim((string) $ar->no_dokumen));
                $nmKey = strtolower(trim((string) $ar->nama_dokumen));
                $payload = ['status' => strtoupper(trim((string) $ar->status)), 'month' => (string) $ar->audit_month];

                if ($noKey !== '' && $noKey !== '-' && $noKey !== '—') {
                    $latestStatusByCode[$mKey.'|'.$noKey] ??= $payload;
                    $latestStatusByCode[$uKey.'|'.$noKey] ??= $payload;
                }
                if ($nmKey !== '') {
                    $latestStatusByName[$mKey.'|'.$nmKey] ??= $payload;
                    $latestStatusByName[$uKey.'|'.$nmKey] ??= $payload;
                }
            }
        }

        // All master documents from sheet Master (IK, Daily Check, Lampiran, Form, Prosedur)
        $masterDocs = Schema::hasTable('ik_master_documents')
            ? DB::table('ik_master_documents')
                ->select('id', 'kelompok', 'unit_dashboard', 'mesin', 'jenis_dokumen', 'kategori_utama', 'no_dokumen', 'nama_dokumen', 'rev', 'pic', 'lokasi_dok')
                ->orderBy('kelompok')
                ->orderBy('unit_dashboard')
                ->orderBy('mesin')
                ->orderBy('id')
                ->get()
                ->map(function ($d) use ($latestStatusByCode, $latestStatusByName) {
                    $rawRev = trim((string) ($d->rev ?? ''));
                    $masterStatus = '';
                    $cleanRev = $rawRev;
                    if (preg_match('/^(.*?)\|\s*([VOX])\b/i', $rawRev, $rm)) {
                        $cleanRev = trim($rm[1]);
                        $masterStatus = strtoupper($rm[2]);
                    }

                    $uKey = strtolower(trim((string) $d->unit_dashboard));
                    $mKey = strtolower(trim((string) ($d->mesin ?: $d->unit_dashboard)));
                    $noKey = strtolower(trim((string) $d->no_dokumen));
                    $nmKey = strtolower(trim((string) $d->nama_dokumen));

                    $auditMatch = null;
                    if ($noKey !== '' && $noKey !== '-' && $noKey !== '—') {
                        $auditMatch = $latestStatusByCode[$mKey.'|'.$noKey] ?? ($latestStatusByCode[$uKey.'|'.$noKey] ?? null);
                    }
                    if (! $auditMatch && $nmKey !== '') {
                        $auditMatch = $latestStatusByName[$mKey.'|'.$nmKey] ?? ($latestStatusByName[$uKey.'|'.$nmKey] ?? null);
                    }

                    return [
                        'id' => (int) $d->id,
                        'kelompok' => $d->kelompok,
                        'unit' => $d->unit_dashboard,
                        'mesin' => trim((string) ($d->mesin ?: $d->unit_dashboard)),
                        'jenis' => $d->jenis_dokumen,
                        'kategori' => $d->kategori_utama,
                        'no_dok' => $d->no_dokumen,
                        'nama_dok' => $d->nama_dokumen,
                        'rev' => $cleanRev !== '' ? $cleanRev : '-',
                        'rev_raw' => $rawRev,
                        'pic' => $d->pic,
                        'lokasi' => $d->lokasi_dok,
                        'master_status' => $masterStatus,
                        'latest_status' => $auditMatch['status'] ?? $masterStatus,
                        'latest_month' => $auditMatch['month'] ?? '',
                    ];
                })
                ->values()
                ->toArray()
            : [];

        // Month choices: existing months + current month + next 3 months
        $monthSet = $existingMonths;
        $now = now()->timezone('Asia/Jakarta');
        for ($i = -2; $i <= 3; $i++) {
            $monthSet[] = $now->copy()->addMonths($i)->format('Y-m');
        }
        $monthOptions = array_values(array_unique(array_filter($monthSet)));
        rsort($monthOptions);

        // Distinct PIC & Auditor suggestions
        $picMaster = Schema::hasTable('ik_master_documents')
            ? DB::table('ik_master_documents')->where('pic', '!=', '')->where('pic', '!=', '-')->distinct()->pluck('pic')->toArray()
            : [];
        $picAudit = DB::table('ik_audit_records')->where('pic', '!=', '')->where('pic', '!=', '-')->distinct()->pluck('pic')->toArray();
        $picList = array_values(array_unique(array_merge($picMaster, $picAudit)));
        sort($picList);

        $auditorList = DB::table('ik_audit_records')->where('auditor', '!=', '')->where('auditor', '!=', '-')->distinct()->pluck('auditor')->toArray();
        sort($auditorList);

        return [
            'allUnitsGrouped' => $allUnitsGrouped,
            'masterDocs' => $masterDocs,
            'monthOptions' => $monthOptions,
            'defaultMonth' => $now->format('Y-m'),
            'picList' => $picList,
            'auditorList' => $auditorList,
        ];
    }

    public function getMasterDocuments(string $scope = 'tubing', string $unit = '', string $jenis = ''): array
    {
        $kelompokList = $this->getKelompokList();
        $targetKelompoks = $this->resolveScopeKelompoks($scope);

        $rows = DB::table('ik_master_documents')
            ->whereIn('kelompok', $targetKelompoks)
            ->when($unit !== '', fn ($q) => $q->where('unit_dashboard', $unit))
            ->when($jenis !== '', fn ($q) => $q->where('jenis_dokumen', $jenis))
            ->orderBy('kelompok')
            ->orderBy('unit_dashboard')
            ->orderBy('no_dokumen')
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'kelompok' => $r->kelompok,
                'unit' => $r->unit_dashboard,
                'mesin' => $r->mesin,
                'jenis' => $r->jenis_dokumen,
                'kategori_utama' => $r->kategori_utama,
                'no_dok' => $r->no_dokumen ?: '—',
                'nama_dok' => $r->nama_dokumen,
                'rev' => $r->rev !== '' ? $r->rev : '-',
                'tanggal' => $r->tanggal_dok ?: '-',
                'pic' => $r->pic ?: '-',
                'lokasi' => $r->lokasi_dok ?: '-',
                'keterangan' => $r->keterangan,
            ])
            ->values()
            ->toArray();

        $units = DB::table('ik_kelompok_units')
            ->whereIn('kelompok', $targetKelompoks)
            ->distinct()
            ->pluck('unit_dashboard')
            ->toArray();

        $jenisList = DB::table('ik_master_documents')
            ->whereIn('kelompok', $targetKelompoks)
            ->where('jenis_dokumen', '!=', '')
            ->distinct()
            ->pluck('jenis_dokumen')
            ->toArray();

        return [
            'scope' => $scope,
            'unit' => $unit,
            'jenis' => $jenis,
            'kelompokList' => $kelompokList,
            'units' => $units,
            'jenisList' => $jenisList,
            'rows' => $rows,
            'lastSync' => $this->getLastSync(),
        ];
    }

    public function getDraftsData(string $scope = 'all'): array
    {
        $kelompokList = $this->getKelompokList();
        $targetKelompoks = $this->resolveScopeKelompoks($scope);

        $drafts = Schema::hasTable('ik_audit_drafts')
            ? DB::table('ik_audit_drafts')
                ->whereIn('kelompok', $targetKelompoks)
                ->orderByDesc('id')
                ->get()
                ->map(function ($d) {
                    $items = json_decode($d->items_json ?? '[]', true);
                    $d->items = is_array($items) ? $items : [];

                    return $d;
                })
                ->toArray()
            : [];

        return [
            'scope' => $scope,
            'kelompokList' => $kelompokList,
            'drafts' => $drafts,
            'lastSync' => $this->getLastSync(),
        ];
    }

    public function getSyncStatusData(): array
    {
        $lastSync = $this->getLastSync();
        $logs = Schema::hasTable('ik_sync_logs')
            ? DB::table('ik_sync_logs')->orderByDesc('id')->limit(20)->get()->toArray()
            : [];

        $tableCounts = [];
        foreach ([
            'ik_kelompok_units' => 'Kelompok & Unit',
            'ik_master_documents' => 'Master Dokumen',
            'ik_audit_records' => 'Riwayat Audit',
            'ik_monthly_overrides' => 'Override Bulanan',
            'ik_audit_drafts' => 'Draft Aktif',
            'ik_manual_audits' => 'Temuan Tambahan Manual',
            'ik_audit_edits' => 'Edit Manual (Override Web)',
            'ik_sync_logs' => 'Log Sinkronisasi',
        ] as $tbl => $label) {
            $tableCounts[] = [
                'table' => $tbl,
                'label' => $label,
                'rows' => Schema::hasTable($tbl) ? DB::table($tbl)->count() : 0,
                'size_kb' => $this->getTableSizeKb($tbl),
            ];
        }

        $dbSizeMb = $this->getDatabaseSizeMb();
        $quotaMb = (int) config('spindo.neon_quota_mb', 1024);

        return [
            'lastSync' => $lastSync,
            'logs' => $logs,
            'tableCounts' => $tableCounts,
            'dbSizeMb' => $dbSizeMb,
            'quotaMb' => $quotaMb,
            'usagePct' => $quotaMb > 0 ? round(($dbSizeMb / $quotaMb) * 100, 2) : 0,
            'spreadsheetId' => config('spindo.spreadsheet_id'),
            'spreadsheetUrl' => config('spindo.spreadsheet_url'),
            'rustSyncUrl' => config('spindo.rust_sync_url'),
        ];
    }

    public function createManualAuditRecord(array $payload): array
    {
        $nowWib = now()->timezone('Asia/Jakarta');
        $auditDateRaw = trim((string) ($payload['audit_date'] ?? ''));
        $parsedDate = null;
        if ($auditDateRaw !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $auditDateRaw)) {
            try {
                $parsedDate = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $auditDateRaw, 'Asia/Jakarta');
            } catch (\Throwable) {
                $parsedDate = null;
            }
        }
        $auditMonth = $parsedDate
            ? $parsedDate->format('Y-m')
            : trim((string) ($payload['audit_month'] ?? $nowWib->format('Y-m')));
        $kelompok = trim((string) ($payload['kelompok'] ?? 'Tubing Eksisting'));
        $unit = trim((string) ($payload['unit_dashboard'] ?? ''));
        $mesin = trim((string) ($payload['mesin'] ?? $unit));
        if ($unit !== '' && Schema::hasTable('ik_kelompok_units')) {
            $ku = DB::table('ik_kelompok_units')
                ->where('unit_dashboard', $unit)
                ->when($kelompok !== '', fn ($q) => $q->where('kelompok', $kelompok))
                ->first();
            if ($ku) {
                $kelompok = $ku->kelompok;
                $mesin = $ku->mesin_master;
            }
        }

        $jenis = trim((string) ($payload['jenis_dokumen'] ?? 'Instruksi Kerja')) ?: 'Instruksi Kerja';
        $kategoriUtama = (str_contains(strtolower($jenis), 'daily check') || str_contains(strtolower($jenis), 'check sheet'))
            ? 'Daily Check'
            : 'Dokumen Kerja';

        $noDok = trim((string) ($payload['no_dokumen'] ?? ''));
        $namaDok = trim((string) ($payload['nama_dokumen'] ?? ''));
        $revDok = trim((string) ($payload['rev_dok'] ?? ''));
        $pic = trim((string) ($payload['pic'] ?? ''));
        $lokasi = trim((string) ($payload['lokasi_dokumen'] ?? ''));
        $status = strtoupper(trim((string) ($payload['status'] ?? 'O')));
        if (! in_array($status, ['V', 'O', 'X'], true)) {
            $status = 'O';
        }
        $temuan = trim((string) ($payload['temuan'] ?? ''));
        $keterangan = trim((string) ($payload['keterangan'] ?? ''));
        $auditor = trim((string) ($payload['auditor'] ?? ''));
        $evidenceUrl = trim((string) ($payload['evidence_url'] ?? ''));
        $evidenceFileId = $this->extractDriveFileId($evidenceUrl);

        $auditDay = $parsedDate ? $parsedDate->format('d') : $nowWib->format('d');
        $auditId = 'MAN-'.str_replace('-', '', $auditMonth).$auditDay.'-'.$nowWib->format('His').'-'.strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
        $waktuText = ($parsedDate ? $parsedDate->format('d/m/Y') : $nowWib->format('d/m/Y')).' '.$nowWib->format('H:i:s');
        $direvisi = 'Input Manual '.$nowWib->format('d/m/Y H:i').($auditor !== '' ? " ({$auditor})" : '');
        $now = now();

        $auditRecordId = DB::transaction(function () use (
            $auditId, $waktuText, $auditMonth, $kelompok, $mesin, $unit, $jenis, $kategoriUtama,
            $noDok, $namaDok, $revDok, $pic, $lokasi, $status, $temuan, $evidenceUrl,
            $evidenceFileId, $keterangan, $auditor, $direvisi, $now
        ) {
            $manualId = DB::table('ik_manual_audits')->insertGetId([
                'audit_id' => $auditId,
                'tanggal_audit_raw' => $waktuText,
                'audit_month' => $auditMonth,
                'area' => $kelompok,
                'mesin' => $mesin,
                'unit_dashboard' => $unit,
                'kelompok' => $kelompok,
                'jenis_dokumen' => $jenis,
                'kategori_utama' => $kategoriUtama,
                'no_dokumen' => $noDok,
                'nama_dokumen' => $namaDok,
                'rev_dok' => $revDok,
                'tanggal_dok' => '',
                'pic' => $pic,
                'lokasi_dokumen' => $lokasi,
                'status' => $status,
                'temuan' => $temuan,
                'evidence_url' => $evidenceUrl,
                'evidence_file_id' => $evidenceFileId,
                'keterangan' => $keterangan,
                'auditor' => $auditor,
                'direvisi' => $direvisi,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return DB::table('ik_audit_records')->insertGetId([
                'row_index' => -((int) $manualId),
                'audit_id' => $auditId,
                'tanggal_audit_raw' => $waktuText,
                'audit_month' => $auditMonth,
                'area' => $kelompok,
                'mesin' => $mesin,
                'unit_dashboard' => $unit,
                'kelompok' => $kelompok,
                'jenis_dokumen' => $jenis,
                'kategori_utama' => $kategoriUtama,
                'no_dokumen' => $noDok,
                'nama_dokumen' => $namaDok,
                'rev_dok' => $revDok,
                'tanggal_dok' => '',
                'pic' => $pic,
                'lokasi_dokumen' => $lokasi,
                'status' => $status,
                'temuan' => $temuan,
                'evidence_url' => $evidenceUrl,
                'evidence_file_id' => $evidenceFileId,
                'keterangan' => $keterangan,
                'auditor' => $auditor,
                'kode' => '',
                'direvisi' => $direvisi,
                'urutan_cek' => '',
                'waktu_cek' => $waktuText,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        return [
            'id' => (int) $auditRecordId,
            'audit_id' => $auditId,
            'bulan' => $auditMonth,
            'kelompok' => $kelompok,
            'unit' => $unit,
            'mesin' => $mesin,
            'jenis' => $jenis,
            'kategori' => $kategoriUtama,
            'no_dok' => $noDok !== '' ? $noDok : '—',
            'nama_dok' => $namaDok,
            'rev' => $revDok !== '' ? $revDok : '-',
            'rev_raw' => $revDok,
            'pic' => $pic !== '' ? $pic : '-',
            'pic_raw' => $pic,
            'lokasi' => $lokasi !== '' ? $lokasi : '-',
            'lokasi_raw' => $lokasi,
            'status' => $status,
            'status_raw' => $status,
            'temuan' => $temuan,
            'keterangan' => $keterangan,
            'auditor' => $auditor !== '' ? $auditor : '-',
            'auditor_raw' => $auditor,
            'direvisi' => $direvisi,
            'is_edited' => false,
            'is_manual' => true,
            'edited_by' => $auditor,
            'waktu' => $waktuText,
            'evidence_url' => $evidenceUrl,
            'evidence_file_id' => $evidenceFileId,
        ];
    }

    public function deleteManualAuditRecord(int $id): bool
    {
        $rec = DB::table('ik_audit_records')->where('id', $id)->first();
        if (! $rec || ((int) $rec->row_index) >= 0) {
            return false;
        }
        $manualId = abs((int) $rec->row_index);

        DB::transaction(function () use ($id, $manualId, $rec) {
            DB::table('ik_audit_records')->where('id', $id)->delete();
            if (Schema::hasTable('ik_manual_audits')) {
                DB::table('ik_manual_audits')->where('id', $manualId)->delete();
            }
            if (Schema::hasTable('ik_audit_edits')) {
                DB::table('ik_audit_edits')->where('record_key', $rec->audit_id.'|'.$rec->row_index)->delete();
            }
        });

        return true;
    }

    public function findAuditRecordRaw(int $id): ?object
    {
        return DB::table('ik_audit_records')->where('id', $id)->first();
    }

    private function ensureNoDokumenEditColumn(): void
    {
        try {
            if (Schema::hasTable('ik_audit_edits') && ! Schema::hasColumn('ik_audit_edits', 'no_dokumen')) {
                Schema::table('ik_audit_edits', function ($table) {
                    $table->string('no_dokumen', 150)->nullable()->after('row_index');
                });
            }
        } catch (\Throwable) {
            // Safe no-op if concurrent migration already added it
        }
    }

    public function updateAuditRecord(int $id, array $payload): ?array
    {
        $rec = DB::table('ik_audit_records')->where('id', $id)->first();
        if (! $rec) {
            return null;
        }

        $this->ensureNoDokumenEditColumn();

        $status = strtoupper(trim((string) ($payload['status'] ?? $rec->status)));
        if (! in_array($status, ['V', 'O', 'X', ''], true)) {
            $status = $rec->status;
        }

        $hasNoDokChange = array_key_exists('no_dokumen', $payload) && trim((string) $payload['no_dokumen']) !== '';
        $noDokumen = $hasNoDokChange ? trim((string) $payload['no_dokumen']) : trim((string) ($rec->no_dokumen ?? ''));

        $temuan = trim((string) ($payload['temuan'] ?? ''));
        $keterangan = trim((string) ($payload['keterangan'] ?? ''));
        $lokasi = trim((string) ($payload['lokasi_dokumen'] ?? ''));
        $pic = trim((string) ($payload['pic'] ?? ''));
        $rev = trim((string) ($payload['rev_dok'] ?? ''));
        $auditor = trim((string) ($payload['auditor'] ?? ''));
        $evidenceUrl = trim((string) ($payload['evidence_url'] ?? ''));
        $evidenceFileId = $this->extractDriveFileId($evidenceUrl);
        $editedBy = trim((string) ($payload['edited_by'] ?? ''));
        $direvisi = 'Edit Web '.now()->timezone('Asia/Jakarta')->format('d/m/Y H:i')
            .($editedBy !== '' ? " ({$editedBy})" : '');
        $recordKey = $rec->audit_id.'|'.$rec->row_index;
        $now = now();

        DB::transaction(function () use (
            $id, $rec, $recordKey, $noDokumen, $hasNoDokChange, $status, $temuan, $keterangan, $lokasi, $pic, $rev,
            $auditor, $evidenceUrl, $evidenceFileId, $direvisi, $editedBy, $now
        ) {
            $recordUpdate = [
                'status' => $status,
                'temuan' => $temuan,
                'keterangan' => $keterangan,
                'lokasi_dokumen' => $lokasi,
                'pic' => $pic,
                'rev_dok' => $rev,
                'auditor' => $auditor,
                'evidence_url' => $evidenceUrl,
                'evidence_file_id' => $evidenceFileId,
                'direvisi' => $direvisi,
                'updated_at' => $now,
            ];
            if ($hasNoDokChange) {
                $recordUpdate['no_dokumen'] = $noDokumen;
            }

            DB::table('ik_audit_records')->where('id', $id)->update($recordUpdate);

            if (((int) $rec->row_index) < 0 && Schema::hasTable('ik_manual_audits')) {
                DB::table('ik_manual_audits')->where('id', abs((int) $rec->row_index))->update($recordUpdate);
            } elseif (Schema::hasTable('ik_audit_edits')) {
                $existingEdit = DB::table('ik_audit_edits')->where('record_key', $recordKey)->first();
                $editRow = [
                    'audit_id' => $rec->audit_id,
                    'row_index' => (int) $rec->row_index,
                    'status' => $status,
                    'temuan' => $temuan,
                    'keterangan' => $keterangan,
                    'lokasi_dokumen' => $lokasi,
                    'pic' => $pic,
                    'rev_dok' => $rev,
                    'auditor' => $auditor,
                    'evidence_url' => $evidenceUrl,
                    'evidence_file_id' => $evidenceFileId,
                    'direvisi' => $direvisi,
                    'edited_by' => $editedBy,
                    'updated_at' => $now,
                    'created_at' => $existingEdit?->created_at ?? $now,
                ];
                if (Schema::hasColumn('ik_audit_edits', 'no_dokumen')) {
                    $editRow['no_dokumen'] = $hasNoDokChange ? $noDokumen : ($existingEdit->no_dokumen ?? null);
                }

                DB::table('ik_audit_edits')->updateOrInsert(
                    ['record_key' => $recordKey],
                    $editRow
                );
            }
        });

        return [
            'id' => $id,
            'no_dok' => $noDokumen !== '' ? $noDokumen : '—',
            'status' => $status ?: '-',
            'status_raw' => $status,
            'temuan' => $temuan,
            'keterangan' => $keterangan,
            'lokasi' => $lokasi !== '' ? $lokasi : '-',
            'lokasi_raw' => $lokasi,
            'pic' => $pic !== '' ? $pic : '-',
            'pic_raw' => $pic,
            'rev' => $rev !== '' ? $rev : '-',
            'rev_raw' => $rev,
            'auditor' => $auditor !== '' ? $auditor : '-',
            'auditor_raw' => $auditor,
            'evidence_url' => $evidenceUrl,
            'evidence_file_id' => $evidenceFileId,
            'direvisi' => $direvisi,
            'edited_by' => $editedBy,
            'is_edited' => true,
        ];
    }

    public function resetAuditRecordEdit(int $id): bool
    {
        $rec = DB::table('ik_audit_records')->where('id', $id)->first();
        if (! $rec || ! Schema::hasTable('ik_audit_edits')) {
            return false;
        }
        $recordKey = $rec->audit_id.'|'.$rec->row_index;

        return DB::table('ik_audit_edits')->where('record_key', $recordKey)->delete() > 0;
    }

    private function extractDriveFileId(string $url): string
    {
        if ($url === '') {
            return '';
        }
        if (preg_match('#/d/([a-zA-Z0-9_-]{10,})#', $url, $m)) {
            return $m[1];
        }
        if (preg_match('/[?&]id=([a-zA-Z0-9_-]{10,})/', $url, $m)) {
            return $m[1];
        }

        return '';
    }

    private function getDatabaseSizeMb(): float
    {
        try {
            if (DB::connection()->getDriverName() === 'pgsql') {
                $row = DB::selectOne('SELECT pg_database_size(current_database()) AS bytes');

                return round(((float) ($row->bytes ?? 0)) / 1048576, 2);
            }
        } catch (Throwable) {
        }

        return 0.0;
    }

    private function getTableSizeKb(string $table): float
    {
        try {
            if (DB::connection()->getDriverName() === 'pgsql' && Schema::hasTable($table)) {
                $row = DB::selectOne('SELECT pg_total_relation_size(?) AS bytes', [$table]);

                return round(((float) ($row->bytes ?? 0)) / 1024, 1);
            }
        } catch (Throwable) {
        }

        return 0.0;
    }

    public function formatMonthLabel(string $ym): string
    {
        if (! preg_match('/^(\d{4})-(\d{2})$/', $ym, $m)) {
            return $ym;
        }
        $names = [
            '01' => 'Jan', '02' => 'Feb', '03' => 'Mar', '04' => 'Apr',
            '05' => 'Mei', '06' => 'Jun', '07' => 'Jul', '08' => 'Agu',
            '09' => 'Sep', '10' => 'Okt', '11' => 'Nov', '12' => 'Des',
        ];

        return ($names[$m[2]] ?? $m[2]).' '.$m[1];
    }

    private function emptyKpi(): array
    {
        return [
            'compliance_pct' => 0.0,
            'diaudit' => 0,
            'sesuai_v' => 0,
            'temuan_o' => 0,
            'hilang_x' => 0,
            'non_compliant' => 0,
            'dok_kerja_pct' => 0.0,
            'dok_kerja_diaudit' => 0,
            'dok_kerja_sesuai' => 0,
            'daily_check_pct' => 0.0,
            'daily_check_diaudit' => 0,
            'daily_check_sesuai' => 0,
            'draft_count' => 0,
            'evidence_count' => 0,
            'units_count' => 0,
        ];
    }
}
