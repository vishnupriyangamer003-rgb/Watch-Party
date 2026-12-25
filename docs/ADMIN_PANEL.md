# Super Admin Panel Guide

Super Admin endpoints are under `/api/admin/super/*` (protected by `auth:sanctum`, `EnsureActiveUser`, `EnsureAdmin`, `EnsureSuperAdmin`):
- **Dashboard**: `GET /api/admin/super/dashboard`
- **System Settings & History**: `GET/PATCH /api/admin/super/settings`, `GET /api/admin/super/settings/history`, `POST /api/admin/super/settings/history/{history}/restore`
- **Feature Flags**: `GET /api/admin/super/features`, `PATCH /api/admin/super/features/{key}` (enforced server-side)
- **Environment Mode (`APP_MODE`)**: `GET/PATCH /api/admin/super/environment-mode` (`local_testing`, `live_production` requires `confirmed: true`, `maintenance`) — strictly separate from Laravel's `APP_ENV`.
- **Storage Health & Migrations**: `GET /api/admin/super/storage/health`, `POST /api/admin/super/storage/{provider}/test`, `POST /api/admin/super/storage/migrations/preview`, `POST /api/admin/super/storage/migrations/execute`
- **Queues & Health**: `GET /api/admin/super/queues`, `POST /api/admin/super/queues/retry`, `GET /api/admin/super/health`
