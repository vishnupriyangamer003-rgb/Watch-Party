# Architecture Document — Watch Party

## 1. Overview

A single-server Django **API** + **Flutter (Android APK)** application for a small private group of friends: real-time synchronized video watching, live chat, and private video storage on **TeraBox (1 TB personal, official API only)**. Registration is open; **any user can create a room and has full control of it**. Day-to-day operations run from the Flutter admin dashboard.

```
                         ┌──────────────────────────────────────────────────┐
   Flutter Android app   │           Server (local dev first / free host)  │
   (glassmorphism UI,    │                                                  │
    all screens)   ──────┤   Nginx ── TLS, /ws/ upgrade, static (Flutter web│
    HTTPS + Token auth   │      │        later)                             │
                         │      ▼                                           │
                         │   Daphne (ASGI)                                  │
                         │      │                                           │
                         │      ├── HTTP ──► Django + DRF (REST API)        │
                         │      │                │                         │
                         │      └── WS ───► Channels consumers              │
                         │                     (sync + chat)               │
                         │                        │                         │
                         │        ┌───────────────┼──────────────┐          │
                         │        ▼               ▼              ▼          │
                         │     MySQL 8          Redis         Celery       │
                         │   (metadata only)  (cache, channel  worker + beat │
                         │                    layer, broker)   │            │
                         │                        ┌───────────┤            │
                         │                        ▼           ▼            │
                         │                  compress queue  delete queue   │
                         │                        │           │            │
                         │                        ▼           ▼            │
                         │                  FFmpeg/FFprobe    │            │
                         │                        │           │            │
                         │                        ▼           ▼            │
                         │              StorageProvider abstraction        │
                         │              TeraBoxStorage (OFFICIAL API only) │
                         │              OAuth token (encrypted,            │
                         │              server-side only)                  │
                         └──────────────────────────────────────────────────┘
               ▲
               │ FCM push (feature-flagged until Firebase credentials exist)
       Firebase Cloud Messaging
```

## 2. Technology Stack (strict — no substitutions, no paid services)

| Layer | Technology | Role |
|---|---|---|
| Backend | Python + Django 5.2 LTS | business logic, **pure JSON API** (no server-rendered pages) |
| REST API | Django REST Framework | endpoints for the Flutter app (auth, rooms, upload, stream) |
| Real-time | Django Channels + WebSockets | synchronized playback + live chat |
| ASGI server | Daphne | HTTP + WebSocket behind Nginx |
| Database | MySQL Community Edition 8 | metadata ONLY (never video bytes) |
| Cache/broker | Redis (Memurai on Windows dev) | cache, Channels layer, Celery broker, live sync state |
| Background jobs | Celery (+ beat) | compression, deletion retries, orphan cleanup |
| Media | FFmpeg + FFprobe | inspection + H.264/AAC 720p transcode |
| **Storage** | **TeraBox via official API** (1 TB personal) | private video files in `WatchParty/` folders |
| Authorization | Official TeraBox OAuth (per Phase 2 confirmation) | one storage account, token encrypted at rest |
| **Frontend** | **Flutter (Dart) — Android APK first** | every screen: landing → admin dashboard |
| Player | Flutter video player (ExoPlayer/media3) + webview for YouTube | HTML5-equivalent playback with Range/seek |
| YouTube | Official YouTube IFrame Player API inside a Flutter webview | never downloaded, never re-hosted |
| Notifications | Firebase Cloud Messaging (`firebase_messaging`) | push (feature-flagged) |
| Proxy | Nginx | TLS, `/ws/` upgrade, static |
| Deploy | Ubuntu Linux (or local Windows dev) | single-server target |

## 3. Key Architectural Decisions

| # | Decision | Rationale |
|---|---|---|
| 1 | **Modular apps:** `accounts`, `friends`, `rooms`, `videos`, `playback`, `chat`, `notifications`, `dashboard`, `audit` + plain package `storage/` | beginner-friendly, one domain per app; TeraBox code lives **only** in `storage/` |
| 2 | **No `invitations/` app** — `RoomInvitation` lives in `rooms/` | fewer apps, matches master prompt §6 model list |
| 3 | **No `workers/` dir** — Celery tasks per app + `config/celery.py` | simpler; one task module per domain |
| 4 | **Custom User with email login**, open registration (verification OFF by default) | per approved decisions; Django cannot swap user models later |
| 5 | **Django = API only**; all UI in `frontend/` Flutter project | user decision: Flutter is the main app |
| 6 | **DRF TokenAuthentication** for the app (sessions kept for browser/admin) | mobile-friendly, no extra package; tokens revocable |
| 7 | **StorageProvider interface** (`storage/base.py`) with `TeraBoxStorage` first | provider replaceable later without touching video/playback code |
| 8 | **Server-authoritative playback state** in Redis, versioned, clients send intents only | no feedback loops, reconnect restore (MySQL snapshot table only if Phase 7 proves it necessary — approval required) |
| 9 | **App-proxied playback** — auth → membership check → stream from TeraBox with Range forwarding | no public links, no raw file-ID trust, no third-party player |
| 10 | **Celery queues:** `compress` (concurrency 1), `delete` (retries), `default` (misc) | one video at a time; recoverable failures |
| 11 | **Resumable uploads** via `video_uploads` (resumable URI server-side only) | large-file reliability |
| 12 | **Deletion is a verified state machine** — `deleting → verified` only after every cloud object verified gone; UI never says "deleted" early | §11 of master prompt |
| 13 | **Secrets:** `.env` for keys; TeraBox OAuth tokens **encrypted at rest** (Fernet, key derived from `DJANGO_SECRET_KEY`); never in app/logs/notifications | §12 |
| 14 | **Flutter admin dashboard** as operations surface (storage connect/status, failed jobs, retries) | day-to-day ops from the app |
| 15 | **Glassmorphism UI** — dark frosted-glass design system ported to Flutter widgets | user decision, consistent look |

## 4. Request / Data Flows

### 4.1 Screen load
`Flutter app → HTTPS → Nginx → Daphne → DRF view (Token auth) → MySQL/Redis → JSON`.

### 4.2 WebSocket sync + chat
1. Client opens `wss://host/ws/rooms/<code>/` with the **DRF token** (Authorization header; Flutter native supports WS headers — a first-message auth fallback is reserved for Flutter web later) + Origin check.
2. Server verifies authentication + membership (rejects banned/non-members/closed rooms), subscribes to the room group.
3. Server sends the **full state snapshot** (video, state, position, speed, server timestamp, version).
4. Clients send *intents* (`play/pause/seek/rate` + position + client timestamp) — never state.
5. Server advances position by elapsed × speed, applies intent, bumps `version`, broadcasts authoritative state.
6. Clients apply only states with `version > last_applied_version` (stale/out-of-order dropped).

### 4.3 Video upload (authenticated, resumable — no P2P/torrents)
```
Flutter ──POST /api/videos/init──► DRF: auth → room-admin permission → size → format
                                → available TeraBox storage → FFprobe pre-check
   ◄── video_id + upload session ──
DRF ──resumable upload chunks──► TeraBox (WatchParty/originals/, private)
   ──verify metadata + size──► video.upload_status = uploaded
   ──enqueue Celery compress queue (concurrency 1)──
```

### 4.4 Compression pipeline (Celery worker)
download original → private temp dir → FFprobe inspect → FFmpeg transcode
(`libx264 -crf 24 -preset medium`, ≤720p **no upscale/no stretch**, `aac`, `-movflags +faststart`)
→ FFprobe verify output → upload compressed to TeraBox (`WatchParty/processed/`) → verify metadata+size →
save provider file IDs + sizes in MySQL → **only then** delete original (if `KEEP_ORIGINALS=False`)
→ `processing_status = ready` → audit log. **On failure:** `failed` + reason stored, original kept,
temp cleaned, admin Retry available.

### 4.5 Private playback
`GET /api/videos/<id>/stream/` → authenticate (Token) → **verify room membership + permission every request** →
resolve provider file ID **from our DB only** → official TeraBox authorized download/stream endpoint forwarding `Range` →
`StreamingHttpResponse` chunked (never whole-file-in-memory) → `206/Content-Range/Accept-Ranges/Content-Length`
→ Flutter player. If reliable Range streaming cannot be proven in Phase 8 → **stop and report**, never fall back to public links.

### 4.6 Deletion workflow
verify permission → `deletion_jobs.status = deleting` → delete **every** `storage_files` row for the target via the official API →
verify each is gone (not-found confirmation) → retry transient failures (backoff) →
mark `verified` only when all cloud deletions verified → audit record → usage recomputed.
Room/account deletion walks the same queue with ownership preservation (files owned/used by other users are kept)
+ daily orphan-reconciliation beat task.

## 5. Folder Structure

```
App\
├── manage.py / requirements.txt / .env.example / .gitignore / README.md
├── config\            # settings (base/dev/prod), urls, asgi, wsgi, celery, health
├── accounts\          # custom User, profiles, registration/login, online status
├── friends\           # requests, friendships, blocks
├── rooms\             # rooms, members, roles, RoomInvitation, kick/ban
├── playback\          # WS consumers + sync state machine
├── videos\            # video models, video_uploads, FFmpeg tasks, deletion orchestration
├── storage\           # base.py, terabox.py, storage_factory.py, exceptions.py (plain package)
├── chat\              # messages, reactions, moderation
├── notifications\     # in-app + FCM (Phase 9)
├── dashboard\         # admin API endpoints consumed by the Flutter admin screens
├── audit\             # audit_logs (append-only)
├── frontend\          # FLUTTER PROJECT (Android APK first) — all UI lives here
├── templates\ static\ # reserved; unused while the UI is 100% Flutter
├── tests\ scripts\ docs\
└── private_media\     # TEMP worker files only (git-ignored, never public)
```

## 6. Configuration Strategy

| Kind | Where | Examples |
|---|---|---|
| **Secrets** (never in the app, never committed) | `.env` + encrypted at rest | `DJANGO_SECRET_KEY`, DB/Redis passwords, TeraBox client secret, FCM JSON |
| **OAuth tokens** | DB, Fernet-encrypted | obtained once via connect flow / `manage.py` command |
| **Operational settings** | `.env` variables | storage thresholds, CRF/preset, capacity, toggles (old `app_settings` table removed — approved simplification) |
| **Derived** | computed | storage usage = `SUM(storage_files.size_bytes)` + provider quota from the API |

## 7. Concurrency & Capacity (small private group)

- 1× Daphne, 1× Celery worker (`compress` concurrency 1 + `delete` + `default`), 1× beat, MySQL + Redis on one box.
- FFmpeg runs one job at a time; simultaneous uploads queue up.
- Playback proxy streams chunked — memory stays flat regardless of video size.
- Real limits are **TeraBox API rate limits** (to be confirmed in Phase 2) and **server egress bandwidth** — see `docs/hosting-costs.md`.

## 8. Phase Map (approved Flutter replan)

| Phase | Builds on this doc |
|---|---|
| 1 | repair base: deletes, dep trims, docs, MySQL/Memurai/.env, Flutter SDK + `frontend/` skeleton, health checks, first migration |
| 2 | **TeraBox official API gate** — verify the 10 §3 requirements from official docs; stop-and-report if unavailable |
| 3 | accounts API + Flutter screens (landing, register, login, dashboard shell, profile, settings) |
| 4 | friends + rooms + invitations + membership + Flutter screens |
| 5 | storage abstraction (`storage/*`) + Video/VideoUpload/StorageFile models + resumable upload + Flutter upload screen |
| 6 | upload + compression pipeline (§4.3, §4.4) + Flutter processing-status screen |
| 7 | WebSocket sync (§4.2) + Flutter watch-room screen (player + YouTube webview) |
| 8 | private playback (§4.5) + Range/seek/multi-viewer tests + bandwidth report (**stop-and-report gate**) |
| 9 | chat + reactions + notifications + FCM (behind flag) |
| 10 | deletion (§4.6) + retry queue + orphan cleanup + Flutter delete UIs |
| 11 | Flutter admin dashboard, full test suite, security checks, signed APK, Ubuntu deployment, backups |
