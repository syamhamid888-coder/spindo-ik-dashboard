# SPINDO Dashboard IK & Audit Tubing

Dashboard monitoring kepatuhan **Instruksi Kerja (IK)**, **Dokumen Kerja**, dan **Daily Check Sheet** untuk area Tubing & Plant **PT Steel Pipe Industry of Indonesia Tbk (SPINDO)**, dibangun dengan **Laravel 13 (FrankenPHP Container)** + **Rust Sync Engine (`vercel_runtime`)** + **Neon Postgres** di **Vercel**, tersinkronisasi penuh dengan Google Sheets.

## Arsitektur
- **Web Dashboard (Root — Vercel Container Runtime)**: Laravel 13 + Tailwind CSS v4 + Alpine.js + Chart.js (tema logo SPINDO `#ED1B24` & `#111111`).
- **Rust Sync Engine (`rust-sync/` — Vercel Native Rust Runtime)**: Tarik 5 sheet live (`Kelompok`, `Master`, `Audit`, `Override`, `Draft`), normalisasi data & tanggal, cek SHA-256 hash, dan batch-upsert ke Neon Postgres + auto-sync terjadwal via **Vercel Schedules**.
- **Database**: Neon Postgres (Vercel Marketplace). Foto bukti temuan tetap tersimpan di Google Drive (hanya URL/File ID disimpan di Neon) agar penggunaan storage sangat kecil (< 1% kuota).

## Fitur Utama
- **Overview Dashboard**: KPI Compliance Rate %, Dokumen Kerja vs Daily Check, bar chart kepatuhan per mesin (Mill 501–509, Slitter 501–502, Varnish, Repro, Workshop, Quality), tren bulanan, distribusi status (`V`/`O`/`X`), dan daftar temuan terbaru.
- **Per Mesin**: Breakdown compliance per kelompok & unit dengan drill-down langsung ke temuan dan master dokumen.
- **Audit & Temuan**: Pencarian, sorting, filter multi-dimensi, dan modal pratinjau langsung foto evidence Google Drive.
- **Master Dokumen**: Katalog lengkap dokumen IK/Lampiran/Form/Daily Check + Export CSV.
- **Draft Aktif**: Pantau audit yang sedang berjalan beserta item-by-item checklist.
- **Sync & Kapasitas Neon**: Tombol sinkronisasi manual (Smart Hash / Force Full Sync), monitoring kapasitas MB Neon Postgres secara real-time, dan log sinkronisasi.
