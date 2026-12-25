<?php

return [
    'spreadsheet_id' => env('GOOGLE_SHEETS_ID', '1ihYEZPTCdQ3zUSFUL3H-auzAVdGHo-d_FLsYwhpSM4w'),
    'spreadsheet_url' => env(
        'GOOGLE_SHEETS_URL',
        'https://docs.google.com/spreadsheets/d/'.env('GOOGLE_SHEETS_ID', '1ihYEZPTCdQ3zUSFUL3H-auzAVdGHo-d_FLsYwhpSM4w').'/edit'
    ),
    'rust_sync_url' => env('RUST_SYNC_URL', ''),
    'sync_secret_token' => env('SYNC_SECRET_TOKEN', env('CRON_SECRET', '')),
    'blob_token' => env('BLOB_READ_WRITE_TOKEN', ''),
    'ik_drive_folder_id' => env('IK_DRIVE_FOLDER_ID', '16Uudl6SUY2v_p8WOCOLH3EUe8ZOtiioR'),
    'ik_drive_folder_url' => 'https://drive.google.com/drive/folders/'.env('IK_DRIVE_FOLDER_ID', '16Uudl6SUY2v_p8WOCOLH3EUe8ZOtiioR'),
    'neon_quota_mb' => (int) env('NEON_STORAGE_QUOTA_MB', 1024),
];
