# Hosting & Costs — ₹0 Target

> **Rules:** no paid services or dependencies without asking · no credit card required for development · no automatic billing/upgrades · no artificial keep-alive tricks · free-tier limits documented honestly.

---

## 1. Development (Phase 1–11): $0 / ₹0

Runs entirely on your existing Windows machine — no cloud account, no card:

| Component | Cost | Notes |
|---|---|---|
| Python, Django, DRF, Channels, Celery | free | open source |
| MySQL Community Edition, Redis | free | local install |
| FFmpeg / FFprobe | free | local install |
| TeraBox official API | free | one dedicated TeraBox account (1 TB personal); official API access confirmed in Phase 2 |
| Firebase Cloud Messaging | free | feature-flagged until you create a Firebase project |
| Flutter SDK + Dart | free | open source; Android build tools free |

**Ubuntu deployment** targets the same stack (exact commands in `docs/deployment-ubuntu.md`).

## 2. Free hosting — honest assessment

**Do not assume any provider is available.** Candidates are evaluated in Phase 11; realistic constraints:

| Concern | Reality on free tiers |
|---|---|
| Full stack (MySQL + Redis + Celery + Daphne + FFmpeg) | Rarely all offered free together; managed DBs are usually paid |
| Sleep-on-idle | Common → cold starts; we will NOT use keep-alive tricks to evade this |
| CPU for FFmpeg | Small; 720p compression of long videos can be very slow (concurrency already capped at 1) |
| **Bandwidth (the big one)** | Playback is **proxied through our server** (TeraBox → server → viewer). 720p ≈ 0.7–1.5 GB per viewer-hour. Free tiers typically allow ~10–100 GB/month → roughly **10–100 viewing-hours/month total**, multiplied down by concurrent viewers |
| Disk for temp worker files | Small/ephemeral; temp downloads must be cleaned after every job |
| TeraBox API rate limits | to be confirmed in Phase 2; retry/backoff implemented; not under our control |

### If free hosting cannot support reliable video processing or simultaneous playback
**We explain the limitation first** (with measured numbers from Phase 9/11) and only discuss options — including paid VPS — **after you approve**. Nothing paid is ever enabled automatically.

## 3. TeraBox storage limits (not a dedicated video CDN)

- **1 TB personal** tier — but official **API access for that account must be confirmed in Phase 2**; API use of the personal quota is not contractually guaranteed until then.
- Official **API quotas / rate limits** apply (documented in Phase 2) → retry/backoff implemented.
- No durability SLA; single-account single-point-of-failure → documented, with deletion audit + DB metadata as our own records.
- Upload gate blocks new uploads with a clear message when available storage drops below the configured threshold (`.env`).

## 4. Possible costs & how we avoid them

| Risk | Cost | Our mitigation |
|---|---|---|
| TeraBox storage exceeded | $0 (uploads blocked) | thresholds + clear user message; never auto-buys |
| Free host overage | varies | stay within quotas; honest limits doc; no auto-upgrade |
| TeraBox API access | $0 | official personal-tier API; no paid plan enabled without approval |
| FCM | $0 | free tier |
| Domain (optional) | ~₹800/yr | optional; IP + self-signed/localhost acceptable for dev |
| Anything else | — | **asked before enabling, never automatic** |

## 5. Backup & retention (documented limitations)

- **MySQL:** nightly `mysqldump` (script provided Phase 11) — retention is our own discipline (e.g., 7 days local).
- **Temp worker files:** deleted after every job; never a backup source.
- **TeraBox files:** owned by the dedicated TeraBox account — backed up only by TeraBox's own (non-guaranteed) redundancy; **we do not create a second copy** (would double storage use). Account suspension/revocation = data loss risk, documented.
- **Metadata (MySQL)** is the source of truth for ownership, statuses, deletion audit.
