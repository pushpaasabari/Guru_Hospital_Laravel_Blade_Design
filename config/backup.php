<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Automated Daily Protected Database Backup Configuration
    |--------------------------------------------------------------------------
    |
    | Settings saved from Administration -> Database Backups override these
    | .env defaults when populated. Archive encryption passwords are encrypted
    | at rest using Laravel's application encryption key.
    |
    */

    'enabled' => filter_var(env('DB_BACKUP_ENABLED', true), FILTER_VALIDATE_BOOLEAN),

    'schedule_time' => env('DB_BACKUP_TIME', '02:00'),

    'schedule_timezone' => env('DB_BACKUP_TIMEZONE', 'Asia/Kolkata'),

    'local_directory' => storage_path('app/private/backups'),

    'filename_prefix' => env('DB_BACKUP_PREFIX', 'guru_hospital_db'),

    'local_retention_days' => (int) env('DB_BACKUP_LOCAL_RETENTION_DAYS', 14),

    'email_delivery_enabled' => filter_var(env('DB_BACKUP_EMAIL_ENABLED', true), FILTER_VALIDATE_BOOLEAN),

    'email_recipients' => env('DB_BACKUP_EMAIL_RECIPIENTS', ''),

    'max_restore_upload_kb' => (int) env('DB_BACKUP_MAX_RESTORE_UPLOAD_KB', 102400),
];
