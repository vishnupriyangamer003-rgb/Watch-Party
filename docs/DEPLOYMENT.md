# Watch Party – Free Production Deployment Guide

## Target Stack (₹0/month within free-tier limits)
- **API Hosting**: Render Free Web Service (Docker, `backend/Dockerfile`)
- **Database**: Supabase PostgreSQL (`DB_CONNECTION=pgsql`, `DB_SSLMODE=require`)
- **Video Storage**: Cloudflare R2 (S3-compatible private bucket with signed URLs)
- **Push Notifications**: Firebase Cloud Messaging (HTTP v1)
- **Frontend**: Flutter Android APK (and optional Cloudflare Pages for Flutter Web)

## Free-Tier Limitations
- **Render Free Web Service** sleeps after ~15 minutes of inactivity (cold start ~30–60s) and has an ephemeral filesystem — **never store uploaded videos on Render local disk**.
- **Scheduled Streams** rely on `php artisan watchparty:process-scheduled-streams` (`routes/console.php`). Because a sleeping Render free instance cannot run cron jobs while asleep, use an external cron ping (e.g. cron-job.org hitting a protected wake/scheduler trigger) or an always-on worker if exact-minute scheduled start is required.
- **Supabase Free Tier** pauses after 7 days of inactivity and has a 500 MB database limit (metadata only — video bytes stay in R2).
