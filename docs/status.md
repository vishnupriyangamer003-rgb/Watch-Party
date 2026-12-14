# Task Status — Watch Party

Live tracker (master prompt rule 16). Updated at every phase checkpoint.
Legend: ✅ Completed · ⏳ Pending · ❌ Failed / blocked · 🔄 In progress

---

## Phase 0 — Inspection and replan
| Status | Task | Notes |
|---|---|---|
| ✅ | Inspect workspace, environment, report 16-item inspection | read-only |
| ✅ | Official TeraBox API research | **no portal reachable → Phase 2 gate**; owner will provide official docs/credentials |
| ✅ | Decisions locked | Flutter = main app (Android APK first) · open registration · room-owner control · glassmorphism · no more `.bak` rule · delete unwanted approved |
| ✅ | Approved plan | 11 phases incl. Phase 1 repair base |

## Phase 1 — Repair base + environment 🔄 IN PROGRESS
| Status | Task | Notes |
|---|---|---|
| ✅ | Delete unwanted | 12 `.bak` files, `processing/`, redundant `accounts/.gitkeep`, `*.bak` gitignore rule |
| ✅ | Trim dependencies | google-* (4) removed, `firebase-admin` deferred to Phase 9, PyMySQL default (no build tools), Django 5.2 pin |
| ✅ | `.env.example` repaired | GOOGLE_* → provisional `TERABOX_*` placeholders, `STORAGE_BACKEND=terabox` |
| ✅ | `.gitignore` | Flutter/Dart + signing-key ignores added |
| ✅ | Docs repaired → TeraBox + Flutter | er-diagram (17 tables), architecture, storage-providers, development-plan, hosting-costs, security, deployment-ubuntu, design-system, README |
| ✅ | Stale settings comments fixed | `config/settings/base.py` (app_settings/oci/phase refs) |
| ⏳ | One UAC run: MySQL service + Memurai + `.env` | `scripts/elevated-setup.ps1` |
| ⏳ | `.venv` + `pip install -r requirements.txt` | |
| ⏳ | `manage.py check` clean | |
| ⏳ | Health endpoints tested (`/health/`, `/health/live/`) | code written, untested |
| ⏳ | First migration (accounts.User + profiles) → MySQL | |
| ⏳ | Baseline pytest green (`tests/test_health.py`) | test file not yet created |
| ⏳ | Flutter SDK + Android toolchain, `flutter doctor` OK | |
| ⏳ | `flutter create frontend/` skeleton | |
| ⏳ | Report all Phase 1 changes + results | |

## Phase 2 — TeraBox official API gate (STOP point)
| Status | Task |
|---|---|
| ⏳ | Receive official TeraBox docs/credentials from owner |
| ⏳ | Verify all 10 requirements (storage-providers.md §3) and record honest result |
| ⏳ | On failure: stop & report — no unofficial endpoints, no silent substitution |

## Phase 3 — Accounts (API + Flutter screens)
| Status | Task |
|---|---|
| ⏳ | Registration / token login / logout / password reset / profile / avatar |
| ⏳ | Flutter: landing, register, login, dashboard shell, profile, settings |
| ⏳ | Tests (pytest + flutter test) |

## Phase 4 — Friends, rooms, invitations
| Status | Task |
|---|---|
| ⏳ | Friend requests / accept / reject / remove / block / search |
| ⏳ | Rooms (creator = owner, codes, password, kick/ban) + RoomInvitation in `rooms/` |
| ⏳ | Flutter screens + tests (duplicates, capacity, permissions) |

## Phase 5 — Storage abstraction + upload
| Status | Task |
|---|---|
| ⏳ | `storage/{base,terabox,storage_factory,exceptions}.py` (official API only) |
| ⏳ | Models Video / VideoUpload / StorageFile + migrations |
| ⏳ | Resumable upload API + Flutter upload screen (quota-gated) |
| ⏳ | Tests with **mocked** TeraBox client |

## Phase 6 — Compression
| Status | Task |
|---|---|
| ⏳ | Celery `compress` queue (concurrency 1, duplicate guard) |
| ⏳ | FFmpeg pipeline + verify + honest size recording + retention policy |
| ⏳ | Flutter processing-status screen |
| ⏳ | Tests (sample media, failure keeps original, retries) |

## Phase 7 — Synchronized playback
| Status | Task |
|---|---|
| ⏳ | WS consumer: token auth + origin + membership |
| ⏳ | Server-authoritative versioned state, intents only, drift correction |
| ⏳ | Flutter watch-room screen (player + YouTube IFrame webview) |
| ⏳ | Tests (monotonicity, position math, reconnect, unauthorized connect) |

## Phase 8 — Private playback (stop-and-report gate)
| Status | Task |
|---|---|
| ⏳ | Authorized streaming endpoint (membership per request) |
| ⏳ | Range/206 + seek tests (start/middle/end) + multi-viewer |
| ⏳ | Bandwidth/resource report · **stop-and-report if Range fails** |

## Phase 9 — Chat, notifications, FCM
| Status | Task |
|---|---|
| ⏳ | Real-time chat + reactions + moderation (right-side panel) |
| ⏳ | In-app notifications (no video URLs/credentials in payloads) |
| ⏳ | FCM behind `FCM_ENABLED` (add `firebase-admin` + `fcm_tokens` then) |
| ⏳ | Tests |

## Phase 10 — Deletion
| Status | Task |
|---|---|
| ⏳ | Video/room/account DeletionJob workflows (verified deleting → verified) |
| ⏳ | Delete queue + retries + failed-deletion dashboard + Flutter delete UIs |
| ⏳ | Orphan-file reconciliation beat + audit records |
| ⏳ | Tests (permissions, partial failures, ownership preservation) |

## Phase 11 — Admin dashboard, testing, deployment
| Status | Task |
|---|---|
| ⏳ | Flutter admin dashboard |
| ⏳ | Full suites green (`pytest` + `flutter test`) + `pip-audit` |
| ⏳ | Signed release APK (keystore never committed) |
| ⏳ | Ubuntu deployment verified + backup/recovery docs + README final |

---

## Known issues / blocked
| Issue | Status |
|---|---|
| Official TeraBox API unreachable from this machine (all portals/searches blocked) | waiting on owner's official docs → Phase 2 |
| Health endpoint code written but never executed | untested until Phase 1 env steps run |
| **Nothing tested yet — no feature claimed working** | standing rule |
