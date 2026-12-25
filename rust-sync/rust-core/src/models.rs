use serde::{Deserialize, Serialize};
use serde_json::Value;

#[derive(Debug, Clone, Serialize, Deserialize)]
pub struct KelompokUnit {
    pub kelompok: String,
    pub unit_dashboard: String,
    pub mesin_master: String,
    pub is_tubing: bool,
    pub sort_order: i32,
}

#[derive(Debug, Clone, Serialize, Deserialize)]
pub struct MasterDocument {
    pub row_index: i32,
    pub area: String,
    pub mesin: String,
    pub unit_dashboard: String,
    pub kelompok: String,
    pub jenis_dokumen: String,
    pub kategori_utama: String,
    pub no_dokumen: String,
    pub nama_dokumen: String,
    pub rev: String,
    pub tanggal_dok: String,
    pub pic: String,
    pub lokasi_dok: String,
    pub kategori: String,
    pub keterangan: String,
}

#[derive(Debug, Clone, Serialize, Deserialize)]
pub struct AuditRecord {
    pub row_index: i32,
    pub audit_id: String,
    pub tanggal_audit_raw: String,
    pub audit_month: String,
    pub area: String,
    pub mesin: String,
    pub unit_dashboard: String,
    pub kelompok: String,
    pub jenis_dokumen: String,
    pub kategori_utama: String,
    pub no_dokumen: String,
    pub nama_dokumen: String,
    pub rev_dok: String,
    pub tanggal_dok: String,
    pub pic: String,
    pub lokasi_dokumen: String,
    pub status: String,
    pub temuan: String,
    pub evidence_url: String,
    pub evidence_file_id: String,
    pub keterangan: String,
    pub auditor: String,
    pub kode: String,
    pub direvisi: String,
    pub urutan_cek: String,
    pub waktu_cek: String,
}

#[derive(Debug, Clone, Serialize, Deserialize)]
pub struct MonthlyOverride {
    pub bulan: String,
    pub kategori: String,
    pub kelompok: String,
    pub unit: String,
    pub diaudit: i32,
    pub sesuai_v: i32,
}

#[derive(Debug, Clone, Serialize, Deserialize)]
pub struct AuditDraft {
    pub draft_key: String,
    pub area: String,
    pub mesin: String,
    pub unit_dashboard: String,
    pub kelompok: String,
    pub audit_id: String,
    pub updated_at_text: String,
    pub auditor: String,
    pub total_items: i32,
    pub count_v: i32,
    pub count_o: i32,
    pub count_x: i32,
    pub items_json: Value,
}

#[derive(Debug, Clone)]
pub struct ParsedWorkbook {
    pub source_hash: String,
    pub kelompok_units: Vec<KelompokUnit>,
    pub master_documents: Vec<MasterDocument>,
    pub audit_records: Vec<AuditRecord>,
    pub monthly_overrides: Vec<MonthlyOverride>,
    pub audit_drafts: Vec<AuditDraft>,
}

#[derive(Debug, Clone, Serialize, Deserialize)]
pub struct SyncResponse {
    pub status: String,
    pub message: String,
    pub spreadsheet_id: String,
    pub source_hash: String,
    pub skipped: bool,
    pub kelompok_count: i32,
    pub master_count: i32,
    pub audit_count: i32,
    pub override_count: i32,
    pub draft_count: i32,
    pub total_rows: i32,
    pub duration_ms: i64,
}
