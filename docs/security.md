# Security Design — Watch Party

Security is a first-class requirement. This document maps every master-prompt security requirement to its implementation.

---

## 1. Authentication & Accounts

| Requirement | Implementation |
|---|---|
| Secure password hashing | Django's default **PBKDF2 (Argon2 optional)** — never stored in plaintext, never logged |
| Registration control | **Admin-created accounts only** — public registration endpoints return 403; accounts are minted in the web admin panel |
| Credential delivery | Generated **temporary password** shown once to the admin, sent via `wa.me` pre-filled message; `must_change_password=True` forces a new password on first login |
| Email verification | Configurable (`EMAIL_VERIFICATION_ENABLED`, default OFF in dev); admin-created users are pre-verified |
| Forgot/reset password | Django `PasswordReset` flow via email; single-use, time-limited tokens |
| Secure logout | Server-side session invalidation (`flush()`), not just cookie removal |
| Session management | Database/signed-cookie sessions with expiry, `SESSION_COOKIE_AGE`, rotate on login/password change |

**Session cookie flags (prod):** `SESSION_COOKIE_SECURE=True`, `CSRF_COOKIE_SECURE=True`, `SESSION_COOKIE_HTTPONLY=True`, `SESSION_COOKIE_SAMESITE='Lax'`.

## 2. Authorization & IDOR Prevention

- Every object access goes through a **ownership/permission check in the view or serializer** — never trust an ID from the client (`?id=` manipulation returns **404/403**, never data).
- Room access requires **active membership**; private rooms also require invitation/password.
- Moderator-only actions (kick, ban, delete others' messages) checked explicitly by role.
- Admin panel gated by `role='admin'` (+ Django `is_staff` fallback) — enforced in a decorator/mixin on **every** admin view, not just the menu.
- Websocket consumers re-verify membership **on connect and on every kick/ban event** (socket is closed immediately).

## 3. Injection & Output Safety

| Threat | Defense |
|---|---|
| SQL injection | 100% ORM usage; raw SQL only via `params=` escaping (ideally never) |
| XSS | Django serves **JSON only** (no server-rendered HTML); Flutter escapes all text widgets; any future served page uses CSP + no inline handlers |
| CSRF | Django CSRF middleware on all POST/PUT/DELETE + `CSRF_TRUSTED_ORIGINS`; DRF session-authenticated writes require token |
| Clickjacking | `X-Frame-Options=DENY` / `frame-ancestors 'none'` (except YouTube iframe on the watch page, which uses `frame-ancestors` scoped to self) |

## 4. Input & File Validation

- **DRF serializers** validate every field (type, length, range) before anything touches the DB.
- **File upload validation:** extension whitelist (`.mp4/.webm/.mkv/.mov`), MIME sniffing, `MAX_UPLOAD_SIZE_BYTES`, available-storage gate (TeraBox quota + per-user limits), UUID temp filenames (no user-controlled paths on disk), sanitized filename for display only, FFprobe media validation before processing.
- `ffprobe` inspects the file server-side — corrupt/non-media files are rejected before compression.
- **Never** execute, transcode, or serve anything from a user-controlled path.

## 5. WebSocket Security

1. Connect requires a **valid authenticated session** (cookie) — anonymous connections are closed.
2. **Origin header** checked against `CSRF_TRUSTED_ORIGINS`/allowed hosts (prevents cross-site WS hijacking).
3. Room authorization on connect + re-authorization on membership changes.
4. Message payloads validated server-side (types, lengths, rate limits) — a malicious client cannot inject arbitrary state because **clients send intents only**; the server computes authoritative state.

## 6. Rate Limiting

- **DRF throttling:** anonymous auth endpoints (login/reset) — e.g. 10/min per IP; authenticated API — e.g. 120/min per user; upload-init — e.g. 10/hour per user.
- **WebSocket:** max messages/sec per connection (chat flood protection) with automatic close on abuse.
- Login failures tracked → account locks out temporarily after repeated failures (Django `django-axes`-style logic implemented simply in-app, or session-based counter).

## 7. Secrets & Configuration

- All secrets read from **`.env`** via `python-decouple` — `.env` is **git-ignored**, only `.env.example` is committed.
- **No secret ever appears** in templates, frontend JS, API responses, or logs.
- Cloud/OAuth credentials are **server-side only**: the TeraBox client secret lives in `.env`, and OAuth **tokens are Fernet-encrypted at rest** (key derived from `DJANGO_SECRET_KEY`). The Flutter app never sees tokens, secrets, or raw provider file IDs — playback goes through our authorized streaming endpoint.
- Separate `config/base.py`, `config/dev.py`, `config/prod.py` so production hardening flags are explicit.

## 8. Transport & Network

- **HTTPS everywhere** in production (Nginx + Let's Encrypt certbot); HTTP→HTTPS redirect; HSTS enabled.
- **MySQL bound to `127.0.0.1`**, **Redis bound to `127.0.0.1`** — never public.
- **UFW firewall:** only ports 22 (ideally key-only SSH), 80, 443 open.
- App data directory permissions `750`/`640` — **never `0777`**.

## 9. CORS

- `django-cors-headers` configured with an **explicit allowlist** from env (`DJANGO_CSRF_TRUSTED_ORIGINS`) — never `*` in production.
- Same-origin by design (Nginx serves app + API from one domain), CORS only opened if a separate frontend domain is ever added.

## 10. Cloud Storage Security

- **Private by default:** all files live in the private `WatchParty/` folder structure on TeraBox (official API only); **no public share links ever** — nothing is "anyone with the link".
- **Provider file IDs are never accepted from the app** — playback resolves IDs from our database only, after verifying authentication **and room membership on every request**.
- **Resumable upload session URIs stay server-side** (stored in `video_uploads`, never exposed).
- Storage thresholds (`.env`) block uploads before the TeraBox account fills up, with a clear user-facing message.
- OAuth `state` parameter verified on callback; exact redirect-URI allowlist; token revocation (`invalid_grant`) detected → connection marked revoked + admin notified.

## 11. Audit Logging

Every sensitive action writes to `audit_logs` (append-only) and/or `user_activity`:

- admin: user create, password reset, quota change, settings change, room close, video delete, job retry
- user: login/logout, friend request, room create/join, upload, delete
- system: compression success/failure, deletion task retries

Recorded: actor, action, target, IP, user-agent, timestamp. Viewing restricted to admins via the web panel → **Logs** page.

## 12. Infrastructure Hardening Checklist

- [ ] MySQL: dedicated low-privilege user (`wp_app`), strong password, `127.0.0.1` bind, no remote root
- [ ] Redis: `bind 127.0.0.1`, `requirepass` (or unix socket), no public exposure
- [ ] Nginx: TLS only (A-grade config), security headers (`X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`)
- [ ] Systemd services run as non-root user `www`/`watchparty`
- [ ] `.env` file permissions `600`; never committed (`.gitignore`)
- [ ] Backups: `mysqldump` + private media copy — documented retention limits
- [ ] FFmpeg temp files in private dir with restrictive permissions, cleaned after jobs
- [ ] Dependencies pinned with upper bounds in `requirements.txt`; updated deliberately
- [ ] No `DEBUG=True` in production (`config/prod.py` asserts it)
- [ ] Django `SECURE_SSL_REDIRECT`, `SECURE_HSTS_SECONDS`, `SECURE_CONTENT_TYPE_NOSNIFF` in prod

## 13. Requirement → Control Matrix

| Master-prompt requirement | Where implemented |
|---|---|
| Password hashing | §1 Django auth |
| CSRF / XSS / SQLi | §3 |
| IDOR prevention | §2 |
| Input validation | §4 (DRF serializers) |
| File upload validation + size limits | §4 |
| AuthN/AuthZ | §1, §2 |
| WebSocket authorization | §5 |
| Rate limiting | §6 |
| Secure session cookies | §1 |
| HTTPS | §8 |
| Environment secrets | §7 |
| Secure CORS | §9 |
| Private storage (TeraBox official API, no public links) | §10 |
| Audit logging | §11 |
| No public MySQL/Redis, no 0777, no committed `.env` | §8, §12 |
