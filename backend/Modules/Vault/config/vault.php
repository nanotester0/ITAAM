<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Key management
    |--------------------------------------------------------------------------
    |
    | The driver selects one of the adapters registered in VaultServiceProvider.
    | No credentials appear here: every adapter authenticates with the workload's
    | ambient identity (IAM role, managed identity, Kubernetes ServiceAccount).
    |
    */

    'kms' => [
        'driver' => env('VAULT_KMS_DRIVER', 'aws'),
        'key_arn' => env('VAULT_KMS_KEY_ARN'),
        'active_kek_version' => env('VAULT_KEK_VERSION', 'v1'),
        'vault_address' => env('VAULT_HASHICORP_ADDR'),
        'transit_key_name' => env('VAULT_TRANSIT_KEY_NAME', 'itaam-kek'),
        'kubernetes_role' => env('VAULT_KUBERNETES_ROLE', 'itaam-api'),
        'service_account_token_path' => '/var/run/secrets/kubernetes.io/serviceaccount/token',
    ],

    /*
    |--------------------------------------------------------------------------
    | Key rotation
    |--------------------------------------------------------------------------
    |
    | Re-wrapping never decrypts a credential: it unwraps the DEK under the old
    | KEK and re-wraps it under the new one. Batch size bounds how long a single
    | queued job holds rows, so rotation runs without a maintenance window.
    |
    */

    'rotation' => [
        'rewrap_batch_size' => 500,
        'rewrap_queue' => 'maintenance',
    ],

];
