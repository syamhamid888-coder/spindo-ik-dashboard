import { handleSchedule } from '@vercel/schedules';

export const POST = handleSchedule(async (metadata) => {
  const host = process.env.RUST_SYNC_URL
    || (process.env.VERCEL_PROJECT_PRODUCTION_URL
      ? `https://${process.env.VERCEL_PROJECT_PRODUCTION_URL}/api/sync`
      : '');
  const token = process.env.SYNC_SECRET_TOKEN || process.env.CRON_SECRET || '';

  if (!host || !token) {
    console.error('[scheduled-sync] Missing RUST_SYNC_URL/VERCEL_PROJECT_PRODUCTION_URL or SYNC_SECRET_TOKEN');
    return;
  }

  const sep = host.includes('?') ? '&' : '?';
  const url = `${host}${sep}source=cron`;
  console.log(`[scheduled-sync] ${metadata.name} (${metadata.executionId}) -> ${url}`);

  const res = await fetch(url, {
    method: 'POST',
    headers: {
      Authorization: `Bearer ${token}`,
      'Content-Type': 'application/json',
    },
  });

  const text = await res.text();
  if (!res.ok) {
    throw new Error(`Rust sync returned HTTP ${res.status}: ${text}`);
  }
  console.log('[scheduled-sync] OK:', text);
});
