<?php

return [
    'email_verification_enabled' => (bool) env('EMAIL_VERIFICATION_ENABLED', false),
    'room_default_max_members' => (int) env('ROOM_DEFAULT_MAX_MEMBERS', 10),
    'storage_user_quota_bytes' => (int) env('STORAGE_USER_QUOTA_BYTES', 16106127360),
    'max_upload_size_bytes' => (int) env('MAX_UPLOAD_SIZE_BYTES', 3221225472),
    'video_history_cap_bytes' => (int) env('VIDEO_HISTORY_CAP_BYTES', 10737418240), // 10 GiB history cap
    'video_max_height' => (int) env('VIDEO_MAX_HEIGHT', 720),
    'video_crf' => (int) env('VIDEO_CRF', 24),
    'video_preset' => (string) env('VIDEO_PRESET', 'medium'),
    'keep_originals' => (bool) env('KEEP_ORIGINALS', false),
    'ffmpeg_bin' => (string) env('FFMPEG_BIN', 'ffmpeg'),
    'ffprobe_bin' => (string) env('FFPROBE_BIN', 'ffprobe'),
    'fcm_enabled' => (bool) env('FCM_ENABLED', false),
    'storage_backend' => (string) env('STORAGE_BACKEND', 'terabox'),
    'storage_local_root' => (string) env('STORAGE_LOCAL_ROOT', storage_path('app/private_media')),
    'google_credentials_path' => (string) env('GOOGLE_DRIVE_CREDENTIALS_PATH', storage_path('app/google/credentials.json')),
    'google_root_folder_id' => env('GOOGLE_DRIVE_ROOT_FOLDER_ID', '1OHsBZr4VTgT63nkAxLDADXHXCP7ehmnK'),
    'api_signature_required' => (bool) env('API_SIGNATURE_REQUIRED', true),
    'api_signing_secret' => (string) env('API_SIGNING_SECRET', ''),
    'api_signature_window_seconds' => (int) env('API_SIGNATURE_WINDOW_SECONDS', 60),
    'signed_url_ttl_seconds' => (int) env('SIGNED_URL_TTL_SECONDS', 1800),
];
