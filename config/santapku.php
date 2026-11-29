<?php

return [
    'fcm_enabled' => env('FCM_ENABLED', false),

    'notification_retention_days' => (int) env('NOTIFICATION_RETENTION_DAYS', 30),
];
