# 🎬 Watch Party

A private, real-time **Watch Party** — friends in different locations watch the same video together in perfect synchronization, with live chat, private **TeraBox** storage (official API only), and a **glassmorphism Flutter app**.

> **Status:** Phase 1 (repair base + environment) in progress. See **[docs/status.md](docs/status.md)** for the live Completed / Pending / Failed list.

---

## Stack (strict — no substitutions, no paid services)

| Layer | Technology |
|---|---|
| Backend | Python 3.12 + Django 5.2 LTS (**pure JSON API**) |
| REST API | Django REST Framework (Token auth for the app) |
| Real-time | Django Channels + WebSockets |
| ASGI server | Daphne |
| Database | MySQL 8 (metadata only — never video bytes) |
| Cache / broker | Redis (Memurai on Windows dev) |
| Background jobs | Celery (queues: compress, delete, default) |
| Media processing | FFmpeg + FFprobe |
| **Storage** | **TeraBox 1 TB — official API only** (unofficial endpoints forbidden) |
| **Frontend** | **Flutter (Dart) — Android APK first**, all screens glassmorphism |
| Player | Flutter video player (ExoPlayer) · YouTube via official IFrame API in a webview |
| Push | Firebase Cloud Messaging (feature-flagged) |
| Reverse proxy | Nginx · Deployment: Ubuntu |

## Core decisions

- **Flutter is the main app** — Django serves no HTML; every screen lives in `frontend/`.
- **Open registration** — anyone signs up (username + email + password); email verification OFF by default (env toggle).
- **Every user can create a room** and gets a room code; **the creator has full control** (invite, kick/ban, moderators, close/delete). Chat is the right-side panel of the watch screen.
- **Storage is modular** — `storage/base.py` interface with `TeraBoxStorage` first; other providers can be added later without rewriting the app.
- **Playback is private** — server-authorized streaming endpoint (membership checked every request); no public links, no third-party player, no raw file-ID trust. **If reliable Range streaming can't be proven → stop and report.**
- **Deletion is verified** — cloud deletion confirmed before anything shows "deleted"; failures retry with backoff and stay visible.
- **₹0 budget** — local development first; free hosting only if suitable; nothing paid is ever enabled automatically.

## Documentation

| Document | Contents |
|---|---|
| [docs/status.md](docs/status.md) | ✅ Completed / ⏳ Pending / ❌ Failed tasks |
| [docs/architecture.md](docs/architecture.md) | system design, flows, folder structure, decisions |
| [docs/er-diagram.md](docs/er-diagram.md) | 17-table ER diagram + full column specs |
| [docs/security.md](docs/security.md) | threat model & every security control |
| [docs/design-system.md](docs/design-system.md) | glassmorphism tokens (CSS + Flutter port notes) |
| [docs/development-plan.md](docs/development-plan.md) | 11 phases, tests, approval gates |
| [docs/deployment-ubuntu.md](docs/deployment-ubuntu.md) | fresh Ubuntu server deployment |
| [docs/hosting-costs.md](docs/hosting-costs.md) | ₹0 rules, free-tier & TeraBox limitations |
| [docs/storage-providers.md](docs/storage-providers.md) | storage abstraction + TeraBox official API gate |

## Repository layout

```
App\
├── config\            # Django project (settings, urls, asgi, celery, health)
├── accounts\          # custom User (email login), profiles            [partial]
├── friends\           # requests, friendships, blocks                  [Phase 4]
├── rooms\             # rooms, members, invitations, owner/host roles  [Phase 4]
├── playback\          # WebSocket sync consumers                       [Phase 7]
├── chat\              # messages, reactions, moderation                [Phase 9]
├── notifications\     # in-app + FCM push                              [Phase 9]
├── videos\            # video models, uploads, FFmpeg tasks            [Phase 5-6]
├── storage\           # base.py · terabox.py · storage_factory.py · exceptions.py [Phase 5]
├── dashboard\         # admin API endpoints                            [Phase 11]
├── audit\             # audit_logs (append-only)
├── frontend\          # FLUTTER PROJECT — all UI (Android APK first)   [Phase 1 skeleton]
├── templates\ static\ # reserved (UI is 100% Flutter)
├── tests\ scripts\ docs\
└── private_media\     # TEMP worker files only (git-ignored, never public)
```

## Quick start (Windows development)

```powershell
# Prerequisites: Python 3.12, MySQL 8, Memurai (Redis), FFmpeg, Flutter SDK
python -m venv .venv
.venv\Scripts\activate
pip install -r requirements.txt
copy .env.example .env       # then edit .env — NEVER commit it
# One-time (Administrator): initializes MySQL + Memurai + writes .env DB passwords
#   powershell -ExecutionPolicy Bypass -File scripts\elevated-setup.ps1
python manage.py check       # validate configuration
python manage.py migrate     # create MySQL tables
python manage.py runserver   # API at http://127.0.0.1:8000/health/
flutter run                  # in frontend\ — app on device/emulator
```

**Ubuntu deployment:** exact commands in [docs/deployment-ubuntu.md](docs/deployment-ubuntu.md).

## Development phases

- [x] **Phase 0** — inspection + Flutter replan (approved)
- [ ] **Phase 1** — repair base: deletes, dep trims, docs, MySQL/Memurai/.env, health checks, Flutter SDK + skeleton ← *current*
- [ ] **Phase 2** — **TeraBox official API gate** (stop-and-report if unavailable)
- [ ] **Phase 3** — accounts: auth API + Flutter landing/register/login/profile screens
- [ ] **Phase 4** — friends, rooms, invitations + Flutter screens
- [ ] **Phase 5** — storage abstraction + resumable upload + Flutter upload screen
- [ ] **Phase 6** — FFmpeg compression pipeline + processing-status screen
- [ ] **Phase 7** — WebSocket sync + Flutter watch-room screen
- [ ] **Phase 8** — private playback (Range/seek tests, bandwidth report) ← stop-and-report gate
- [ ] **Phase 9** — chat, reactions, notifications, FCM
- [ ] **Phase 10** — deletion workflows + retry queue
- [ ] **Phase 11** — Flutter admin dashboard, full tests, signed APK, deployment

## Development rules (enforced)

1. Inspect before modifying; no deletions without approval; no leftover backups (owner dropped the `.bak` rule).
2. No paid dependencies/services without asking; no credentials in source code.
3. Migrations + tests for every important feature; README + `docs/status.md` updated each phase.
4. **No feature is claimed working unless it has been tested.**
5. **Official TeraBox API only** — if it's unavailable, we stop and report; nothing is substituted silently.

## Costs

₹0 by design — see [docs/hosting-costs.md](docs/hosting-costs.md).
