# Development Plan — Watch Party (approved Flutter + TeraBox replan)

Ordered phases with deliverables and gates. **A phase is complete only when its tests pass and README/docs are updated.** No feature is claimed working without being tested. Task tracking lives in `docs/status.md` (Completed / Pending / Failed).

---

## Ground Rules (mandatory)

1. Inspect the existing project before modifying anything.
2. Show architecture and get approval before coding (✅ done — Flutter replan approved).
3. ~~`.bak` backups~~ — **dropped by owner decision**; inspect before editing, never delete code without permission.
4. Never remove existing comments or delete existing functionality without permission.
5. No paid dependencies or paid services without approval.
6. No invented/claimed-untested features; no fabricated API responses.
7. Modular, beginner-readable code; meaningful error handling and logging.
8. Update README when code/setup changes; give exact Windows + Ubuntu commands.
9. Explain env vars without revealing secrets; never hardcode credentials.
10. No unrelated extra work without asking; keep the completed/pending/failed list current (`docs/status.md`).
11. Ask before destructive database or cloud-storage changes.
12. **Storage rule:** official TeraBox API only. Unofficial endpoints/scraper/cookie-auth/share-links = forbidden. API unavailable → stop and report.
13. **Phase-wise Git commits:** before starting the next phase, stage and commit the current phase's files in a dedicated phase-wise commit (after tests pass and `docs/status.md` is updated).

---

## Phase 1 — Repair base + environment 🔄 IN PROGRESS
- [x] Delete unwanted: 11 `.bak` files, `processing/`, redundant `accounts/.gitkeep`, `*.bak` gitignore rule
- [x] Trim deps: google-* packages out, `firebase-admin` deferred, PyMySQL (no build tools), Django 5.2 pin
- [x] `.env.example`: GOOGLE_* vars → provisional `TERABOX_*` placeholders, `STORAGE_BACKEND=terabox`
- [x] Docs repaired to TeraBox + Flutter plan (er-diagram 17 tables, architecture, storage-providers, …)
- [ ] Remaining docs: hosting-costs, security, deployment-ubuntu, design-system, README, status
- [ ] One UAC run: `scripts/elevated-setup.ps1` → MySQL service + Memurai + `.env`
- [ ] `.venv` → `pip install -r requirements.txt` → `manage.py check` clean
- [ ] Health endpoints tested (`/health/` = DB+Redis, `/health/live/`)
- [ ] First migration (accounts.User + profiles) applied to MySQL
- [ ] Baseline pytest green (`tests/test_health.py`)
- [ ] Flutter SDK + Android toolchain installed, `flutter doctor` OK for android
- [ ] `flutter create frontend/` skeleton (route placeholders, glassmorphism theme starter)
**Gate:** `manage.py check` + health endpoints + baseline tests + `flutter doctor` before Phase 2.

## Phase 2 — TeraBox official API gate (STOP point)
- Owner supplies **official** TeraBox Open Platform documentation/credentials.
- Verify all 10 requirements in `docs/storage-providers.md` §3 (credentials, OAuth, resumable upload, listing, private download, streaming+Range, deletion, quotas, permitted use).
- Record the honest result in `docs/status.md`.
- **Any failure → stop TeraBox integration, report to owner, discuss options BEFORE any storage code.** No substitute provider without approval.

## Phase 3 — Accounts (API + Flutter screens)
- DRF endpoints: open registration (username + email + password), token login/logout, password reset, profile get/update, avatar upload (private), online/offline.
- `rest_framework.authtoken` added; email verification OFF by default (env toggle).
- Flutter: landing, register, login, dashboard shell, profile, settings screens.
- **Tests:** auth flow, duplicate email/username, reset flow, profile update, avatar validation (pytest) + widget tests for the screens (`flutter test`).

## Phase 4 — Friends, rooms, invitations (API + Flutter)
- Friend requests/accept/reject/cancel/remove/block · user search · rooms (any user; creator = owner: invite, kick/ban, moderators, close/delete) · room codes · optional room password · `RoomInvitation` (in `rooms/`) · capacity from env.
- Flutter: friends page, notifications list, create-room, invitations, room members/permissions screens.
- **Tests:** duplicate-request prevention, unique membership, invite expiry, permission matrix (owner vs member vs banned).

## Phase 5 — Storage abstraction + upload (only after Phase 2 passes)
- `storage/{base,terabox,storage_factory,exceptions}.py` per `docs/storage-providers.md`.
- Models: `Video`, `VideoUpload`, `StorageFile` (+ migrations) per `docs/er-diagram.md`.
- Resumable upload API (room-admin permission, size/extension/MIME validation, quota gate, FFprobe pre-check) + Flutter upload screen with progress.
- **Tests:** mocked TeraBox client (never real API in unit tests), state machine transitions, quota errors, permission checks.

## Phase 6 — Compression pipeline
- Celery `compress` queue (concurrency 1, duplicate-job guard) · download to `private_media` temp · FFmpeg (`H.264/AAC/≤720p/CRF 24/medium/faststart`, no upscale) · FFprobe verify · upload to `WatchParty/processed/` · verify · set `processed_file_id` · delete original only if `KEEP_ORIGINALS=False` · temp cleanup.
- **10 GB Video History Cap:** retain up to `VIDEO_HISTORY_CAP_BYTES` (~10 GB) of room/completed video history; after compression or stream/room completion, automatically prune the oldest unwanted videos (never deleting a video currently active in an active room) via verified provider deletion.
- Failure → `processing_status=failed` + reason, **original kept**, admin retry.
- Flutter: processing-status screen (progress + errors).
- **Tests:** generated sample media (`testsrc`/`lavfi`), failure keeps original, retry behavior, single-job concurrency.

## Phase 7 — Synchronized playback (WebSocket)
- `wss://ws/rooms/<code>/` (token auth + origin + membership), server-authoritative state with `version`, intent-only commands, heartbeat/drift correction, reconnect + late-join snapshot, video-change + membership-change sync.
- Flutter watch-room screen: video player + controls + participant list; YouTube videos via official IFrame API in a webview.
- **Tests:** version monotonicity, position math, reconnect restore, unauthorized-connect rejection, no feedback loop.

## Phase 8 — Private playback (STOP point if Range fails)
- Authorized streaming endpoint (Token + membership checked **every request**), chunked proxy, HTTP Range/206/Content-Range/Accept-Ranges.
- Seek tests (start/middle/end), multi-viewer test, TeraBox throttling/error handling with backoff, **measured** bandwidth + server-resource report.
- **Gate:** if reliable Range streaming cannot be demonstrated → report the limitation, do NOT switch to public links (§5).
- **Tests:** auth/membership 403s, Range header behavior, expiry/revocation handling, mocked provider errors.

## Phase 9 — Chat, notifications, FCM
- Real-time room chat (right-side panel of the watch screen), validation, timestamps, soft delete, emoji reactions, rate limiting.
- In-app notifications (friend requests, invitations, room events, video ready, deletion failed) — payloads never contain video URLs or credentials.
- FCM push behind `FCM_ENABLED` (`firebase_messaging` in Flutter, `firebase-admin` added to requirements then) + `fcm_tokens` JSON on profiles.
- **Tests:** message validation, reaction uniqueness, membership authorization, payload content rules.

## Phase 10 — Deletion (video / room / account)
- Permission → `DeletionJob` → collect `storage_files` ids → official API delete → verify → update MySQL → retry with backoff → accurate status; failed-deletion dashboard + retry button; orphan-reconciliation beat task; audit records; ownership preservation (never delete another user's files).
- Flutter delete UIs show **"deletion pending" until verified** — never a premature success message.
- **Tests:** permission checks, partial-failure retries, missing-object = success, ownership preservation, no premature "deleted" status.

## Phase 11 — Admin dashboard, testing, deployment
- Flutter admin dashboard (storage status, pending/failed jobs, retries, user/room oversight).
- Full suites green: `pytest` + `flutter test` (registration, login, friends, room permissions, upload, storage provider, compression, playback auth, Range, WebSockets, chat, deletion, retries, quota errors).
- Security checks: CSRF, IDOR, rate limits, WS auth, upload validation, path traversal · `pip-audit`.
- Signed release APK build (keystore never committed) · Ubuntu deployment guide (Nginx, systemd, HTTPS, MySQL/Redis hardening, Flutter web build reserved) · backup & recovery (mysqldump + temp-dir policy + TeraBox data ownership notes) · README final.
- **Gate:** green suite + every master-prompt feature manually verified and listed in `docs/status.md`.

## Phase 12 — Multi-Cloud Admin Switch (TeraBox + Google Drive)
- Admin-only storage provider settings (`storage_provider_settings` table): independent enable/disable switches for **TeraBox** and **Google Drive**, plus primary provider selection and encrypted OAuth credential storage (`Crypt::encryptString`).
- Modular `StorageProviderInterface` with `TeraBoxStorage`, `GoogleDriveStorage`, and `StorageFactory` resolving enabled providers from DB.
- Admin API endpoints (`GET/PATCH /api/admin/storage-providers`) with audit logging + Flutter `AdminScreen` two-switch UI.
- **Tests:** admin-only access, toggling both switches, primary selection, credential redaction, `StorageFactory` resolution, and Flutter switch widget tests.

---

## Testing Strategy

- **Backend:** pytest + pytest-django + factory-boy → `tests/` (`test_health.py`, `test_auth.py`, `test_friends.py`, `test_rooms.py`, `test_sync.py`, `test_chat.py`, `test_storage.py`, `test_upload.py`, `test_playback.py`, `test_deletion.py`).
- **App:** `flutter test` (unit + widget) per feature phase; on-device smoke test once Phase 7 lands (owner's phone or emulator — confirmed after `flutter doctor`).
- TeraBox API calls are **mocked** in unit tests; real API calls happen only in the manual Phase 2/8 verification steps (documented, results recorded honestly).
- FFmpeg tests generate tiny sample media via `testsrc`/`lavfi`.
- **Never delete real cloud files during automated tests.**

## Definition of Done (every phase)

- [ ] Feature implemented per plan
- [ ] Migrations written and applied
- [ ] Tests written and passing (or manual verification documented)
- [ ] Errors handled meaningfully; no silent failures
- [ ] README + `docs/status.md` updated
- [ ] Phase files committed in a dedicated phase-wise git commit before starting the next phase
- [ ] All file changes reported to the owner
