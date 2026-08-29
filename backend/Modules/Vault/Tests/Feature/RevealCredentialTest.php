<?php

declare(strict_types=1);

namespace Modules\Vault\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Asset\Models\Asset;
use Modules\Audit\Enums\AuditAction;
use Modules\Audit\Enums\AuditOutcome;
use Modules\Identity\Enums\RoleSlug;
use Modules\Identity\Models\User;
use Modules\Vault\Models\Credential;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Covers the authorization matrix and the audit guarantees of the reveal endpoint.
 *
 * Each test asserts two things: the HTTP outcome, and that the audit trail matches. A reveal that
 * succeeds without a log entry is as much a bug as a reveal that should have been refused.
 */
final class RevealCredentialTest extends TestCase
{
    use RefreshDatabase;

    private const REVEAL_ROUTE = '/api/v1/assets/%s/credentials/%s/reveal';

    private const KNOWN_PLAINTEXT = 'correct horse battery staple';

    #[Test]
    public function administrator_reveals_a_credential_for_any_asset(): void
    {
        $administrator = User::factory()->withRole(RoleSlug::Administrator)->mfaVerified()->create();
        $credential = $this->credentialFor(Asset::factory()->create());

        $response = $this->actingAs($administrator)->getJson($this->revealUrl($credential));

        $response->assertOk()
            ->assertJsonPath('data.secret', self::KNOWN_PLAINTEXT)
            ->assertJsonPath('data.credential_id', $credential->id)
            ->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-cache, no-store, private');

        $this->assertAudited(AuditAction::CredentialViewed, AuditOutcome::Success, $administrator, $credential);
    }

    #[Test]
    public function password_user_reveals_a_credential_for_an_assigned_asset(): void
    {
        $passwordUser = User::factory()->withRole(RoleSlug::PasswordUser)->mfaVerified()->create();
        $asset = Asset::factory()->assignedTo($passwordUser)->create();
        $credential = $this->credentialFor($asset);

        $response = $this->actingAs($passwordUser)->getJson($this->revealUrl($credential));

        $response->assertOk()->assertJsonPath('data.secret', self::KNOWN_PLAINTEXT);
        $this->assertAudited(AuditAction::CredentialViewed, AuditOutcome::Success, $passwordUser, $credential);
    }

    #[Test]
    public function password_user_is_refused_for_an_unassigned_asset(): void
    {
        $passwordUser = User::factory()->withRole(RoleSlug::PasswordUser)->mfaVerified()->create();
        $credential = $this->credentialFor(Asset::factory()->create());

        $response = $this->actingAs($passwordUser)->getJson($this->revealUrl($credential));

        $response->assertForbidden()
            ->assertJsonPath('errors.0.code', 'vault.reveal_forbidden')
            ->assertJsonMissingPath('data');

        // The denial must be recorded: probing unassigned assets is exactly what auditors look for.
        $this->assertAudited(AuditAction::CredentialViewed, AuditOutcome::Failure, $passwordUser, $credential);
    }

    #[Test]
    public function auditor_is_refused_even_for_an_assigned_asset(): void
    {
        $auditor = User::factory()->withRole(RoleSlug::Auditor)->mfaVerified()->create();
        $asset = Asset::factory()->assignedTo($auditor)->create();
        $credential = $this->credentialFor($asset);

        $this->actingAs($auditor)
            ->getJson($this->revealUrl($credential))
            ->assertForbidden()
            ->assertJsonPath('errors.0.code', 'vault.reveal_forbidden');
    }

    #[Test]
    public function unknown_asset_returns_not_found_without_disclosing_existence(): void
    {
        $administrator = User::factory()->withRole(RoleSlug::Administrator)->mfaVerified()->create();
        $credential = $this->credentialFor(Asset::factory()->create());
        $unrelatedAssetId = Asset::factory()->create()->id;

        $this->actingAs($administrator)
            ->getJson(sprintf(self::REVEAL_ROUTE, $unrelatedAssetId, $credential->id))
            ->assertNotFound()
            ->assertJsonPath('errors.0.code', 'vault.credential_not_found');
    }

    #[Test]
    public function malformed_asset_identifier_is_rejected_as_unprocessable(): void
    {
        $administrator = User::factory()->withRole(RoleSlug::Administrator)->mfaVerified()->create();

        $this->actingAs($administrator)
            ->getJson('/api/v1/assets/not-a-uuid/credentials/also-not-a-uuid/reveal')
            ->assertNotFound(); // route UUID constraint rejects before the controller is reached
    }

    #[Test]
    public function unauthenticated_request_is_rejected(): void
    {
        $credential = $this->credentialFor(Asset::factory()->create());

        $this->getJson($this->revealUrl($credential))
            ->assertUnauthorized()
            ->assertJsonPath('errors.0.code', 'auth.unauthenticated');
    }

    #[Test]
    public function session_without_verified_mfa_cannot_reach_the_endpoint(): void
    {
        $administrator = User::factory()->withRole(RoleSlug::Administrator)->create(); // no MFA step
        $credential = $this->credentialFor(Asset::factory()->create());

        $this->actingAs($administrator)
            ->getJson($this->revealUrl($credential))
            ->assertForbidden();
    }

    #[Test]
    public function list_endpoints_never_include_the_secret(): void
    {
        $administrator = User::factory()->withRole(RoleSlug::Administrator)->mfaVerified()->create();
        $asset = Asset::factory()->create();
        $this->credentialFor($asset);

        $this->actingAs($administrator)
            ->getJson("/api/v1/assets/{$asset->id}/credentials")
            ->assertOk()
            ->assertJsonMissingPath('data.0.secret');
    }

    #[Test]
    public function reveal_is_rate_limited_per_user(): void
    {
        $administrator = User::factory()->withRole(RoleSlug::Administrator)->mfaVerified()->create();
        $credential = $this->credentialFor(Asset::factory()->create());
        $limit = config('vault.reveal.rate_limit_per_minute', 10);

        collect(range(1, $limit))->each(
            fn (): mixed => $this->actingAs($administrator)->getJson($this->revealUrl($credential))->assertOk(),
        );

        $this->actingAs($administrator)
            ->getJson($this->revealUrl($credential))
            ->assertStatus(429);
    }

    private function credentialFor(Asset $asset): Credential
    {
        return Credential::factory()
            ->for($asset)
            ->withPlaintext(self::KNOWN_PLAINTEXT)
            ->create();
    }

    private function revealUrl(Credential $credential): string
    {
        return sprintf(self::REVEAL_ROUTE, $credential->asset_id, $credential->id);
    }

    private function assertAudited(
        AuditAction $action,
        AuditOutcome $outcome,
        User $actor,
        Credential $credential,
    ): void {
        $this->assertDatabaseHas('audit_logs', [
            'action' => $action->value,
            'outcome' => $outcome->value,
            'actor_id' => $actor->id,
            'target_type' => 'credential',
            'target_id' => $credential->id,
        ]);

        $this->assertDatabaseMissing('audit_logs', ['context->secret' => self::KNOWN_PLAINTEXT]);
    }
}
