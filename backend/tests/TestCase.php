<?php

declare(strict_types=1);

namespace Tests;

use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Modules\Vault\Contracts\KeyManagementService;
use Modules\Vault\Tests\Doubles\InMemoryKeyManagementService;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tests run against the real encryption code path with a local KEK. Only the KMS is
        // substituted, so the envelope scheme, the AAD binding and the tag verification are all
        // genuinely exercised — a mocked encryption service would test nothing.
        $this->app->singleton(KeyManagementService::class, InMemoryKeyManagementService::class);

        // Authorization is permission-driven, so the matrix must exist before any policy runs.
        $this->seed(RolePermissionSeeder::class);
    }
}
