pub mod db;
pub mod models;
pub mod sheets;

use anyhow::Result;
use std::time::Instant;

use crate::models::SyncResponse;

pub async fn run_sync(
    database_url: &str,
    spreadsheet_id: &str,
    force: bool,
    triggered_by: &str,
) -> Result<SyncResponse> {
    let started = Instant::now();

    let wb = sheets::fetch_and_parse_workbook(spreadsheet_id).await?;
    let mut client = db::connect_postgres(database_url).await?;
    db::ensure_schema(&client).await?;

    let kelompok_count = wb.kelompok_units.len() as i32;
    let master_count = wb.master_documents.len() as i32;
    let audit_count = wb.audit_records.len() as i32;
    let override_count = wb.monthly_overrides.len() as i32;
    let draft_count = wb.audit_drafts.len() as i32;
    let total_rows = kelompok_count + master_count + audit_count + override_count + draft_count;

    if !force {
        if let Some(prev_hash) = db::get_last_success_hash(&client).await? {
            if prev_hash == wb.source_hash {
                let duration_ms = started.elapsed().as_millis() as i64;
                let msg = "Data Google Sheets tidak berubah (hash sama), sinkronisasi dilewati.";
                db::insert_sync_log(
                    &client,
                    spreadsheet_id,
                    triggered_by,
                    &wb.source_hash,
                    "skipped",
                    kelompok_count,
                    master_count,
                    audit_count,
                    override_count,
                    draft_count,
                    duration_ms,
                    msg,
                )
                .await?;
                return Ok(SyncResponse {
                    status: "skipped".to_string(),
                    message: msg.to_string(),
                    spreadsheet_id: spreadsheet_id.to_string(),
                    source_hash: wb.source_hash,
                    skipped: true,
                    kelompok_count,
                    master_count,
                    audit_count,
                    override_count,
                    draft_count,
                    total_rows,
                    duration_ms,
                });
            }
        }
    }

    match db::persist_workbook(&mut client, &wb).await {
        Ok(()) => {
            let duration_ms = started.elapsed().as_millis() as i64;
            let msg = format!(
                "Sinkronisasi selesai: {} kelompok, {} master, {} audit, {} override, {} draft ({} total baris) dalam {} ms.",
                kelompok_count, master_count, audit_count, override_count, draft_count, total_rows, duration_ms
            );
            db::insert_sync_log(
                &client,
                spreadsheet_id,
                triggered_by,
                &wb.source_hash,
                "success",
                kelompok_count,
                master_count,
                audit_count,
                override_count,
                draft_count,
                duration_ms,
                &msg,
            )
            .await?;
            Ok(SyncResponse {
                status: "success".to_string(),
                message: msg,
                spreadsheet_id: spreadsheet_id.to_string(),
                source_hash: wb.source_hash,
                skipped: false,
                kelompok_count,
                master_count,
                audit_count,
                override_count,
                draft_count,
                total_rows,
                duration_ms,
            })
        }
        Err(e) => {
            let duration_ms = started.elapsed().as_millis() as i64;
            let _ = db::insert_sync_log(
                &client,
                spreadsheet_id,
                triggered_by,
                &wb.source_hash,
                "error",
                0,
                0,
                0,
                0,
                0,
                duration_ms,
                &format!("{e:#}"),
            )
            .await;
            Err(e)
        }
    }
}
