<?php

return [
    'email_verification_enabled' => (bool) env('EMAIL_VERIFICATION_ENABLED', false),
    'room_default_max_members' => (int) env('ROOM_DEFAULT_MAX_MEMBERS', 10),
];
