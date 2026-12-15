<?php

return [
    'email_verification_enabled' => (bool) env('EMAIL_VERIFICATION_ENABLED', false),
    'room_default_max_members' => (int) env('ROOM_DEFAULT_MAX_MEMBERS', 10),
    'storage_user_quota_bytes' => (int) env('STORAGE_USER_QUOTA_BYTES', 5368709120),
    'max_upload_size_bytes' => (int) env('MAX_UPLOAD_SIZE_BYTES', 2147483648),
];
