# Render Free Web Service Setup

1. Connect your GitHub repository in Render → **New → Web Service**.
2. Settings:
   - **Language**: `Docker`
   - **Branch**: `main`
   - **Root Directory**: `backend`
   - **Health Check Path**: `/health/live`
   - **Instance Type**: `Free`
3. Add all required environment variables (see `docs/ENVIRONMENT_VARIABLES.md`).
4. Deploy. `backend/docker/start.sh` automatically binds Apache to `$PORT` and runs `php artisan migrate --force`.
