use anyhow::Result;
use std::env;

const DEFAULT_SPREADSHEET_ID: &str = "1ihYEZPTCdQ3zUSFUL3H-auzAVdGHo-d_FLsYwhpSM4w";

#[tokio::main]
async fn main() -> Result<()> {
    let _ = dotenvy::dotenv();
    let args: Vec<String> = env::args().collect();
    let dry_run = args.iter().any(|a| a == "--dry-run");
    let force = args.iter().any(|a| a == "--force");
    let spreadsheet_id = env::var("GOOGLE_SHEETS_ID")
        .ok()
        .filter(|s| !s.trim().is_empty())
        .unwrap_or_else(|| DEFAULT_SPREADSHEET_ID.to_string());

    if dry_run {
        let wb = spindo_ik_core::sheets::fetch_and_parse_workbook(&spreadsheet_id).await?;
        println!(
            "{}",
            serde_json::to_string_pretty(&serde_json::json!({
                "mode": "dry-run",
                "spreadsheet_id": spreadsheet_id,
                "source_hash": wb.source_hash,
                "kelompok_count": wb.kelompok_units.len(),
                "master_count": wb.master_documents.len(),
                "audit_count": wb.audit_records.len(),
                "override_count": wb.monthly_overrides.len(),
                "draft_count": wb.audit_drafts.len(),
            }))?
        );
        return Ok(());
    }

    let database_url = env::var("DATABASE_URL")
        .expect("DATABASE_URL environment variable must be set (or pass --dry-run)");
    let resp = spindo_ik_core::run_sync(&database_url, &spreadsheet_id, force, "cli").await?;
    println!("{}", serde_json::to_string_pretty(&resp)?);
    Ok(())
}
