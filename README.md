# 🎬 Watch Party

A private, real-time **Watch Party** app where friends in different locations watch uploaded videos together in sync with full audio, live chat, scheduled start timers, and stream-started notifications.

---

## Core Features

- **Mobile / Device Video Upload (Admin only)**: Room `owner`, `host`, or `moderator` picks a video from their device and uploads it directly to the room (`MP4`, `MOV`, `MKV`, `WEBM`).
- **Synced Video & Audio Playback**: All devices in the room automatically stream the uploaded video with audio and stay synchronized via server playback state and 2-second heartbeat polling.
- **Admin Playback Controls**: Only room admins (`owner`, `host`, `moderator`) can Play, Pause, seek (`-10m`, `-30s`, `+30s`, `+10m`, or scrubber), switch videos, or delete videos.
- **Scheduled Start Timer & Notifications**: Admins can upload & play immediately or set a future **Schedule Date & Time** countdown. When the stream starts, all active room members receive a `stream_started` notification with a **Join** button.
- **Live Room Chat & Moderation**: Real-time room chat, emoji reactions, member list, kick/ban controls, and room invite codes.

---

## Tech Stack

| Layer | Technology |
|---|---|
| Backend | PHP 8.2+ & **Laravel 12** (JSON API + Sanctum Bearer auth) |
| Database | MySQL 8 (or SQLite for local testing) |
| Cache / Queues | Redis (or database driver) |
| Storage | **LocalStorage** (ready out-of-the-box), modular `StorageProviderInterface` (Google Drive / TeraBox stubs) |
| Frontend | **Flutter (Dart)** — Android, iOS, Windows, Web |
| Video Player | `video_player` with authenticated HTTP `Range` streaming |

---

## Repository Layout

```text
Watch-Party/
├── backend/         # Laravel 12 API (Sanctum, Playback sync, Video upload/stream, Notifications)
├── frontend/        # Flutter app (Room player, Mobile upload, Chat, Notifications, Admin)
├── scripts/         # Windows setup helpers
├── docs/            # Architecture & status docs
└── private_media/   # Local video storage directory (git-ignored)
```

---

## Quick Start (Local Development)

### 1. Backend (`backend/`)
```powershell
cd backend
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate
php artisan test
php artisan serve --host=0.0.0.0 --port=8000
```

### 2. Frontend (`frontend/`)
```powershell
cd frontend
flutter pub get
flutter analyze
flutter test
# Point to your local machine IP or 10.0.2.2 (Android emulator):
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000
```

---

## Moving to Live / Production

### 1. Server Requirements (Ubuntu VPS)
- **PHP 8.2+**, **Composer**, **Nginx**, **MySQL 8**, **Redis**
- **Domain + HTTPS (SSL)** via Let's Encrypt / Certbot (required by mobile OSes in production)
- Sufficient disk space for uploaded videos (if using `LocalStorage`)

### 2. Backend Production Configuration
1. Clone the repository and install dependencies:
   ```bash
   cd backend
   composer install --no-dev --optimize-autoloader
   cp .env.example .env
   php artisan key:generate
   ```
2. Update `backend/.env`:
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - `APP_URL=https://api.yourdomain.com`
   - `DB_CONNECTION=mysql` (with your production MySQL credentials)
   - `CACHE_STORE=redis` and `QUEUE_CONNECTION=redis`
3. Run migrations:
   ```bash
   php artisan migrate --force
   ```
4. Increase upload limits for mobile video uploads:
   - **`php.ini`**: `upload_max_filesize = 2G`, `post_max_size = 2G`, `max_execution_time = 300`
   - **Nginx**: `client_max_body_size 2G;`

### 3. Build Release Mobile App (`frontend/`)
```bash
cd frontend
flutter pub get
flutter build apk --release --dart-define=API_BASE_URL=https://api.yourdomain.com
```
The release APK will be generated at `frontend/build/app/outputs/flutter-apk/app-release.apk`.

---

## Google Drive Storage (Optional)

`LocalStorage` is active and ready by default. If you later wire up `GoogleDriveStorage` (`backend/app/Services/Storage/GoogleDriveStorage.php`) for live Google Drive API v3 calls, you will need from [Google Cloud Console](https://console.cloud.google.com/):
1. Enable the **Google Drive API**.
2. Configure the **OAuth consent screen** (External, add your Gmail as a Test User, scope `https://www.googleapis.com/auth/drive.file`).
3. Create an **OAuth 2.0 Client ID** (Web application) and exchange it (e.g. via OAuth 2.0 Playground) for a **Refresh Token**.
4. Store `client_id`, `client_secret`, and `refresh_token` securely in your server environment / Admin Storage Settings (never commit secrets to Git).
