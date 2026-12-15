# 🎬 Watch Party

A private, real-time **Watch Party** — friends in different locations watch the same video together in perfect synchronization, with live chat, private **TeraBox** storage (official API only), and a **glassmorphism Flutter app**.

> **Status:** Phase 1 (Laravel backend base + environment) in progress. See **[docs/status.md](docs/status.md)** for the live Completed / Pending / Failed list.

---

## Stack (strict — no paid services)

| Layer | Technology |
|---|---|
| Backend | PHP 8.2 + **Laravel 12** (**pure JSON API**) |
| REST API Auth | **Laravel Sanctum** (Bearer token auth for the Flutter app) |
| Real-time | **Laravel Reverb** (WebSockets + broadcasting) |
| Database | MySQL 8 (metadata only — never video bytes) |
| Cache / broker | Redis (Memurai on Windows dev) |
| Background jobs | Laravel Queues (queues: `compress`, `delete`, `default`) |
| Media processing | FFmpeg + FFprobe |
| **Storage** | **TeraBox 1 TB — official API only** (unofficial endpoints forbidden) |
| **Frontend** | **Flutter (Dart) — Android APK first**, all screens glassmorphism |
| Player | Flutter video player (ExoPlayer) · YouTube via official IFrame API in a webview |
| Push | Firebase Cloud Messaging (feature-flagged) |
| Reverse proxy | Nginx · Deployment: Ubuntu |

## Core decisions

- **Flutter is the main app** — Laravel serves pure JSON APIs; every screen lives in `frontend/`.
- **Open registration** — anyone signs up (username + email + password); email verification OFF by default (env toggle).
- **Every user can create a room** and gets a room code; **the creator has full control** (invite, kick/ban, moderators, close/delete). Chat is the right-side panel of the watch screen.
- **Storage is modular** — `App\Services\Storage\StorageProviderInterface` with `TeraBoxStorage` first; other providers can be added later without rewriting the app.
- **Playback is private** — server-authorized streaming endpoint (membership checked every request); no public links, no third-party player, no raw file-ID trust. **If reliable Range streaming can't be proven → stop and report.**
- **Deletion is verified** — cloud deletion confirmed before anything shows "deleted"; failures retry with backoff and stay visible.
- **₹0 budget** — local development first; free hosting only if suitable; nothing paid is ever enabled automatically.

## Repository layout

```
App\
├── backend\           # LARAVEL 12 API + Sanctum + Reverb + Queues
│   ├── app\
│   ├── config\
│   ├── database\
│   ├── routes\        # api.php, web.php (/health, /health/live), channels.php
│   └── tests\         # PHPUnit feature & unit tests
├── frontend\          # FLUTTER PROJECT — all UI (Android APK first) [Phase 1 skeleton]
├── scripts\           # Windows elevated setup (MySQL + Memurai + backend/.env)
├── docs\              # Architecture, ER diagram, development plan, status
└── private_media\     # TEMP worker files only (git-ignored, never public)
```

## Quick start (Windows development)

```powershell
# Prerequisites: PHP 8.2+, Composer, MySQL 8, Memurai (Redis), FFmpeg, Flutter SDK
cd backend
composer install
copy .env.example .env       # then edit .env — NEVER commit it
php artisan key:generate
# One-time (Administrator, from repo root): initializes MySQL + Memurai + writes backend/.env DB passwords
#   powershell -ExecutionPolicy Bypass -File scripts\retry-setup.ps1
php artisan migrate          # create MySQL tables
php artisan test             # run PHPUnit suite
php artisan serve            # API at http://127.0.0.1:8000/health/
php artisan reverb:start     # WebSocket server
# In frontend\:
flutter run                  # app on device/emulator
```

## Development phases

- [x] **Phase 0** — inspection + Flutter replan (approved)
- [ ] **Phase 1** — Laravel 12 base (`backend/`), Sanctum + Reverb, MySQL/Memurai/`backend/.env`, health checks, Flutter SDK + skeleton ← *current*
- [ ] **Phase 2** — **TeraBox official API gate** (stop-and-report if unavailable)
- [ ] **Phase 3** — accounts: auth API + Flutter landing/register/login/profile screens
- [ ] **Phase 4** — friends, rooms, invitations + Flutter screens
- [ ] **Phase 5** — storage abstraction + resumable upload + Flutter upload screen
- [ ] **Phase 6** — FFmpeg compression pipeline + processing-status screen
- [ ] **Phase 7** — WebSocket sync (Reverb) + Flutter watch-room screen
- [ ] **Phase 8** — private playback (Range/seek tests, bandwidth report) ← stop-and-report gate
- [ ] **Phase 9** — chat, reactions, notifications, FCM
- [ ] **Phase 10** — deletion workflows + retry queue
- [ ] **Phase 11** — Flutter admin dashboard, full tests, signed APK, deployment

## Development rules
- Every phase must pass its tests, update `docs/status.md`, and **commit its files in a dedicated phase-wise git commit before starting the next phase**.
