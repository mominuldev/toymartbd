<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            // Not served (P9 security review): private originals, certificates and expense
            // receipts leave only through authorised controllers. Laravel's signed /storage/{path}
            // GET + PUT routes would be unused attack surface.
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

        // Files customers send in the inbox (INBOX_INBOUND_DISK=inbox_r2): a PRIVATE Cloudflare R2 bucket,
        // its own, with no public access and a key scoped to it (docs/ops/DEPLOYMENT.md). Staff
        // read it through the admin API only. Needs league/flysystem-aws-s3-v3. Errors throw, so
        // a failed save or delete is retried, never taken for success. Checksums only when the
        // operation requires them: newer AWS SDKs add ones an S3-compatible store may refuse.
        'inbox_r2' => [
            'driver' => 's3',
            'key' => env('INBOX_R2_ACCESS_KEY_ID'),
            'secret' => env('INBOX_R2_SECRET_ACCESS_KEY'),
            'region' => 'auto',
            'bucket' => env('INBOX_R2_BUCKET'),
            'endpoint' => env('INBOX_R2_ENDPOINT'),
            'use_path_style_endpoint' => true,
            'request_checksum_calculation' => 'when_required',
            'response_checksum_validation' => 'when_required',
            'throw' => true,
            'report' => false,
        ],

        // Encrypted backup archives (php artisan toymart:backup). Local default for
        // development; outside storage/app/private so a backup never contains itself.
        'backups' => [
            'driver' => 'local',
            'root' => storage_path('app/backups'),
            'throw' => true,
            'report' => false,
        ],

        // Off-host production target (any S3-compatible store: AWS, R2, B2, Wasabi).
        // Needs league/flysystem-aws-s3-v3 on the host — see docs/ops/backup-and-restore.md.
        // Use a dedicated bucket with versioning on and a key scoped to that bucket only.
        'backups_s3' => [
            'driver' => 's3',
            'key' => env('BACKUP_S3_KEY'),
            'secret' => env('BACKUP_S3_SECRET'),
            'region' => env('BACKUP_S3_REGION', 'auto'),
            'bucket' => env('BACKUP_S3_BUCKET'),
            'endpoint' => env('BACKUP_S3_ENDPOINT'),
            'use_path_style_endpoint' => (bool) env('BACKUP_S3_PATH_STYLE', false),
            'root' => 'toymartbd',
            'throw' => true,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
