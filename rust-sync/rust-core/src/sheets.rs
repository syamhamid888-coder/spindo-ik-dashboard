use anyhow::{Context, Result};
use regex::Regex;
use reqwest::Client;
use serde_json::Value;
use sha2::{Digest, Sha256};
use std::collections::HashMap;
use std::sync::OnceLock;

use crate::models::{
    AuditDraft, AuditRecord, KelompokUnit, MasterDocument, MonthlyOverride, ParsedWorkbook,
};

const SHEETS: [&str; 5] = ["Kelompok", "Master", "Audit", "Override", "Draft"];

pub async fn fetch_and_parse_workbook(spreadsheet_id: &str) -> Result<ParsedWorkbook> {
    let client = Client::builder()
        .user_agent("spindo-ik-rust-sync/1.0")
        .timeout(std::time::Duration::from_secs(60))
        .build()?;

    let mut raw_map: HashMap<&'static str, String> = HashMap::new();
    let mut hasher = Sha256::new();

    for sheet in SHEETS {
        let url = format!(
            "https://docs.google.com/spreadsheets/d/{}/gviz/tq?tqx=out:csv&sheet={}",
            spreadsheet_id,
            urlencoding(sheet)
        );
        let resp = client
            .get(&url)
            .send()
            .await
            .with_context(|| format!("Failed to fetch sheet '{sheet}'"))?;
        let status = resp.status();
        if !status.is_success() {
            anyhow::bail!("Google Sheets returned HTTP {status} for sheet '{sheet}'");
        }
        let body = resp
            .text()
            .await
            .with_context(|| format!("Failed to read body for sheet '{sheet}'"))?;

        if body.trim_start().starts_with("<!DOCTYPE html") || body.trim_start().starts_with("<html")
        {
            anyhow::bail!(
                "Sheet '{sheet}' returned HTML instead of CSV (pastikan sharing spreadsheet = Anyone with the link / Viewer)"
            );
        }

        hasher.update(sheet.as_bytes());
        hasher.update(b"\n");
        hasher.update(body.as_bytes());
        hasher.update(b"\n---\n");
        raw_map.insert(sheet, body);
    }

    let source_hash = hex::encode(hasher.finalize());

    let kelompok_units = parse_kelompok(raw_map.get("Kelompok").map(String::as_str).unwrap_or(""))?;
    let mut mesin_lookup: HashMap<String, (String, String)> = HashMap::new();
    for k in &kelompok_units {
        mesin_lookup.insert(
            normalize_key(&k.mesin_master),
            (k.kelompok.clone(), k.unit_dashboard.clone()),
        );
        mesin_lookup
            .entry(normalize_key(&k.unit_dashboard))
            .or_insert_with(|| (k.kelompok.clone(), k.unit_dashboard.clone()));
    }

    let master_documents = parse_master(
        raw_map.get("Master").map(String::as_str).unwrap_or(""),
        &mesin_lookup,
    )?;
    let audit_records = parse_audit(
        raw_map.get("Audit").map(String::as_str).unwrap_or(""),
        &mesin_lookup,
    )?;
    let monthly_overrides =
        parse_override(raw_map.get("Override").map(String::as_str).unwrap_or(""))?;
    let audit_drafts = parse_draft(
        raw_map.get("Draft").map(String::as_str).unwrap_or(""),
        &mesin_lookup,
    )?;

    Ok(ParsedWorkbook {
        source_hash,
        kelompok_units,
        master_documents,
        audit_records,
        monthly_overrides,
        audit_drafts,
    })
}

fn urlencoding(s: &str) -> String {
    url::form_urlencoded::byte_serialize(s.as_bytes()).collect()
}

fn normalize_key(s: &str) -> String {
    s.trim().to_lowercase().replace(['\t', '\r', '\n'], " ")
}

fn clean_cell(rec: &csv::StringRecord, idx: usize) -> String {
    rec.get(idx).unwrap_or("").trim().to_string()
}

fn classify_kategori_utama(jenis_dokumen: &str) -> String {
    let lower = jenis_dokumen.to_lowercase();
    if lower.contains("daily check") || lower.contains("check sheet") {
        "Daily Check".to_string()
    } else {
        "Dokumen Kerja".to_string()
    }
}

fn resolve_kelompok_and_unit(
    area: &str,
    mesin: &str,
    lookup: &HashMap<String, (String, String)>,
) -> (String, String) {
    let key = normalize_key(mesin);
    if let Some((kel, unit)) = lookup.get(&key) {
        return (kel.clone(), unit.clone());
    }
    let area_lower = area.trim().to_lowercase();
    let fallback_kel = if area_lower.contains("tubing 1") || area_lower.contains("ekspansi") {
        "Tubing Ekspansi"
    } else if area_lower.contains("tubing 2") || area_lower.contains("eksisting") {
        "Tubing Eksisting"
    } else if area_lower.contains("tubing") {
        if key.contains("507") || key.contains("508") || key.contains("509") || key.contains("502") || key.contains("varnish") {
            "Tubing Ekspansi"
        } else {
            "Tubing Eksisting"
        }
    } else if area_lower.contains("repro.a1") || area_lower.contains("repro area 1") {
        "Repro Area 1"
    } else if area_lower.contains("repro.a2") || area_lower.contains("repro area 2") {
        "Repro Area 2"
    } else if area_lower.contains("repro.a3") || area_lower.contains("repro area 3") {
        "Repro Area 3"
    } else if area_lower.contains("workshop") {
        "Workshop"
    } else if area_lower.contains("quality") {
        "Quality"
    } else if !area.trim().is_empty() {
        area.trim()
    } else {
        "Lainnya"
    };

    let fallback_unit = if !mesin.trim().is_empty() {
        mesin.trim().to_string()
    } else {
        fallback_kel.to_string()
    };

    (fallback_kel.to_string(), fallback_unit)
}

fn extract_month(tanggal_audit: &str, waktu_cek: &str, audit_id: &str) -> String {
    static RE_ISO: OnceLock<Regex> = OnceLock::new();
    static RE_DMY: OnceLock<Regex> = OnceLock::new();
    static RE_AUD: OnceLock<Regex> = OnceLock::new();

    let re_iso = RE_ISO.get_or_init(|| Regex::new(r"(20\d{2})[-/](\d{1,2})[-/]\d{1,2}").unwrap());
    let re_dmy = RE_DMY.get_or_init(|| Regex::new(r"\d{1,2}[-/](\d{1,2})[-/](20\d{2})").unwrap());
    let re_aud = RE_AUD.get_or_init(|| Regex::new(r"AUD-(20\d{2})(\d{2})").unwrap());

    for candidate in [tanggal_audit, waktu_cek] {
        let s = candidate.trim();
        if s.is_empty() {
            continue;
        }
        if let Some(c) = re_iso.captures(s) {
            if let Ok(m) = c[2].parse::<u32>() {
                if (1..=12).contains(&m) {
                    return format!("{}-{:02}", &c[1], m);
                }
            }
        }
        if let Some(c) = re_dmy.captures(s) {
            if let Ok(m) = c[1].parse::<u32>() {
                if (1..=12).contains(&m) {
                    return format!("{}-{:02}", &c[2], m);
                }
            }
        }
    }

    if let Some(c) = re_aud.captures(audit_id.trim()) {
        return format!("{}-{}", &c[1], &c[2]);
    }

    String::new()
}

fn extract_drive_file_id(url: &str) -> String {
    static RE_D: OnceLock<Regex> = OnceLock::new();
    static RE_ID: OnceLock<Regex> = OnceLock::new();
    let s = url.trim();
    if s.is_empty() {
        return String::new();
    }
    let re_d = RE_D.get_or_init(|| Regex::new(r"/d/([a-zA-Z0-9_-]{10,})").unwrap());
    if let Some(c) = re_d.captures(s) {
        return c[1].to_string();
    }
    let re_id = RE_ID.get_or_init(|| Regex::new(r"[?&]id=([a-zA-Z0-9_-]{10,})").unwrap());
    if let Some(c) = re_id.captures(s) {
        return c[1].to_string();
    }
    String::new()
}

fn parse_kelompok(csv_text: &str) -> Result<Vec<KelompokUnit>> {
    let mut rdr = csv::ReaderBuilder::new()
        .flexible(true)
        .from_reader(csv_text.as_bytes());
    let mut out = Vec::new();
    let mut order = 1i32;

    for result in rdr.records() {
        let rec = result?;
        let kelompok = clean_cell(&rec, 0);
        let unit_dashboard = clean_cell(&rec, 1);
        let mesin_master = clean_cell(&rec, 2);
        if kelompok.is_empty() && unit_dashboard.is_empty() && mesin_master.is_empty() {
            continue;
        }
        let is_tubing = kelompok.to_lowercase().contains("tubing");
        out.push(KelompokUnit {
            kelompok,
            unit_dashboard: if unit_dashboard.is_empty() {
                mesin_master.clone()
            } else {
                unit_dashboard
            },
            mesin_master: if mesin_master.is_empty() {
                clean_cell(&rec, 1)
            } else {
                mesin_master
            },
            is_tubing,
            sort_order: order,
        });
        order += 1;
    }
    Ok(out)
}

fn parse_master(
    csv_text: &str,
    lookup: &HashMap<String, (String, String)>,
) -> Result<Vec<MasterDocument>> {
    let mut rdr = csv::ReaderBuilder::new()
        .flexible(true)
        .from_reader(csv_text.as_bytes());
    let mut out = Vec::new();
    let mut row_index = 2i32;

    for result in rdr.records() {
        let rec = result?;
        let area = clean_cell(&rec, 0);
        let mesin = clean_cell(&rec, 1);
        let jenis_dokumen = clean_cell(&rec, 2);
        let no_dokumen = clean_cell(&rec, 3);
        let nama_dokumen = clean_cell(&rec, 4);
        if area.is_empty() && mesin.is_empty() && nama_dokumen.is_empty() {
            row_index += 1;
            continue;
        }
        let (kelompok, unit_dashboard) = resolve_kelompok_and_unit(&area, &mesin, lookup);
        let kategori_utama = classify_kategori_utama(&jenis_dokumen);
        out.push(MasterDocument {
            row_index,
            area,
            mesin,
            unit_dashboard,
            kelompok,
            jenis_dokumen,
            kategori_utama,
            no_dokumen,
            nama_dokumen,
            rev: clean_cell(&rec, 5),
            tanggal_dok: clean_cell(&rec, 6),
            pic: clean_cell(&rec, 7),
            lokasi_dok: clean_cell(&rec, 8),
            kategori: clean_cell(&rec, 9),
            keterangan: clean_cell(&rec, 10),
        });
        row_index += 1;
    }
    Ok(out)
}

fn parse_audit(
    csv_text: &str,
    lookup: &HashMap<String, (String, String)>,
) -> Result<Vec<AuditRecord>> {
    let mut rdr = csv::ReaderBuilder::new()
        .flexible(true)
        .from_reader(csv_text.as_bytes());
    let mut out = Vec::new();
    let mut row_index = 2i32;

    for result in rdr.records() {
        let rec = result?;
        let audit_id = clean_cell(&rec, 0);
        let tanggal_audit_raw = clean_cell(&rec, 1);
        let area = clean_cell(&rec, 2);
        let mesin = clean_cell(&rec, 3);
        let jenis_dokumen = clean_cell(&rec, 4);
        let no_dokumen = clean_cell(&rec, 5);
        let nama_dokumen = clean_cell(&rec, 6);
        if audit_id.is_empty() && area.is_empty() && nama_dokumen.is_empty() {
            row_index += 1;
            continue;
        }
        let waktu_cek = clean_cell(&rec, 19);
        let audit_month = extract_month(&tanggal_audit_raw, &waktu_cek, &audit_id);
        let (kelompok, unit_dashboard) = resolve_kelompok_and_unit(&area, &mesin, lookup);
        let kategori_utama = classify_kategori_utama(&jenis_dokumen);
        let status_raw = clean_cell(&rec, 11).to_uppercase();
        let status = match status_raw.as_str() {
            "V" | "O" | "X" => status_raw,
            "" => String::new(),
            other => other.chars().take(1).collect(),
        };
        let evidence_url = clean_cell(&rec, 13);
        let evidence_file_id = extract_drive_file_id(&evidence_url);

        out.push(AuditRecord {
            row_index,
            audit_id,
            tanggal_audit_raw,
            audit_month,
            area,
            mesin,
            unit_dashboard,
            kelompok,
            jenis_dokumen,
            kategori_utama,
            no_dokumen,
            nama_dokumen,
            rev_dok: clean_cell(&rec, 7),
            tanggal_dok: clean_cell(&rec, 8),
            pic: clean_cell(&rec, 9),
            lokasi_dokumen: clean_cell(&rec, 10),
            status,
            temuan: clean_cell(&rec, 12),
            evidence_url,
            evidence_file_id,
            keterangan: clean_cell(&rec, 14),
            auditor: clean_cell(&rec, 15),
            kode: clean_cell(&rec, 16),
            direvisi: clean_cell(&rec, 17),
            urutan_cek: clean_cell(&rec, 18),
            waktu_cek,
        });
        row_index += 1;
    }
    Ok(out)
}

fn parse_override(csv_text: &str) -> Result<Vec<MonthlyOverride>> {
    let mut rdr = csv::ReaderBuilder::new()
        .flexible(true)
        .from_reader(csv_text.as_bytes());
    let mut out = Vec::new();

    for result in rdr.records() {
        let rec = result?;
        let bulan = clean_cell(&rec, 0);
        let kategori = clean_cell(&rec, 1);
        let kelompok = clean_cell(&rec, 2);
        let unit = clean_cell(&rec, 3);
        if bulan.is_empty() || kelompok.is_empty() {
            continue;
        }
        let diaudit: i32 = clean_cell(&rec, 4).parse().unwrap_or(0);
        let sesuai_v: i32 = clean_cell(&rec, 5).parse().unwrap_or(0);
        out.push(MonthlyOverride {
            bulan,
            kategori: if kategori.is_empty() {
                "Dokumen Kerja".to_string()
            } else {
                kategori
            },
            kelompok,
            unit,
            diaudit,
            sesuai_v,
        });
    }
    Ok(out)
}

fn parse_draft(
    csv_text: &str,
    lookup: &HashMap<String, (String, String)>,
) -> Result<Vec<AuditDraft>> {
    let mut rdr = csv::ReaderBuilder::new()
        .flexible(true)
        .from_reader(csv_text.as_bytes());
    let mut out = Vec::new();
    let mut seen_keys: HashMap<String, usize> = HashMap::new();

    for result in rdr.records() {
        let rec = result?;
        let draft_key = clean_cell(&rec, 0);
        let area = clean_cell(&rec, 1);
        let mesin = clean_cell(&rec, 2);
        let audit_id = clean_cell(&rec, 3);
        let updated_at_text = clean_cell(&rec, 4);
        let json_str = clean_cell(&rec, 5);
        if draft_key.is_empty() && area.is_empty() && mesin.is_empty() {
            continue;
        }
        let (kelompok, unit_dashboard) = resolve_kelompok_and_unit(&area, &mesin, lookup);
        let parsed: Value = serde_json::from_str(&json_str).unwrap_or(Value::Null);
        let auditor = parsed
            .get("auditor")
            .and_then(|v| v.as_str())
            .unwrap_or("")
            .trim()
            .to_string();
        let items = parsed
            .get("items")
            .and_then(|v| v.as_array())
            .cloned()
            .unwrap_or_default();

        let mut count_v = 0i32;
        let mut count_o = 0i32;
        let mut count_x = 0i32;
        for item in &items {
            match item
                .get("status")
                .and_then(|v| v.as_str())
                .unwrap_or("")
                .trim()
                .to_uppercase()
                .as_str()
            {
                "V" => count_v += 1,
                "O" => count_o += 1,
                "X" => count_x += 1,
                _ => {}
            }
        }

        let item = AuditDraft {
            draft_key: draft_key.clone(),
            area,
            mesin,
            unit_dashboard,
            kelompok,
            audit_id,
            updated_at_text,
            auditor,
            total_items: items.len() as i32,
            count_v,
            count_o,
            count_x,
            items_json: Value::Array(items),
        };

        if let Some(&idx) = seen_keys.get(&draft_key) {
            out[idx] = item;
        } else {
            seen_keys.insert(draft_key, out.len());
            out.push(item);
        }
    }
    Ok(out)
}
