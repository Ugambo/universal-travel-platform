<?php

/*
| Encrypted backups (php artisan backup:run, scheduled daily by the scheduler).
| See docs/backup-restore.md.
*/
return [
    // Public keys that can decrypt the backups (age recipients "age1…" or SSH
    // public keys "ssh-ed25519 …"), comma-separated. The matching private keys
    // must NOT be stored on this server. Backups are refused without one.
    'recipients' => array_values(array_filter(array_map('trim', explode(',', (string) env('BACKUP_AGE_RECIPIENTS', ''))))),

    // Local directory for backup sets (Docker: the "backups" volume).
    'path' => env('BACKUP_PATH', storage_path('app/backups')),

    // Local backup sets older than this are deleted; the newest keep_min are always kept.
    'retention_days' => (int) env('BACKUP_RETENTION_DAYS', 14),
    'keep_min' => (int) env('BACKUP_KEEP_MIN', 3),

    // Filesystem disk that receives a copy of each set (e.g. "backups-s3").
    // Never pruned from here: use the bucket's lifecycle rules for retention.
    'offsite_disk' => env('BACKUP_OFFSITE_DISK') ?: null,

    // Also archive uploaded files (media and private customer documents) on local disks.
    'include_files' => (bool) env('BACKUP_INCLUDE_FILES', true),

    // Daily run time (application time zone) and the age after which monitoring reports
    // the last backup as overdue.
    'time' => env('BACKUP_TIME', '01:30'),
    'max_age_hours' => (int) env('BACKUP_MAX_AGE_HOURS', 26),

    // Seconds a single dump, archive or restore step may take.
    'timeout' => (int) env('BACKUP_TIMEOUT', 3600),
];
