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

## Phase 1 — Repair base + Laravel backend + environment 🔄 IN PROGRESS
| Status | Task | Notes |
|---|---|---|
| ✅ | Remove Python/Django files | `.venv`, `manage.py`, `requirements.txt`, `pytest.ini`, Django apps removed per owner decision |
| ✅ | Scaffold Laravel 12 backend (`backend/`) | PHP 8.2.12 + Composer; `laravel/sanctum` + `laravel/reverb` installed |
| ✅ | Health endpoints (`/health`, `/health/live`) | `HealthController` + `HealthTest` passing (`php artisan test` — 5 passed) |
| ✅ | `.gitignore` + `scripts/elevated-setup.ps1` updated | Updated for `backend/` Laravel paths + `MYSQL_PWD` stderr fix |
| ⏳ | One UAC run: MySQL service + Memurai + `backend/.env` | `scripts\retry-setup.ps1` |
| ⏳ | First Laravel migrations → MySQL | `php artisan migrate` in `backend/` |
| ✅ | Flutter SDK + Android toolchain, `flutter doctor` OK | Flutter 3.35.6 + Android SDK 36.1.0 |
| ✅ | `flutter create frontend/` skeleton | Glassmorphism theme + widgets in `frontend/` |
| ✅ | Report all Phase 1 changes + results | |

## Phase 2 — TeraBox official API gate (STOP point)
| Status | Task |
|---|---|
| ⏳ | Receive official TeraBox docs/credentials from owner |
| ⏳ | Verify all 10 requirements (storage-providers.md §3) and record honest result |
| ⏳ | On failure: stop & report — no unofficial endpoints, no silent substitution |

## Phase 3 — Accounts (API + Flutter screens) ✅ COMPLETED
| Status | Task |
|---|---|
| ✅ | Schema & migrations (`users`, `user_profiles`, `UserFactory`, `config/watchparty.php`) |
| ✅ | Sanctum API: register / login / logout / forgot+reset password / profile / private avatar / presence (`AccountsTest` 5 passed) |
| ✅ | Flutter: landing, register, login, dashboard shell, profile, settings + `flutter test` (`2 passed` with mocked `ApiClient`) |

## Phase 4 — Friends, rooms, invitations ✅ COMPLETED
| Status | Task |
|---|---|
| ✅ | Schema & models (`friend_requests`, `friendships`, `blocked_users`, `watch_rooms`, `room_members`, `room_invitations`) |
| ✅ | Friends, block, user search, rooms, permissions, and invitations APIs (`FriendsTest` 3 passed, `RoomsTest` 3 passed) |
| ✅ | Flutter screens (`FriendsScreen`, `RoomsScreen`, `RoomDetailScreen`) + `flutter test` (`social_test.dart` passed; 3/3 Flutter tests green) |

## Phase 5 — Storage abstraction + upload ✅ COMPLETED (mocked provider)
| Status | Task |
|---|---|
| ✅ | `videos`, `video_uploads`, `storage_files` migrations + models (`Video`, `VideoUpload`, `StorageFile`) |
| ✅ | `VideoUploadController` (quota-gated, MIME/extension validated, `resumable_uri` redacted) + `VideoUploadTest` (2 passed with mocked `StorageProviderInterface`) |
| ✅ | Flutter `VideoState` + Room Videos & Queue Upload UI (`RoomDetailScreen`) + `flutter test` (`6/6` green) |

## Phase 6 — Compression ✅ COMPLETED (real FFmpeg + mocked provider)
| Status | Task |
|---|---|
| ✅ | `compression_jobs` migration + `CompressionJob` model + `FFmpegService` (`probe`/`compress`) + `CompressVideoJob` (`compress` queue, duplicate guard) |
| ✅ | `VideoCompressionController` (`/compress`, `/compress/retry`, `/compression-status`) + `CompressionTest` (2 passed with real FFmpeg/FFprobe sample media) |
| ✅ | 10 GB video history retention cap (`VideoRetentionService`, auto-prune on compression & room close, `POST /api/admin/storage/prune`) + `VideoRetentionTest` (2 passed) |
| ✅ | Flutter `VideoState.triggerCompression` + Compress/Retry buttons (`RoomDetailScreen`) + `flutter test` (`6/6` green) |

## Phase 7 — Synchronized playback ✅ COMPLETED
| Status | Task |
|---|---|
| ✅ | Reverb channel auth (`room.{roomId}`), server-authoritative `PlaybackStateService` + `PlaybackStateUpdated` broadcast |
| ✅ | Playback APIs (`/playback`, `/playback/command`, `/playback/heartbeat`) + `PlaybackTest` (3 passed) |
| ✅ | Flutter watch-room screen (`WatchRoomState`, `RoomDetailScreen` player/controls) + `watch_room_test.dart` (4/4 Flutter tests green) |

## Phase 8 — Private playback ✅ COMPLETED (mocked provider; live Range gate pending Phase 2)
| Status | Task |
|---|---|
| ✅ | Authorized streaming endpoint (`VideoStreamController`, membership per request, `Cache-Control: private, no-store`) |
| ✅ | HTTP Range/206 + start/middle/end seek + `416`/`503`/`410` tests (`VideoStreamTest` passed with mocked provider) |
| ⏳ | Live TeraBox/Google Drive Range bandwidth verification (when OAuth credentials connected) |

## Phase 9 — Chat, notifications, FCM ✅ COMPLETED
| Status | Task |
|---|---|
| ✅ | Real-time chat + reactions + soft-delete moderation (`ChatController`, Reverb events) |
| ✅ | In-app notifications (`NotificationService` with secret/URL payload sanitization, `NotificationController`) + `ChatAndNotificationsTest` (2 passed) |
| ✅ | Flutter chat panel (`RoomDetailScreen`), `NotificationsScreen`, bell badge (`DashboardShell`) + `chat_notifications_test.dart` (`6/6` Flutter tests green) |
| ✅ | `fcm_tokens` migration + `POST /api/accounts/me/fcm-token` behind `FCM_ENABLED` (`AccountsTest` verified) |

## Phase 10 — Deletion ✅ COMPLETED (mocked provider)
| Status | Task |
|---|---|
| ✅ | `deletion_jobs` migration + `DeletionJob` + `ProcessDeletionJob` (`delete` queue, verified deletion, exponential backoff, ownership preservation) |
| ✅ | `VideoDeletionController` (`202 deletion_pending`), admin `/deletion-jobs` + `/retry`, `watchparty:reconcile-orphans` command + `DeletionTest` (2 passed) |
| ✅ | Flutter `VideoState.deleteVideo` (`Deletion pending` notice) + `flutter test` (`6/6` green) |

## Phase 11 — Admin dashboard, testing, deployment 🔄 IN PROGRESS
| Status | Task |
|---|---|
| ✅ | Append-only `audit_logs` + `AuditService` + Admin API (`/api/admin/overview`, `/users`, `/rooms`, `/audit-logs`) + `AdminDashboardTest` (3 passed) |
| ✅ | Backend PHPUnit suite green (`38 passed, 351 assertions`) |
| ✅ | Flutter admin dashboard (`AdminState`, `AdminScreen`) + `admin_test.dart` (`6/6` Flutter tests green) |
| ⏳ | Signed release APK + Ubuntu deployment + README final |

## Phase 12 — Multi-Cloud Admin Switch (TeraBox + Google Drive) ✅ COMPLETED
| Status | Task |
|---|---|
| ✅ | `storage_provider_settings` migration + `StorageProviderInterface`, `TeraBoxStorage`, `GoogleDriveStorage`, `StorageFactory` |
| ✅ | Admin toggle API (`GET/PATCH /api/admin/storage-providers`) + audit logs (`StorageProviderSettingsTest` 3 passed) |
| ✅ | Flutter `AdminScreen` two-switch UI (TeraBox + Google Drive) + `admin_test.dart` (`6/6` Flutter tests green) |

---

## Known issues / blocked
| Issue | Status |
|---|---|
| Official TeraBox API unreachable from this machine (all portals/searches blocked) | waiting on owner's official docs → Phase 2 |
| Health endpoint code written but never executed | untested until Phase 1 env steps run |
| **Nothing tested yet — no feature claimed working** | standing rule |
