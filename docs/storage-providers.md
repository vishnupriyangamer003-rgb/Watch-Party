# Storage Providers — TeraBox First (Official API Only), Abstraction Always

The application never hardcodes a provider into video/playback logic. All storage operations go through one interface; the active provider is selected by `STORAGE_BACKEND` in `.env` (default: `terabox`).

> 🔒 **Phase 2 gate:** `TeraBoxStorage` is written **only after** the official TeraBox Open Platform documentation is confirmed (all 10 requirements in §3 below). If official API access is unavailable → integration **stops and reports the limitation**. No unofficial endpoints, no scraping, no cookie auth, no silent provider substitution — ever.

---

## 1. Package layout (master prompt §3)

```
storage/                  # plain Python package (NOT a Django app — no models here)
├── base.py               # StorageProvider ABC + dataclasses (FileMeta, UsageInfo, StreamResponse)
├── terabox.py            # TeraBoxStorage — the ONLY file that talks to TeraBox
├── storage_factory.py    # get_storage_provider() — reads STORAGE_BACKEND
└── exceptions.py         # StorageError hierarchy
```

`videos/`, `playback/` and `dashboard/` import **only** `storage.storage_factory` — never `terabox.py` directly, never any TeraBox SDK/HTTP details.

### 1.1 `base.py` — the interface (exactly the 8 methods of master prompt §3)

```python
class StorageProvider(ABC):
    """All providers implement this. No credentials ever leave the backend."""

    @abstractmethod
    def upload_file(self, local_path, name, mime_type, parent_id=None) -> FileMeta: ...

    @abstractmethod
    def upload_resumable(self, local_path, name, mime_type, session=None,
                         progress_cb=None) -> FileMeta:
        """Large-file upload; `session` resumes an interrupted transfer."""

    @abstractmethod
    def get_file_metadata(self, file_id) -> FileMeta | None: ...

    @abstractmethod
    def download_file(self, file_id, local_path) -> None: ...

    @abstractmethod
    def stream_file(self, file_id, range_header: str | None) -> StreamResponse:
        """Authorized streaming for the playback proxy (HTTP Range / 206 support)."""

    @abstractmethod
    def delete_file(self, file_id) -> bool:
        """Delete permanently. Already-missing file = success (True)."""

    @abstractmethod
    def verify_file(self, file_id, expected_size=None, expected_mime=None) -> bool:
        """Post-upload / post-delete verification (metadata + size match)."""

    @abstractmethod
    def get_storage_usage(self) -> UsageInfo:
        """total / used / available bytes (provider quota + DB-computed usage)."""
```

### 1.2 `exceptions.py`

`StorageError` (base) → `StorageAuthError` (token expired/revoked) · `StorageQuotaError` (space or rate) · `StorageNotFound` · `StorageRateLimited` (429/backoff) · `StorageVerificationError` · `StorageDeletionError` · `StorageUnsupportedError` (feature the official API lacks — surfaces the Phase 2/8 stop-and-report path).

### 1.3 `storage_factory.py`

`get_storage_provider() -> StorageProvider` reads `STORAGE_BACKEND` (`terabox` | `local`) — **one import site**.

## 2. `TeraBoxStorage` (first implementation)

**Dependencies:** HTTP client confirmed in Phase 2 (likely `requests` — added to `requirements.txt` only then). No unofficial SDKs.

### Connection & authorization (to be finalized from official docs)
- One dedicated TeraBox account (1 TB personal) is the storage owner.
- Official OAuth/authorization flow only, as documented by TeraBox → one long-lived credential.
- Access/refresh tokens stored **Fernet-encrypted** in the database (key derived from `DJANGO_SECRET_KEY`); client secret only in `.env`. **Never** in the Flutter app, logs, notifications, or Git.
- Connect via `python manage.py connect_terabox` (Phase 5) — users never type their TeraBox password into our app if the official flow uses a consent screen.
- Token lifecycle: auto-refresh on expiry · detect revocation → mark disconnected + notify admin · backoff on rate limits.

### Remote folder layout (master prompt §3)
```
WatchParty/
    originals/     ← uploaded originals (deleted after verified compression per retention policy)
    processed/     ← compressed MP4s (served for playback)
    temporary/     ← staging only, cleaned aggressively
```
File IDs + paths + sizes live in MySQL (`storage_files`), never file contents.

### Privacy rules (non-negotiable)
1. All files live inside the private `WatchParty/` folder structure — created by the app.
2. **No public share links ever** — nothing is "anyone with the link"; the official API's sharing features are not used for playback.
3. Raw provider file IDs are **never accepted from the Flutter app** — playback resolves IDs from our DB after membership checks.
4. The TeraBox account credentials/tokens never leave the server.

### Upload
- **Resumable upload** (`upload_resumable`) for videos; session handle stored in `video_uploads.resumable_uri` (server-side only).
- After upload: metadata verification (size matches, mime matches, path under `WatchParty/`) → `storage_files.verification_state = verified`.
- Storage gate before upload: available = provider quota − `SUM(storage_files.size_bytes)`; below `STORAGE_BLOCK_THRESHOLD` → reject with a clear user-facing message.

### Playback streaming
- `stream_file()` performs the **authorized server-side fetch** from TeraBox, forwarding the app's `Range` header and returning a chunked streaming response (`206`, `Content-Range`, `Accept-Ranges`, `Content-Length`).
- Memory stays flat: chunks are streamed, never buffered whole.
- **Feasibility caveat:** TeraBox is not a CDN; Range/seek behavior, throughput and concurrency must be *proven* in Phase 8 tests. If they cannot be made reliable, the limitation is reported — public links are never used as a fallback, and the server is never treated as an unlimited streaming pipe (bandwidth is measured and documented).

### Deletion
- `delete_file()` via the official API, then `verify_file()` (metadata lookup must fail) before `storage_files.deletion_state = deleted`. Missing object = success. Transient failures → `deletion_jobs` retry with backoff; unverifiable deletions stay `failed` with IDs preserved (§11).

## 3. Phase 2 verification checklist (official docs must answer all 10)

| # | Requirement | Where confirmed |
|---|---|---|
| 1 | Official TeraBox Open Platform exists and is reachable | official documentation URL |
| 2 | Personal free (1 TB) accounts can obtain API credentials | official docs / console |
| 3 | Authorization + refresh-token procedure documented | official docs |
| 4 | Upload + large-file/resumable upload supported | official docs |
| 5 | File listing + metadata retrieval supported | official docs |
| 6 | Private file download supported | official docs |
| 7 | Authorized streaming + HTTP Range supported | official docs (+ Phase 8 live test) |
| 8 | File deletion supported | official docs (+ live test) |
| 9 | Quotas and rate limits documented | official docs |
| 10 | This application use case is permitted | official terms |

**Result is recorded honestly in `docs/status.md`.** Failure of items 1–4 or 10 → TeraBox integration stops; options are discussed with the owner before anything else is attempted.

## 4. Alternative providers (documented, not implemented)

| Provider | Why consider later | Notes |
|---|---|---|
| Local private disk | dev/testing, zero dependency | already scaffolded (`private_media/` temp) |
| Cloudflare R2 / Backblaze B2 | S3-compatible, free tiers | would need an S3-style provider class |
| AWS S3 / Google Cloud Storage | mature, cheap at scale | paid — requires approval per project rules |
| Self-hosted MinIO | full control | runs on the same server (costs RAM) |

Adding any of them = one new class in `storage/` + env switch. **No application rewrite.**

## 5. Security rules (all providers)
1. Private by default; no anonymous access ever.
2. Unique object names/IDs; never user-controlled paths on disk (temp files are UUID-named).
3. Short-lived application authorization for playback; membership validated on **every** stream request.
4. Size/type/signature validation + per-user quota before upload.
5. Verification after every upload (metadata + size + checksum where available).
6. Deletion: permission check → `deleting` → delete each object → verify gone → retry transient failures → `verified` + audit. **Never claim "deleted" before verification.**
7. Failed compression never deletes the original.
