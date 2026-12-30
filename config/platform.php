<?php
return [
    'owner_email' => env('FEESYNC_OWNER_EMAIL'),
    'demo' => env('FEESYNC_DEMO', false),
    'preview' => env('FEESYNC_PREVIEW', false),
    'backup_dir' => env('FEESYNC_BACKUP_DIR'),
    'backup_key' => env('FEESYNC_BACKUP_KEY'),
    'dump' => env('FEESYNC_MYSQLDUMP','mysqldump'),
    'mysql' => env('FEESYNC_MYSQL','mysql'),
];
