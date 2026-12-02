<?php

return [

    /*
    | 32-byte key, base64-encoded, used for libsodium secretstream encryption.
    | Generate with: php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'
    | Keep a copy outside the server: without it, backups cannot be restored.
    | Deliberately separate from APP_KEY so rotating one never strands the other.
    */
    'key' => env('BACKUP_KEY'),

    // Daily run time (server timezone) for the scheduled backup.
    'at' => env('BACKUP_AT', '02:30'),

    // Number of most recent backups kept on the backups disk.
    'keep' => (int) env('BACKUP_KEEP', 14),

    // Ephemeral or credential-bearing tables that are never backed up.
    'exclude_tables' => [
        'cache',
        'cache_locks',
        'failed_jobs',
        'job_batches',
        'jobs',
        'migrations',
        'password_reset_tokens',
        'sessions',
    ],

];
