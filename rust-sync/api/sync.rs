use serde_json::json;
use std::env;
use vercel_runtime::{run, service_fn, Error, Request, Response, ResponseBody};

const DEFAULT_SPREADSHEET_ID: &str = "1ihYEZPTCdQ3zUSFUL3H-auzAVdGHo-d_FLsYwhpSM4w";

#[tokio::main]
async fn main() -> Result<(), Error> {
    let service = service_fn(handler);
    run(service).await
}

async fn handler(req: Request) -> Result<Response<ResponseBody>, Error> {
    let query = req.uri().query().unwrap_or("");
    if req.method() == "GET" && query.contains("ping=1") {
        return json_response(
            200,
            json!({
                "ok": true,
                "service": "spindo-ik-rust-sync",
                "spreadsheet_id": env::var("GOOGLE_SHEETS_ID").unwrap_or_else(|_| DEFAULT_SPREADSHEET_ID.to_string())
            }),
        );
    }

    let expected = env::var("SYNC_SECRET_TOKEN")
        .or_else(|_| env::var("CRON_SECRET"))
        .unwrap_or_default();
    let auth_header = req
        .headers()
        .get("authorization")
        .and_then(|v| v.to_str().ok())
        .unwrap_or("");

    if expected.is_empty() || auth_header != format!("Bearer {expected}") {
        return json_response(
            401,
            json!({ "status": "error", "message": "Unauthorized" }),
        );
    }

    let database_url = match env::var("DATABASE_URL") {
        Ok(v) if !v.is_empty() => v,
        _ => {
            return json_response(
                500,
                json!({ "status": "error", "message": "DATABASE_URL not configured" }),
            );
        }
    };

    let spreadsheet_id = env::var("GOOGLE_SHEETS_ID")
        .ok()
        .filter(|s| !s.trim().is_empty())
        .unwrap_or_else(|| DEFAULT_SPREADSHEET_ID.to_string());

    let force = query.contains("force=1") || query.contains("force=true");
    let triggered_by = if query.contains("source=cron") {
        "cron"
    } else {
        "manual"
    };

    match spindo_ik_core::run_sync(&database_url, &spreadsheet_id, force, triggered_by).await {
        Ok(resp) => json_response(200, serde_json::to_value(resp)?),
        Err(e) => json_response(
            500,
            json!({ "status": "error", "message": format!("{e:#}") }),
        ),
    }
}

fn json_response(status: u16, body: serde_json::Value) -> Result<Response<ResponseBody>, Error> {
    Ok(Response::builder()
        .status(status)
        .header("content-type", "application/json")
        .body(ResponseBody::from(body.to_string()))?)
}
