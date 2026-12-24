<?php

return [
    // Matikan seluruh pencatatan tanpa menyentuh fitur lain.
    'enabled' => env('ANALYTICS_ENABLED', true),

    // Retensi event mentah (hari). Dijalankan harian oleh `analytics:prune`.
    'retention_days' => (int) env('ANALYTICS_RETENTION_DAYS', 400),

    // Session = rangkaian aktivitas satu visitor dengan jeda < session_minutes.
    'session_minutes' => 30,

    'visitor_cookie' => 'ob_vid',
    'session_cookie' => 'ob_sid',
    'visitor_cookie_days' => 180,

    // Prefix path yang tidak pernah dihitung sebagai traffic publik.
    'ignored_prefixes' => ['admin', 'analytics', 'payment', 'midtrans', 'api', 'up', 'storage', 'login', 'register', 'logout', 'password', 'email', 'verify-email', 'forgot-password', 'reset-password'],
];
