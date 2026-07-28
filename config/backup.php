<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Backup encryption passphrase
    |--------------------------------------------------------------------------
    |
    | Used by gpg --symmetric (AES256) for both scheduled R2 uploads and
    | manual admin downloads. Set via BACKUP_ENCRYPTION_PASSPHRASE (Fly secret
    | in production; .env locally — never commit the value).
    |
    */

    'encryption_passphrase' => env('BACKUP_ENCRYPTION_PASSPHRASE'),

];
