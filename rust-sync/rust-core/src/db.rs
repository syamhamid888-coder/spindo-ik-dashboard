use anyhow::{Context, Result};
use tokio_postgres::types::ToSql;
use tokio_postgres::{Client, Transaction};
use tokio_postgres_rustls::MakeRustlsConnect;

use crate::models::{
    AuditDraft, AuditRecord, KelompokUnit, MasterDocument, MonthlyOverride, ParsedWorkbook,
};

pub async fn connect_postgres(database_url: &str) -> Result<Client> {
    let _ = rustls::crypto::ring::default_provider().install_default();

    let mut root_store = rustls::RootCertStore::empty();
    root_store.extend(webpki_roots::TLS_SERVER_ROOTS.iter().cloned());

    let tls_config = rustls::ClientConfig::builder()
        .with_root_certificates(root_store)
        .with_no_client_auth();
    let tls = MakeRustlsConnect::new(tls_config);

    // Strip channel_binding query param unsupported by tokio-postgres URL parser
    let cleaned_url = clean_pg_url(database_url);

    let (client, connection) = tokio_postgres::connect(&cleaned_url, tls)
        .await
        .context("Failed to connect to Neon Postgres")?;

    tokio::spawn(async move {
        if let Err(e) = connection.await {
            eprintln!("[neon-pg] connection error: {e}");
        }
    });

    Ok(client)
}

fn clean_pg_url(raw: &str) -> String {
    if let Ok(mut parsed) = url::Url::parse(raw) {
        let pairs: Vec<(String, String)> = parsed
            .query_pairs()
            .filter(|(k, _)| k != "channel_binding")
            .map(|(k, v)| (k.into_owned(), v.into_owned()))
            .collect();
        parsed.query_pairs_mut().clear().extend_pairs(pairs);
        parsed.to_string()
    } else {
        raw.to_string()
    }
}

pub async fn ensure_schema(client: &Client) -> Result<()> {
    client
        .batch_execute(
            r#"
            CREATE TABLE IF NOT EXISTS ik_kelompok_units (
                id BIGSERIAL PRIMARY KEY,
                kelompok VARCHAR(100) NOT NULL,
                unit_dashboard VARCHAR(120) NOT NULL,
                mesin_master VARCHAR(120) NOT NULL,
                is_tubing BOOLEAN NOT NULL DEFAULT FALSE,
                sort_order INTEGER NOT NULL DEFAULT 0,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
            );

            CREATE TABLE IF NOT EXISTS ik_master_documents (
                id BIGSERIAL PRIMARY KEY,
                row_index INTEGER NOT NULL DEFAULT 0,
                area VARCHAR(100) NOT NULL DEFAULT '',
                mesin VARCHAR(120) NOT NULL DEFAULT '',
                unit_dashboard VARCHAR(120) NOT NULL DEFAULT '',
                kelompok VARCHAR(100) NOT NULL DEFAULT '',
                jenis_dokumen VARCHAR(120) NOT NULL DEFAULT '',
                kategori_utama VARCHAR(60) NOT NULL DEFAULT 'Dokumen Kerja',
                no_dokumen VARCHAR(150) NOT NULL DEFAULT '',
                nama_dokumen TEXT NOT NULL DEFAULT '',
                rev VARCHAR(40) NOT NULL DEFAULT '',
                tanggal_dok VARCHAR(60) NOT NULL DEFAULT '',
                pic VARCHAR(120) NOT NULL DEFAULT '',
                lokasi_dok TEXT NOT NULL DEFAULT '',
                kategori VARCHAR(120) NOT NULL DEFAULT '',
                keterangan TEXT NOT NULL DEFAULT '',
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
            );
            CREATE INDEX IF NOT EXISTS idx_ik_master_kelompok ON ik_master_documents (kelompok, unit_dashboard);
            CREATE INDEX IF NOT EXISTS idx_ik_master_kategori ON ik_master_documents (kategori_utama, jenis_dokumen);

            CREATE TABLE IF NOT EXISTS ik_audit_records (
                id BIGSERIAL PRIMARY KEY,
                row_index INTEGER NOT NULL DEFAULT 0,
                audit_id VARCHAR(120) NOT NULL DEFAULT '',
                tanggal_audit_raw VARCHAR(80) NOT NULL DEFAULT '',
                audit_month VARCHAR(10) NOT NULL DEFAULT '',
                area VARCHAR(100) NOT NULL DEFAULT '',
                mesin VARCHAR(120) NOT NULL DEFAULT '',
                unit_dashboard VARCHAR(120) NOT NULL DEFAULT '',
                kelompok VARCHAR(100) NOT NULL DEFAULT '',
                jenis_dokumen VARCHAR(120) NOT NULL DEFAULT '',
                kategori_utama VARCHAR(60) NOT NULL DEFAULT 'Dokumen Kerja',
                no_dokumen VARCHAR(150) NOT NULL DEFAULT '',
                nama_dokumen TEXT NOT NULL DEFAULT '',
                rev_dok VARCHAR(40) NOT NULL DEFAULT '',
                tanggal_dok VARCHAR(60) NOT NULL DEFAULT '',
                pic VARCHAR(120) NOT NULL DEFAULT '',
                lokasi_dokumen TEXT NOT NULL DEFAULT '',
                status VARCHAR(10) NOT NULL DEFAULT '',
                temuan TEXT NOT NULL DEFAULT '',
                evidence_url TEXT NOT NULL DEFAULT '',
                evidence_file_id VARCHAR(120) NOT NULL DEFAULT '',
                keterangan TEXT NOT NULL DEFAULT '',
                auditor VARCHAR(120) NOT NULL DEFAULT '',
                kode VARCHAR(80) NOT NULL DEFAULT '',
                direvisi VARCHAR(80) NOT NULL DEFAULT '',
                urutan_cek VARCHAR(30) NOT NULL DEFAULT '',
                waktu_cek VARCHAR(80) NOT NULL DEFAULT '',
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
            );
            CREATE INDEX IF NOT EXISTS idx_ik_audit_month_kel ON ik_audit_records (audit_month, kelompok, unit_dashboard);
            CREATE INDEX IF NOT EXISTS idx_ik_audit_status ON ik_audit_records (status, kategori_utama);

            CREATE TABLE IF NOT EXISTS ik_monthly_overrides (
                id BIGSERIAL PRIMARY KEY,
                bulan VARCHAR(10) NOT NULL,
                kategori VARCHAR(60) NOT NULL,
                kelompok VARCHAR(100) NOT NULL,
                unit VARCHAR(120) NOT NULL DEFAULT '',
                diaudit INTEGER NOT NULL DEFAULT 0,
                sesuai_v INTEGER NOT NULL DEFAULT 0,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
            );
            CREATE INDEX IF NOT EXISTS idx_ik_override_bulan ON ik_monthly_overrides (bulan, kategori, kelompok);

            CREATE TABLE IF NOT EXISTS ik_audit_drafts (
                id BIGSERIAL PRIMARY KEY,
                draft_key VARCHAR(200) UNIQUE NOT NULL,
                area VARCHAR(100) NOT NULL DEFAULT '',
                mesin VARCHAR(120) NOT NULL DEFAULT '',
                unit_dashboard VARCHAR(120) NOT NULL DEFAULT '',
                kelompok VARCHAR(100) NOT NULL DEFAULT '',
                audit_id VARCHAR(120) NOT NULL DEFAULT '',
                updated_at_text VARCHAR(80) NOT NULL DEFAULT '',
                auditor VARCHAR(120) NOT NULL DEFAULT '',
                total_items INTEGER NOT NULL DEFAULT 0,
                count_v INTEGER NOT NULL DEFAULT 0,
                count_o INTEGER NOT NULL DEFAULT 0,
                count_x INTEGER NOT NULL DEFAULT 0,
                items_json JSONB NOT NULL DEFAULT '[]'::jsonb,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
            );

            CREATE TABLE IF NOT EXISTS ik_audit_edits (
                id BIGSERIAL PRIMARY KEY,
                record_key VARCHAR(255) UNIQUE NOT NULL,
                audit_id VARCHAR(120) NOT NULL DEFAULT '',
                row_index INTEGER NOT NULL DEFAULT 0,
                status VARCHAR(10) NOT NULL DEFAULT '',
                temuan TEXT NOT NULL DEFAULT '',
                keterangan TEXT NOT NULL DEFAULT '',
                lokasi_dokumen TEXT NOT NULL DEFAULT '',
                pic VARCHAR(120) NOT NULL DEFAULT '',
                rev_dok VARCHAR(40) NOT NULL DEFAULT '',
                auditor VARCHAR(120) NOT NULL DEFAULT '',
                evidence_url TEXT NOT NULL DEFAULT '',
                evidence_file_id VARCHAR(120) NOT NULL DEFAULT '',
                direvisi VARCHAR(120) NOT NULL DEFAULT '',
                edited_by VARCHAR(120) NOT NULL DEFAULT '',
                created_at TIMESTAMP NOT NULL DEFAULT NOW(),
                updated_at TIMESTAMP NOT NULL DEFAULT NOW()
            );
            CREATE INDEX IF NOT EXISTS idx_ik_audit_edits_lookup ON ik_audit_edits (audit_id, row_index);

            CREATE TABLE IF NOT EXISTS ik_manual_audits (
                id BIGSERIAL PRIMARY KEY,
                audit_id VARCHAR(120) UNIQUE NOT NULL,
                tanggal_audit_raw VARCHAR(80) NOT NULL DEFAULT '',
                audit_month VARCHAR(10) NOT NULL DEFAULT '',
                area VARCHAR(100) NOT NULL DEFAULT '',
                mesin VARCHAR(120) NOT NULL DEFAULT '',
                unit_dashboard VARCHAR(120) NOT NULL DEFAULT '',
                kelompok VARCHAR(100) NOT NULL DEFAULT '',
                jenis_dokumen VARCHAR(120) NOT NULL DEFAULT 'Instruksi Kerja',
                kategori_utama VARCHAR(60) NOT NULL DEFAULT 'Dokumen Kerja',
                no_dokumen VARCHAR(150) NOT NULL DEFAULT '',
                nama_dokumen TEXT NOT NULL DEFAULT '',
                rev_dok VARCHAR(40) NOT NULL DEFAULT '',
                tanggal_dok VARCHAR(60) NOT NULL DEFAULT '',
                pic VARCHAR(120) NOT NULL DEFAULT '',
                lokasi_dokumen TEXT NOT NULL DEFAULT '',
                status VARCHAR(10) NOT NULL DEFAULT 'O',
                temuan TEXT NOT NULL DEFAULT '',
                evidence_url TEXT NOT NULL DEFAULT '',
                evidence_file_id VARCHAR(120) NOT NULL DEFAULT '',
                keterangan TEXT NOT NULL DEFAULT '',
                auditor VARCHAR(120) NOT NULL DEFAULT '',
                direvisi VARCHAR(120) NOT NULL DEFAULT '',
                created_at TIMESTAMP NOT NULL DEFAULT NOW(),
                updated_at TIMESTAMP NOT NULL DEFAULT NOW()
            );

            CREATE TABLE IF NOT EXISTS ik_sync_logs (
                id BIGSERIAL PRIMARY KEY,
                spreadsheet_id VARCHAR(120) NOT NULL DEFAULT '',
                triggered_by VARCHAR(40) NOT NULL DEFAULT 'manual',
                source_hash VARCHAR(128) NOT NULL DEFAULT '',
                status VARCHAR(30) NOT NULL DEFAULT 'success',
                kelompok_count INTEGER NOT NULL DEFAULT 0,
                master_count INTEGER NOT NULL DEFAULT 0,
                audit_count INTEGER NOT NULL DEFAULT 0,
                override_count INTEGER NOT NULL DEFAULT 0,
                draft_count INTEGER NOT NULL DEFAULT 0,
                total_rows INTEGER NOT NULL DEFAULT 0,
                duration_ms INTEGER NOT NULL DEFAULT 0,
                message TEXT NOT NULL DEFAULT '',
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
            );
            "#,
        )
        .await
        .context("Failed to ensure Neon schema")?;
    Ok(())
}

pub async fn get_last_success_hash(client: &Client) -> Result<Option<String>> {
    let row = client
        .query_opt(
            "SELECT source_hash FROM ik_sync_logs WHERE status = 'success' ORDER BY id DESC LIMIT 1",
            &[],
        )
        .await?;
    Ok(row.map(|r| r.get::<_, String>(0)))
}

pub async fn insert_sync_log(
    client: &Client,
    spreadsheet_id: &str,
    triggered_by: &str,
    source_hash: &str,
    status: &str,
    kelompok_count: i32,
    master_count: i32,
    audit_count: i32,
    override_count: i32,
    draft_count: i32,
    duration_ms: i64,
    message: &str,
) -> Result<()> {
    let total_rows = kelompok_count + master_count + audit_count + override_count + draft_count;
    client
        .execute(
            r#"
            INSERT INTO ik_sync_logs
                (spreadsheet_id, triggered_by, source_hash, status, kelompok_count, master_count,
                 audit_count, override_count, draft_count, total_rows, duration_ms, message, created_at, updated_at)
            VALUES ($1,$2,$3,$4,$5,$6,$7,$8,$9,$10,$11,$12,NOW(),NOW())
            "#,
            &[
                &spreadsheet_id,
                &triggered_by,
                &source_hash,
                &status,
                &kelompok_count,
                &master_count,
                &audit_count,
                &override_count,
                &draft_count,
                &total_rows,
                &(duration_ms as i32),
                &message,
            ],
        )
        .await?;
    Ok(())
}

pub async fn persist_workbook(client: &mut Client, wb: &ParsedWorkbook) -> Result<()> {
    let tx = client.transaction().await?;

    tx.execute("DELETE FROM ik_kelompok_units", &[]).await?;
    tx.execute("DELETE FROM ik_master_documents", &[]).await?;
    tx.execute("DELETE FROM ik_audit_records", &[]).await?;
    tx.execute("DELETE FROM ik_monthly_overrides", &[]).await?;
    tx.execute("DELETE FROM ik_audit_drafts", &[]).await?;

    insert_kelompok_batch(&tx, &wb.kelompok_units).await?;
    insert_master_batch(&tx, &wb.master_documents).await?;
    insert_audit_batch(&tx, &wb.audit_records).await?;
    insert_override_batch(&tx, &wb.monthly_overrides).await?;
    insert_draft_batch(&tx, &wb.audit_drafts).await?;

    // Re-insert manually added web findings so Google Sheets sync never removes them
    tx.execute(
        r#"
        INSERT INTO ik_audit_records
            (row_index, audit_id, tanggal_audit_raw, audit_month, area, mesin, unit_dashboard,
             kelompok, jenis_dokumen, kategori_utama, no_dokumen, nama_dokumen, rev_dok,
             tanggal_dok, pic, lokasi_dokumen, status, temuan, evidence_url, evidence_file_id,
             keterangan, auditor, kode, direvisi, urutan_cek, waktu_cek, created_at, updated_at)
        SELECT
            -m.id::integer, m.audit_id, m.tanggal_audit_raw, m.audit_month, m.area, m.mesin, m.unit_dashboard,
            m.kelompok, m.jenis_dokumen, m.kategori_utama, m.no_dokumen, m.nama_dokumen, m.rev_dok,
            m.tanggal_dok, m.pic, m.lokasi_dokumen, m.status, m.temuan, m.evidence_url, m.evidence_file_id,
            m.keterangan, m.auditor, '', m.direvisi, '', m.tanggal_audit_raw, m.created_at, m.updated_at
        FROM ik_manual_audits AS m
        "#,
        &[],
    )
    .await?;

    // Re-apply persistent manual web edits so Google Sheets sync never overwrites them
    tx.execute(
        r#"
        UPDATE ik_audit_records AS r
        SET status = e.status,
            temuan = e.temuan,
            keterangan = e.keterangan,
            lokasi_dokumen = e.lokasi_dokumen,
            pic = e.pic,
            rev_dok = e.rev_dok,
            auditor = e.auditor,
            evidence_url = e.evidence_url,
            evidence_file_id = e.evidence_file_id,
            direvisi = e.direvisi,
            updated_at = e.updated_at
        FROM ik_audit_edits AS e
        WHERE r.audit_id = e.audit_id
          AND r.row_index = e.row_index
        "#,
        &[],
    )
    .await?;

    tx.commit().await?;
    Ok(())
}

async fn insert_kelompok_batch(tx: &Transaction<'_>, rows: &[KelompokUnit]) -> Result<()> {
    if rows.is_empty() {
        return Ok(());
    }
    for chunk in rows.chunks(100) {
        let mut sql = String::from(
            "INSERT INTO ik_kelompok_units (kelompok, unit_dashboard, mesin_master, is_tubing, sort_order, created_at, updated_at) VALUES ",
        );
        let mut params: Vec<&(dyn ToSql + Sync)> = Vec::with_capacity(chunk.len() * 5);
        let mut idx = 1usize;
        for (i, r) in chunk.iter().enumerate() {
            if i > 0 {
                sql.push(',');
            }
            sql.push_str(&format!(
                "(${},${},${},${},${},NOW(),NOW())",
                idx,
                idx + 1,
                idx + 2,
                idx + 3,
                idx + 4
            ));
            params.push(&r.kelompok);
            params.push(&r.unit_dashboard);
            params.push(&r.mesin_master);
            params.push(&r.is_tubing);
            params.push(&r.sort_order);
            idx += 5;
        }
        tx.execute(sql.as_str(), &params).await?;
    }
    Ok(())
}

async fn insert_master_batch(tx: &Transaction<'_>, rows: &[MasterDocument]) -> Result<()> {
    if rows.is_empty() {
        return Ok(());
    }
    for chunk in rows.chunks(150) {
        let mut sql = String::from(
            "INSERT INTO ik_master_documents (row_index, area, mesin, unit_dashboard, kelompok, jenis_dokumen, kategori_utama, no_dokumen, nama_dokumen, rev, tanggal_dok, pic, lokasi_dok, kategori, keterangan, created_at, updated_at) VALUES ",
        );
        let mut params: Vec<&(dyn ToSql + Sync)> = Vec::with_capacity(chunk.len() * 15);
        let mut idx = 1usize;
        for (i, r) in chunk.iter().enumerate() {
            if i > 0 {
                sql.push(',');
            }
            sql.push_str(&format!(
                "(${},${},${},${},${},${},${},${},${},${},${},${},${},${},${},NOW(),NOW())",
                idx,
                idx + 1,
                idx + 2,
                idx + 3,
                idx + 4,
                idx + 5,
                idx + 6,
                idx + 7,
                idx + 8,
                idx + 9,
                idx + 10,
                idx + 11,
                idx + 12,
                idx + 13,
                idx + 14
            ));
            params.push(&r.row_index);
            params.push(&r.area);
            params.push(&r.mesin);
            params.push(&r.unit_dashboard);
            params.push(&r.kelompok);
            params.push(&r.jenis_dokumen);
            params.push(&r.kategori_utama);
            params.push(&r.no_dokumen);
            params.push(&r.nama_dokumen);
            params.push(&r.rev);
            params.push(&r.tanggal_dok);
            params.push(&r.pic);
            params.push(&r.lokasi_dok);
            params.push(&r.kategori);
            params.push(&r.keterangan);
            idx += 15;
        }
        tx.execute(sql.as_str(), &params).await?;
    }
    Ok(())
}

async fn insert_audit_batch(tx: &Transaction<'_>, rows: &[AuditRecord]) -> Result<()> {
    if rows.is_empty() {
        return Ok(());
    }
    for chunk in rows.chunks(120) {
        let mut sql = String::from(
            "INSERT INTO ik_audit_records (row_index, audit_id, tanggal_audit_raw, audit_month, area, mesin, unit_dashboard, kelompok, jenis_dokumen, kategori_utama, no_dokumen, nama_dokumen, rev_dok, tanggal_dok, pic, lokasi_dokumen, status, temuan, evidence_url, evidence_file_id, keterangan, auditor, kode, direvisi, urutan_cek, waktu_cek, created_at, updated_at) VALUES ",
        );
        let mut params: Vec<&(dyn ToSql + Sync)> = Vec::with_capacity(chunk.len() * 26);
        let mut idx = 1usize;
        for (i, r) in chunk.iter().enumerate() {
            if i > 0 {
                sql.push(',');
            }
            sql.push_str(&format!(
                "(${},${},${},${},${},${},${},${},${},${},${},${},${},${},${},${},${},${},${},${},${},${},${},${},${},${},NOW(),NOW())",
                idx,
                idx + 1,
                idx + 2,
                idx + 3,
                idx + 4,
                idx + 5,
                idx + 6,
                idx + 7,
                idx + 8,
                idx + 9,
                idx + 10,
                idx + 11,
                idx + 12,
                idx + 13,
                idx + 14,
                idx + 15,
                idx + 16,
                idx + 17,
                idx + 18,
                idx + 19,
                idx + 20,
                idx + 21,
                idx + 22,
                idx + 23,
                idx + 24,
                idx + 25
            ));
            params.push(&r.row_index);
            params.push(&r.audit_id);
            params.push(&r.tanggal_audit_raw);
            params.push(&r.audit_month);
            params.push(&r.area);
            params.push(&r.mesin);
            params.push(&r.unit_dashboard);
            params.push(&r.kelompok);
            params.push(&r.jenis_dokumen);
            params.push(&r.kategori_utama);
            params.push(&r.no_dokumen);
            params.push(&r.nama_dokumen);
            params.push(&r.rev_dok);
            params.push(&r.tanggal_dok);
            params.push(&r.pic);
            params.push(&r.lokasi_dokumen);
            params.push(&r.status);
            params.push(&r.temuan);
            params.push(&r.evidence_url);
            params.push(&r.evidence_file_id);
            params.push(&r.keterangan);
            params.push(&r.auditor);
            params.push(&r.kode);
            params.push(&r.direvisi);
            params.push(&r.urutan_cek);
            params.push(&r.waktu_cek);
            idx += 26;
        }
        tx.execute(sql.as_str(), &params).await?;
    }
    Ok(())
}

async fn insert_override_batch(tx: &Transaction<'_>, rows: &[MonthlyOverride]) -> Result<()> {
    if rows.is_empty() {
        return Ok(());
    }
    for chunk in rows.chunks(150) {
        let mut sql = String::from(
            "INSERT INTO ik_monthly_overrides (bulan, kategori, kelompok, unit, diaudit, sesuai_v, created_at, updated_at) VALUES ",
        );
        let mut params: Vec<&(dyn ToSql + Sync)> = Vec::with_capacity(chunk.len() * 6);
        let mut idx = 1usize;
        for (i, r) in chunk.iter().enumerate() {
            if i > 0 {
                sql.push(',');
            }
            sql.push_str(&format!(
                "(${},${},${},${},${},${},NOW(),NOW())",
                idx,
                idx + 1,
                idx + 2,
                idx + 3,
                idx + 4,
                idx + 5
            ));
            params.push(&r.bulan);
            params.push(&r.kategori);
            params.push(&r.kelompok);
            params.push(&r.unit);
            params.push(&r.diaudit);
            params.push(&r.sesuai_v);
            idx += 6;
        }
        tx.execute(sql.as_str(), &params).await?;
    }
    Ok(())
}

async fn insert_draft_batch(tx: &Transaction<'_>, rows: &[AuditDraft]) -> Result<()> {
    if rows.is_empty() {
        return Ok(());
    }
    for chunk in rows.chunks(50) {
        let mut sql = String::from(
            "INSERT INTO ik_audit_drafts (draft_key, area, mesin, unit_dashboard, kelompok, audit_id, updated_at_text, auditor, total_items, count_v, count_o, count_x, items_json, created_at, updated_at) VALUES ",
        );
        let mut params: Vec<&(dyn ToSql + Sync)> = Vec::with_capacity(chunk.len() * 13);
        let mut idx = 1usize;
        for (i, r) in chunk.iter().enumerate() {
            if i > 0 {
                sql.push(',');
            }
            sql.push_str(&format!(
                "(${},${},${},${},${},${},${},${},${},${},${},${},${},NOW(),NOW())",
                idx,
                idx + 1,
                idx + 2,
                idx + 3,
                idx + 4,
                idx + 5,
                idx + 6,
                idx + 7,
                idx + 8,
                idx + 9,
                idx + 10,
                idx + 11,
                idx + 12
            ));
            params.push(&r.draft_key);
            params.push(&r.area);
            params.push(&r.mesin);
            params.push(&r.unit_dashboard);
            params.push(&r.kelompok);
            params.push(&r.audit_id);
            params.push(&r.updated_at_text);
            params.push(&r.auditor);
            params.push(&r.total_items);
            params.push(&r.count_v);
            params.push(&r.count_o);
            params.push(&r.count_x);
            params.push(&r.items_json);
            idx += 13;
        }
        tx.execute(sql.as_str(), &params).await?;
    }
    Ok(())
}
