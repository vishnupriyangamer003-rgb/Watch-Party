# Database Design — ER Diagram & Table Specifications

**Database:** MySQL Community Edition 8.x · **Engine:** InnoDB · **Charset:** `utf8mb4` / `utf8mb4_unicode_ci`
**Total tables:** 17 · **Rule:** video binary data is NEVER stored in MySQL — only metadata and cloud file IDs.

> **Simplifications vs the old draft (approved in Phase 1):** `app_settings` table **removed** → configuration lives in `.env`; `storage_usage` is **derived** (SUM query), not a table; `upload_sessions` **merged** into `video_uploads`; chat read-receipts **removed** (not required); `push_subscriptions` **deferred to Phase 9** (FCM tokens as a JSON field on `user_profiles` when FCM is enabled); server-authoritative playback state lives in **Redis** (see note after §2.13).

---

## 1. Entity-Relationship Diagram

```mermaid
erDiagram
    users ||--o| user_profiles : has
    users ||--o{ friend_requests : sends
    users ||--o{ friend_requests : receives
    users ||--o{ friendships : participates
    users ||--o{ blocked_users : blocks
    users ||--o{ blocked_users : is_blocked_by
    users ||--o{ watch_rooms : owns
    users ||--o{ room_members : joins
    users ||--o{ room_invitations : issues
    users ||--o{ room_invitations : receives
    users ||--o{ videos : uploads
    users ||--o{ chat_messages : writes
    users ||--o{ chat_reactions : adds
    users ||--o{ notifications : receives
    users ||--o{ audit_logs : acts_in

    watch_rooms ||--o{ room_members : contains
    watch_rooms ||--o{ room_invitations : offers
    watch_rooms ||--o{ chat_messages : hosts
    watch_rooms }o--|| videos : current_video

    videos ||--o| video_uploads : uploaded_via
    videos ||--o{ compression_jobs : processed_by
    videos ||--o{ storage_files : stored_as
    videos ||--o{ deletion_jobs : being_deleted

    chat_messages ||--o{ chat_reactions : receives

    deletion_jobs }o--|| users : requested_by
```

> **Polymorphic references (no enforced FK):** `deletion_jobs.target_id` and `audit_logs.target_id` point at different tables depending on `target_type`. Integrity enforced at application level.
> **Storage pointers on `videos`:** `original_file_id` / `processed_file_id` are nullable FKs to `storage_files` (set only after verification) — these satisfy the master-prompt §6 Video fields; `storage_files.video_id` remains for cascade/orphan discovery.

---

## 2. Table Specifications

### 2.1 `users` — custom user model (extends `AbstractUser`, login = email)
| Column | Type | Constraints |
|---|---|---|
| id | BIGINT | PK, AUTO_INCREMENT |
| password | VARCHAR(255) | NOT NULL (Django PBKDF2 hash) |
| email | VARCHAR(254) | **UNIQUE, NOT NULL** — login identifier |
| username | VARCHAR(150) | **UNIQUE, NOT NULL** — display handle chosen at registration |
| first_name / last_name | VARCHAR(150) | NULL |
| role | ENUM('admin','member') | NOT NULL, default `'member'` |
| is_verified | BOOLEAN | default `FALSE` (email verification OFF by default, env toggle) |
| must_change_password | BOOLEAN | default `FALSE` — set for admin-created accounts |
| is_active | BOOLEAN | default `TRUE` |
| is_staff / is_superuser | BOOLEAN | default `FALSE` (Django compat / emergency admin) |
| last_seen_at | DATETIME | NULL — online/offline status |
| created_at / updated_at | DATETIME | auto |

**Indexes:** `UNIQUE(email)`, `UNIQUE(username)`, `INDEX(role)`

### 2.2 `user_profiles`
| Column | Type | Constraints |
|---|---|---|
| id | BIGINT | PK |
| user_id | BIGINT | FK → users, **UNIQUE**, ON DELETE CASCADE |
| display_name | VARCHAR(100) | NULL |
| bio | VARCHAR(500) | NULL |
| avatar_path | VARCHAR(500) | NULL — private storage key (never a public URL) |
| phone_whatsapp | VARCHAR(20) | NULL — optional, for admin credential delivery |
| fcm_tokens | JSON | NULL — **added Phase 9 only** (deferred; replaces old `push_subscriptions` table) |
| created_at / updated_at | DATETIME | auto |

### 2.3 `friend_requests`
| Column | Type | Constraints |
|---|---|---|
| id | BIGINT | PK |
| sender_id | BIGINT | FK → users |
| receiver_id | BIGINT | FK → users |
| status | ENUM('pending','accepted','rejected','withdrawn') | default `'pending'` |
| created_at / updated_at | DATETIME | auto |

**Constraints:** `UNIQUE(sender_id, receiver_id, status)` — blocks duplicate *pending* requests; allows re-requests after accept/reject/withdraw. `INDEX(receiver_id, status)`

### 2.4 `friendships`
| Column | Type | Constraints |
|---|---|---|
| id | BIGINT | PK |
| user_a_id | BIGINT | FK → users |
| user_b_id | BIGINT | FK → users |
| created_at | DATETIME | auto |

**Constraints:** `UNIQUE(user_a_id, user_b_id)`, `CHECK(user_a_id < user_b_id)` — one row per pair.

### 2.5 `blocked_users` (master prompt §7: block user)
| Column | Type | Constraints |
|---|---|---|
| id | BIGINT | PK |
| blocker_id | BIGINT | FK → users |
| blocked_id | BIGINT | FK → users |
| created_at | DATETIME | auto |

**Constraints:** `UNIQUE(blocker_id, blocked_id)`, `CHECK(blocker_id <> blocked_id)`

### 2.6 `watch_rooms`
| Column | Type | Constraints |
|---|---|---|
| id | BIGINT | PK |
| owner_id | BIGINT | FK → users — creator has **full control** of the room |
| name | VARCHAR(150) | NOT NULL |
| invite_code | VARCHAR(12) | **UNIQUE, NOT NULL** — 8-char room code given to members |
| is_private | BOOLEAN | default `TRUE` — private invitation mechanism |
| password_hash | VARCHAR(255) | NULL — optional room password (§8) |
| max_members | INT | default from `ROOM_DEFAULT_MAX_MEMBERS` env (10) |
| status | ENUM('active','closed') | default `'active'` |
| current_video_id | BIGINT | FK → videos, NULL — selected video |
| current_host_id | BIGINT | FK → users, NULL — host controls playback (defaults to owner) |
| created_at / updated_at | DATETIME | auto |

**Indexes:** `UNIQUE(invite_code)`, `INDEX(owner_id)`, `INDEX(status)`

### 2.7 `room_members`
| Column | Type | Constraints |
|---|---|---|
| id | BIGINT | PK |
| room_id | BIGINT | FK → watch_rooms, ON DELETE CASCADE |
| user_id | BIGINT | FK → users, ON DELETE CASCADE |
| role | ENUM('owner','host','moderator','member') | default `'member'` |
| is_banned | BOOLEAN | default `FALSE` |
| joined_at / created_at / updated_at | DATETIME | auto |

**Constraints:** `UNIQUE(room_id, user_id)` — no duplicate membership. `INDEX(user_id)`

### 2.8 `room_invitations` (app: `rooms`)
| Column | Type | Constraints |
|---|---|---|
| id | BIGINT | PK |
| room_id | BIGINT | FK → watch_rooms, ON DELETE CASCADE |
| inviter_id | BIGINT | FK → users |
| invitee_id | BIGINT | FK → users, NULL — NULL = shareable room-code link |
| token | VARCHAR(64) | **UNIQUE, NOT NULL** |
| status | ENUM('pending','accepted','declined','revoked','expired') | default `'pending'` |
| expires_at | DATETIME | NOT NULL |
| created_at / updated_at | DATETIME | auto |

**Indexes:** `INDEX(room_id, status)`, `INDEX(invitee_id, status)`

### 2.9 `videos`
| Column | Type | Constraints |
|---|---|---|
| id | BIGINT | PK |
| owner_id | BIGINT | FK → users |
| room_id | BIGINT | FK → watch_rooms, NULL — room it was uploaded for |
| source_type | ENUM('upload','youtube') | NOT NULL |
| youtube_id | VARCHAR(32) | NULL — required for `source_type='youtube'` (never re-uploaded) |
| title | VARCHAR(200) | NOT NULL |
| original_filename | VARCHAR(500) | NULL |
| **original_file_id** | BIGINT | FK → storage_files, NULL — set after verified upload (§6) |
| **processed_file_id** | BIGINT | FK → storage_files, NULL — set after verified compression (§6) |
| original_size_bytes | BIGINT | NULL — recorded honestly, no "always smaller" promise |
| compressed_size_bytes | BIGINT | NULL |
| duration_seconds | DOUBLE | NULL |
| width / height | INT | NULL |
| mime_type | VARCHAR(100) | NULL |
| visibility | ENUM('private','room') | default `'private'` (§6) |
| **upload_status** | ENUM('none','uploading','uploaded','failed') | default `'none'` (§6) |
| **processing_status** | ENUM('none','queued','processing','ready','failed') | default `'none'` (§6) |
| failure_reason | TEXT | NULL — shown in admin dashboard |
| created_at / updated_at | DATETIME | auto |
| deleted_at | DATETIME | NULL — set when soft-deletion starts (§6) |

> The old single `status` enum is split into `upload_status` + `processing_status` per master prompt §6; overall lifecycle is derived from both + `deleted_at`.

**Indexes:** `INDEX(owner_id, upload_status)`, `INDEX(processing_status)`, `INDEX(room_id)`

### 2.10 `video_uploads` (resumable upload bookkeeping — merged old `upload_sessions`)
| Column | Type | Constraints |
|---|---|---|
| id | BIGINT | PK |
| video_id | BIGINT | FK → videos, ON DELETE CASCADE |
| resumable_uri | TEXT | **sensitive — server-side only, never exposed to any client** |
| bytes_sent | BIGINT | default `0` |
| status | ENUM('active','completed','aborted','failed') | default `'active'` |
| expires_at | DATETIME | NULL |
| created_at / updated_at | DATETIME | auto |

**Indexes:** `INDEX(video_id, status)`

### 2.11 `compression_jobs`
| Column | Type | Constraints |
|---|---|---|
| id | BIGINT | PK |
| video_id | BIGINT | FK → videos, ON DELETE CASCADE |
| task_id | VARCHAR(64) | NULL — Celery task id (duplicate-processing guard) |
| status | ENUM('queued','running','succeeded','failed','cancelled') | default `'queued'` |
| attempts | INT | default `0` |
| max_attempts | INT | default `3` |
| error | TEXT | NULL |
| started_at / finished_at | DATETIME | NULL |
| created_at / updated_at | DATETIME | auto |

**Indexes:** `INDEX(video_id, status)`, `INDEX(status)` — one active job per video is enforced app-side.

### 2.12 `storage_files` (provider-neutral — master prompt §6 `StorageFile`)
| Column | Type | Constraints |
|---|---|---|
| id | BIGINT | PK |
| provider | VARCHAR(32) | `'terabox'` first (future providers via abstraction) |
| provider_file_id | VARCHAR(128) | **UNIQUE, NOT NULL** — raw ID never accepted from any client |
| storage_path | VARCHAR(500) | e.g. `WatchParty/originals/<uuid>.mp4` (§3 folder layout) |
| video_id | BIGINT | FK → videos, NULL (NULL only for avatars) |
| role | ENUM('original','compressed','thumbnail','avatar') | NOT NULL — file role (§6) |
| content_type | VARCHAR(100) | NOT NULL — content type (§6) |
| size_bytes | BIGINT | NOT NULL default `0` — file size (§6) |
| checksum_sha256 | VARCHAR(64) | NULL |
| **verification_state** | ENUM('pending','verified','failed') | default `'pending'` — verification status (§6) |
| **deletion_state** | ENUM('none','pending','deleting','deleted','failed') | default `'none'` — deletion status (§6) |
| created_at / updated_at | DATETIME | auto |

**Indexes:** `UNIQUE(provider_file_id)`, `INDEX(video_id)`, `INDEX(verification_state)`, `INDEX(deletion_state)`

> The old combined `state` enum is split into `verification_state` + `deletion_state` exactly as §6 specifies. `deleted` is written **only after the provider confirms deletion** (§11: never claim success without verification).

### 2.13 `chat_messages`
| Column | Type | Constraints |
|---|---|---|
| id | BIGINT | PK |
| room_id | BIGINT | FK → watch_rooms, ON DELETE CASCADE |
| user_id | BIGINT | FK → users |
| body | VARCHAR(2000) | NOT NULL |
| is_deleted | BOOLEAN | default `FALSE` — soft delete (own / moderator) |
| deleted_by | BIGINT | FK → users, NULL |
| deleted_at | DATETIME | NULL |
| created_at / updated_at | DATETIME | auto |

**Indexes:** `INDEX(room_id, created_at)` — history pagination

> **Playback state note:** the old `playback_state` table was **not** in the approved 17-table schema. Live server-authoritative state (position, version, host) lives in **Redis** (survives reconnects; Memurai/Redis snapshots cover process restarts). If Phase 7 testing shows restart-recovery is insufficient, a snapshot table will be **proposed for approval then** — not added silently.

### 2.14 `chat_reactions`
| Column | Type | Constraints |
|---|---|---|
| id | BIGINT | PK |
| message_id | BIGINT | FK → chat_messages, ON DELETE CASCADE |
| user_id | BIGINT | FK → users, ON DELETE CASCADE |
| emoji | VARCHAR(16) | NOT NULL |
| created_at | DATETIME | auto |

**Constraints:** `UNIQUE(message_id, user_id, emoji)` — toggleable, no duplicates

### 2.15 `notifications` (in-app)
| Column | Type | Constraints |
|---|---|---|
| id | BIGINT | PK |
| user_id | BIGINT | FK → users, ON DELETE CASCADE |
| type | VARCHAR(50) | `'friend_request'`, `'friend_accepted'`, `'room_invite'`, `'room_activity'`, `'video_ready'`, `'deletion_failed'` |
| title | VARCHAR(200) | NOT NULL |
| body | VARCHAR(500) | NULL |
| payload | JSON | NULL — deep-link data (**never private video URLs or credentials**) |
| is_read | BOOLEAN | default `FALSE` |
| read_at | DATETIME | NULL |
| created_at | DATETIME | auto |

**Indexes:** `INDEX(user_id, is_read, created_at)`

### 2.16 `deletion_jobs`
| Column | Type | Constraints |
|---|---|---|
| id | BIGINT | PK |
| target_type | ENUM('video','room','account','storage_file') | NOT NULL |
| target_id | BIGINT | NOT NULL — polymorphic (no FK) |
| status | ENUM('pending','deleting','verified','failed') | default `'pending'` |
| attempts | INT | default `0` |
| max_attempts | INT | default `5` |
| next_retry_at | DATETIME | NULL — exponential backoff |
| last_error | TEXT | NULL |
| requested_by | BIGINT | FK → users, NULL |
| created_at / updated_at | DATETIME | auto |

**Indexes:** `INDEX(status, next_retry_at)`, `INDEX(target_type, target_id)`

### 2.17 `audit_logs` (append-only)
| Column | Type | Constraints |
|---|---|---|
| id | BIGINT | PK |
| actor_id | BIGINT | FK → users, NULL — NULL = system |
| action | VARCHAR(100) | e.g. `'video.deletion_requested'`, `'storage.oauth_connected'` |
| target_type | VARCHAR(50) | `'user'`, `'room'`, `'video'`, `'storage'`, `'settings'` |
| target_id | BIGINT | NULL |
| details | JSON | NULL |
| ip_address | VARCHAR(45) | NULL |
| created_at | DATETIME | auto |

**Indexes:** `INDEX(created_at)`, `INDEX(actor_id)`, `INDEX(target_type, target_id)`
**Rule:** never updated or deleted (application guarantee).

> ⚠️ **Secrets are NOT stored in any table.** The TeraBox OAuth client secret lives only in `.env`; access/refresh tokens are **Fernet-encrypted at rest** (key derived from `DJANGO_SECRET_KEY`); DB/Redis passwords and the Django secret key live only in `.env` — never web-editable, never returned by any API.

---

## 3. Relationship Summary

| Relationship | Type | Key guarantee |
|---|---|---|
| users ↔ user_profiles | 1:1 | one profile per user |
| users ↔ friendships | M:N | one row per pair (`CHECK a<b`) |
| users ↔ friend_requests | M:N | no duplicate pending request |
| users ↔ blocked_users | M:N | no duplicate block |
| users ↔ watch_rooms | 1:N (owner) | creator = owner = full control |
| watch_rooms ↔ room_members | M:N | unique membership |
| watch_rooms ↔ room_invitations | 1:N | unique tokens, expiry |
| users ↔ videos | 1:N (owner) | quota/permission checks before upload |
| videos ↔ video_uploads | 1:1 (active) | resumable upload bookkeeping, URI server-side only |
| videos ↔ compression_jobs | 1:N | retryable, duplicate-guarded |
| videos ↔ storage_files | 1:N | unique provider file IDs, per-role rows; pointers on videos set post-verification |
| videos ↔ deletion_jobs | polymorphic 1:N | retries until all cloud deletes verified |
| chat_messages ↔ chat_reactions | 1:N | unique (message, user, emoji) |
| users ↔ notifications | 1:N | never contains video URLs/credentials |
| all entities → audit_logs | polymorphic | append-only trail |

---

## 4. Integrity & Performance Rules

1. **All FKs explicit** with deliberate `on_delete`: CASCADE for owned children (profile, members, messages), SET NULL for optional pointers (video file pointers), RESTRICT where files referenced elsewhere must survive.
2. **Every FK indexed** plus composite indexes on hot queries (`chat_messages(room_id, created_at)`, `notifications(user_id, is_read, created_at)`, `videos(owner_id, upload_status)`).
3. **Duplicates prevented at DB level**: unique constraints on friend requests, friendships, memberships, invitations, reactions, provider file IDs, FCM tokens.
4. **Status machines enforced in code + DB enums**: uploads flow `none → uploading → uploaded`; processing `none → queued → processing → ready`; deletion `pending → deleting → verified` only after verified cloud deletion.
5. **Soft-delete for chat** (`is_deleted`) so UI can hide immediately while metadata persists per policy.
6. **Derived, not stored:** storage usage = `SUM(storage_files.size_bytes)` grouped by owner + provider quota from the storage API.
7. Schema created via Django migrations (first migration in Phase 1; feature tables as their phase lands); this document is the authoritative design reference.
