<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Vault\Http\Controllers\RevealCredentialController;

/*
|--------------------------------------------------------------------------
| Vault module routes
|--------------------------------------------------------------------------
|
| Mounted at /api/v1 by VaultServiceProvider. Middleware order is a security
| property and is declared here rather than in a controller constructor so it
| is visible in one place and cannot be skipped by a subclass.
|
|   throttle  — before auth, so unauthenticated floods cost us no database work
|   auth      — Sanctum SPA token
|   session.* — idle (15 min) and absolute (8 h) lifetime enforcement
|   mfa       — a password-only partial session may not reach this route
|
*/

Route::middleware(['auth:sanctum', 'session.idle', 'session.absolute', 'mfa.verified'])
    ->prefix('assets/{asset}')
    ->whereUuid('asset')
    ->group(function (): void {
        Route::get('credentials/{credential}/reveal', RevealCredentialController::class)
            ->whereUuid('credential')
            ->middleware('throttle:credential-reveal')
            ->name('vault.credentials.reveal');
    });
