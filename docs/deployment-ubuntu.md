# Deployment Guide — Ubuntu (fresh server)

> **Status:** Draft for Phase 1 (finalize & verify end-to-end in Phase 11).
> **Target:** any Ubuntu 24.04 LTS box (local machine, free host if suitable, or a VPS you approve) — see `docs/hosting-costs.md`.
> **Rule:** never create paid resources; never enable auto-upgrade of paid tiers.

---

## 0. Prerequisites

- Ubuntu 24.04 LTS server (VM), SSH access
- A domain name (recommended for HTTPS) or IP-only setup
- ~4 GB RAM minimum recommended (2 GB works with swap)

## 1. System packages

```bash
sudo apt update && sudo apt full-upgrade -y
sudo apt install -y python3 python3-venv python3-pip \
  mysql-server redis-server nginx ffmpeg \
  certbot python3-certbot-nginx ufw git
ffmpeg -version && ffprobe -version   # verify binaries
```

## 2. Firewall (never expose MySQL/Redis)

```bash
sudo ufw allow OpenSSH
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw enable
# MySQL and Redis stay bound to 127.0.0.1 — no rules for 3306/6379
```

## 3. MySQL setup

```sql
CREATE DATABASE watchparty CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'wp_app'@'127.0.0.1' IDENTIFIED BY '<strong-password>';
GRANT SELECT, INSERT, UPDATE, DELETE, ALTER, CREATE, REFERENCES, INDEX
  ON watchparty.* TO 'wp_app'@'127.0.0.1';
FLUSH PRIVILEGES;
```
- Confirm `bind-address = 127.0.0.1` in `/etc/mysql/mysql.conf.d/mysqld.cnf`.

## 4. Redis hardening

`/etc/redis/redis.conf`:
```
bind 127.0.0.1 ::1
requirepass <strong-password>
```
Then use `redis://:password@127.0.0.1:6379/0` in `.env`.

## 5. App setup

```bash
sudo useradd -r -m -d /opt/watchparty -s /bin/bash watchparty
sudo -u watchparty -i
cd /opt/watchparty
git clone <repo> . # or copy files
python3 -m venv .venv && source .venv/bin/activate
pip install -r requirements.txt
cp .env.example .env && nano .env      # fill secrets; chmod 600 .env
python manage.py migrate
python manage.py collectstatic --noinput
python manage.py createsuperuser        # bootstrap admin (role=admin)
```

## 6. Systemd services (run as non-root `watchparty`)

**`/etc/systemd/system/watchparty-daphne.service`**
```ini
[Unit]
Description=Watch Party Daphne (ASGI)
After=network.target mysql.service redis-server.service

[Service]
User=watchparty
WorkingDirectory=/opt/watchparty
EnvironmentFile=/opt/watchparty/.env
ExecStart=/opt/watchparty/.venv/bin/daphne -b 127.0.0.1 -p 8001 config.asgi:application
Restart=on-failure

[Install]
WantedBy=multi-user.target
```

**`watchparty-celery.service`** — same pattern:
```
ExecStart=/opt/watchparty/.venv/bin/celery -A config worker -l info -Q compress,default
```
**`watchparty-celery-beat.service`**:
```
ExecStart=/opt/watchparty/.venv/bin/celery -A config beat -l info
```

```bash
sudo systemctl enable --now watchparty-daphne watchparty-celery watchparty-celery-beat
```

## 7. Nginx (static + reverse proxy + WebSocket)

```nginx
server {
    listen 80;
    server_name your.domain.tld;

    client_max_body_size 1g;            # matches MAX_UPLOAD_SIZE_BYTES
    location /static/ { alias /opt/watchparty/staticfiles/; expires 30d; }
    # private_media/ is TEMP worker files only — NEVER served (no alias here)

    location / {
        proxy_pass http://127.0.0.1:8001;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
    location /ws/ {
        proxy_pass http://127.0.0.1:8001;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_read_timeout 86400;       # keep WS alive
    }
}
```

## 8. HTTPS

```bash
sudo certbot --nginx -d your.domain.tld
# renewals auto via certbot.timer
```
Set in `.env` prod: `DJANGO_DEBUG=False`, secure cookie flags (see `docs/security.md` §12).

## 9. Backups (retention: manual — see hosting-costs.md)

```bash
# nightly cron (example)
mysqldump -u wp_app -p watchparty | gzip > /backups/db-$(date +%F).sql.gz
# private_media/ holds TEMP worker files only — cleaned per-job, never backed up
# keep last 7 days locally; copy off-server manually if desired
```

## 10. Verification checklist (Phase 11)

- [ ] Site loads over HTTPS, static files served by Nginx
- [ ] Register a new user → login → profile works
- [ ] TeraBox connected via official API (`manage.py connect_terabox` status shows Connected)
- [ ] WebSocket sync works through Nginx (`/ws/`)
- [ ] Upload → compression → playback end-to-end
- [ ] Deletion task completes and usage updates
- [ ] `mysql`/`redis` unreachable from outside; ports 3306/6379 closed externally
- [ ] Services restart on reboot (`systemctl is-enabled`)

## 11. Local development

**Windows:** Python 3.12 + MySQL + Memurai (Redis) + FFmpeg + Flutter SDK; `pip install -r requirements.txt` (PyMySQL is the default driver — no build tools needed); copy `.env.example` → `.env`; `manage.py migrate && manage.py runserver` + `celery -A config worker` + Daphne for WS testing; `flutter run` in `frontend/`.
**Ubuntu:** same commands as §5 without systemd/nginx.
Full commands live in `README.md`.
