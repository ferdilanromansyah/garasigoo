<?php

return [
    // 32-byte AES-256 key (hex or base64 or raw passphrase hashed via SHA-256)
    'encryption_key' => env('CREDIT_APP_ENC_KEY', 'garasigo-vault-key-2026-precision-velocity-32b'),
    'min_age' => (int)env('CREDIT_MIN_AGE', 21),
    'rejected_retention_days' => (int)env('CREDIT_REJECTED_RETENTION_DAYS', 30),
    'max_file_size' => 2 * 1024 * 1024, // 2 MB
    'storage_dir' => dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'credit-docs',
];
